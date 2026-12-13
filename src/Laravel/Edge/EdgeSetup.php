<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Edge;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Shieldon\Core\Actions\SyncEdge;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Edge\AwsWafIpSets;
use Shieldon\Core\Edge\AzureWafPolicy;
use Shieldon\Core\Edge\CloudflareIpList;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeLog;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\GoogleAddressGroups;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Listeners\QueueOptions;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * The "edge" section of config/shieldon.php, with the settings stored
 * from the panel over it, turned into Core's edge sync: the drivers
 * listed in "drivers", built by EdgeProviders::fromSettings() from
 * "providers", the safety exclusions and the cap.
 *
 * Every call reads the settings in force (cached, see SettingsLoader),
 * so a change made in the panel applies to the next run without a
 * deploy. The drivers are built once per process and kept while their
 * settings stay the same, so a queue worker signs in to Google or Azure
 * once per token, not once per job. Stored credentials are opened with
 * the SecretBox only here, when a driver is built.
 *
 * "delay", "timeout", "queue" and "lock_store" are read from the
 * configuration only.
 */
final class EdgeSetup
{
    /**
     * The built-in drivers and the service each speaks to.
     */
    public const DRIVERS = [
        'cloudflare' => CloudflareIpList::PROVIDER,
        'aws' => AwsWafIpSets::PROVIDER,
        'google' => GoogleAddressGroups::PROVIDER,
        'azure' => AzureWafPolicy::PROVIDER,
    ];

    /**
     * Other names a driver is listed by.
     */
    private const ALIASES = ['gcp' => 'google'];

    /** @var array{string, array{array<string, EdgeBlocklist>, array<string, string>}}|null The settings' fingerprint and what was built from them. */
    private ?array $built = null;

    public function __construct(private Container $app, private Config $config) {}

    /**
     * The settings in force.
     *
     * @throws InvalidArgumentException when a static or stored value does not fit its setting.
     */
    public function settings(): Settings
    {
        return $this->app->make(SettingsLoader::class)->load();
    }

    private function options(?Settings $settings = null): Options
    {
        return Options::of($settings ?? $this->settings(), 'edge');
    }

    /**
     * The options that are never stored.
     */
    private function static(): Options
    {
        return Options::from($this->config, 'edge');
    }

    /**
     * The drivers named in "drivers" (a list, or names separated by
     * commas as SHIELDON_EDGE_DRIVERS gives them). "gcp" is taken for
     * "google", as the trusted-proxy presets take it.
     *
     * @return list<string>
     */
    public function drivers(?Settings $settings = null): array
    {
        $drivers = $this->options($settings)->all()['drivers'] ?? [];
        $names = is_string($drivers) ? explode(',', $drivers) : (is_array($drivers) ? $drivers : []);
        $list = [];

        foreach ($names as $name) {
            $name = is_string($name) ? strtolower(trim($name)) : '';
            $name = self::ALIASES[$name] ?? $name;

            if ($name !== '' && ! in_array($name, $list, true)) {
                $list[] = $name;
            }
        }

        return $list;
    }

    public function enabled(): bool
    {
        return $this->drivers() !== [];
    }

    /**
     * Whether every sync only reports what it would change.
     */
    public function dryRun(): bool
    {
        return $this->options()->bool('dry_run', false);
    }

    public function syncOnChange(): bool
    {
        return $this->options()->bool('sync_on_change', true);
    }

    /**
     * Seconds a sync after a ban waits, so a burst of bans goes in one run.
     */
    public function delay(): int
    {
        return max(0, $this->static()->int('delay', 10));
    }

    public function timeout(): int
    {
        return max(1, $this->static()->int('timeout', 10));
    }

    /**
     * @return array{?string, ?string} The queue connection and name.
     */
    public function queue(): array
    {
        return QueueOptions::from($this->static());
    }

    /**
     * The name of the cache store the sync's lock lives in; null for the default one.
     */
    public function lockStore(): ?string
    {
        $name = $this->static()->nullableString('lock_store');

        return $name === '' ? null : $name;
    }

    /**
     * The drivers that could be built, and a safe message for each listed
     * driver that could not, keyed by name.
     *
     * @return array{array<string, EdgeBlocklist>, array<string, string>}
     */
    public function providers(): array
    {
        $settings = $this->settings();
        $drivers = $this->drivers($settings);
        $fingerprint = hash('sha256', serialize([$drivers, $this->options($settings)->section('providers')->all()]));

        if ($this->built !== null && $this->built[0] === $fingerprint) {
            return $this->built[1];
        }

        $failed = [];
        $values = [];

        foreach ($drivers as $name) {
            if (! isset(self::DRIVERS[$name])) {
                $failed[$name] = sprintf('"%s" is not an edge driver; use %s.', $name, implode(', ', array_keys(self::DRIVERS)));

                continue;
            }

            try {
                $values += $this->values($settings, $name);
            } catch (Throwable $e) {
                $failed[$name] = self::describe($e);
            }
        }

        $built = EdgeProviders::fromSettings(
            $this->app->make(EdgeHttp::class),
            $values,
            static function (Throwable $e, string $name) use (&$failed): void {
                $failed[$name] = self::describe($e);
            },
        );

        foreach ($drivers as $name) {
            if (isset(self::DRIVERS[$name]) && ! isset($built[$name]) && ! isset($failed[$name])) {
                $failed[$name] = self::empty($name);
            }
        }

        $this->built = [$fingerprint, [$built, $failed]];

        return $this->built[1];
    }

    /**
     * One built-in provider, built from the settings in force whether or
     * not it is listed in "drivers", for a connection test.
     *
     * @throws InvalidConfig when $name is not a built-in driver.
     * @throws Throwable what building it threw (InvalidEdgeSetting, UnreadableSecret, ...); describe() words it safely.
     */
    public function provider(string $name, ?Settings $settings = null): EdgeBlocklist
    {
        $name = self::ALIASES[$name] ?? $name;

        if (! isset(self::DRIVERS[$name])) {
            throw new InvalidConfig(sprintf('"%s" is not an edge driver; use %s.', $name, implode(', ', array_keys(self::DRIVERS))));
        }

        $failure = null;
        $built = EdgeProviders::fromSettings(
            $this->app->make(EdgeHttp::class),
            $this->values($settings ?? $this->settings(), $name),
            static function (Throwable $e) use (&$failure): void {
                $failure = $e;
            },
        );

        if ($failure !== null) {
            throw $failure;
        }

        return $built[$name] ?? throw new InvalidEdgeSetting(self::empty($name));
    }

    /**
     * Refuse a change that would leave a listed provider unusable, or
     * Google credentials stored as a path (a path is only read from
     * config/shieldon.php: the panel must not make the server read
     * files). UpdateSettings calls it before anything is written.
     *
     * @param  list<string>  $changed
     *
     * @throws InvalidSetting naming the setting at fault.
     */
    public function assertUsable(Settings $settings, array $changed): void
    {
        $credentials = 'edge.providers.google.credentials';

        if (in_array($credentials, $changed, true) && $settings->isStored($credentials)) {
            $key = $this->secret($settings, $credentials);

            if ($key !== null && ! str_starts_with(ltrim($key), '{')) {
                throw new InvalidSetting('The Google credentials must be the service account\'s JSON key; a path to the key file can only be set in config/shieldon.php.', $credentials);
            }
        }

        $affected = [];

        foreach ($changed as $key) {
            if ($key === 'edge.drivers') {
                $affected = array_keys(self::DRIVERS);

                break;
            }

            if (preg_match('/^edge\.providers\.([a-z]+)\./', $key, $match) === 1) {
                $affected[] = $match[1];
            }
        }

        $drivers = $this->drivers($settings);

        if (in_array('edge.drivers', $changed, true)) {
            foreach ($drivers as $name) {
                if (! isset(self::DRIVERS[$name])) {
                    throw new InvalidSetting(sprintf('"%s" is not an edge driver; use %s.', $name, implode(', ', array_keys(self::DRIVERS))), 'edge.drivers');
                }
            }
        }

        foreach (array_intersect(array_keys(self::DRIVERS), $affected, $drivers) as $name) {
            try {
                $this->provider($name, $settings);
            } catch (InvalidEdgeSetting $e) {
                $field = $e->key !== null && str_starts_with($e->key, $name.'_') ? substr($e->key, strlen($name) + 1) : null;

                throw new InvalidSetting(EdgeLog::describe($e), $field === null ? 'edge.drivers' : sprintf('edge.providers.%s.%s', $name, $field), $e);
            } catch (UnreadableSecret $e) {
                throw new InvalidSetting($e->getMessage(), $e->key, $e);
            }
        }
    }

    /**
     * A provider's settings as EdgeProviders::fromSettings() reads them
     * ("cloudflare_api_token"), its stored credentials opened.
     *
     * @return array<string, mixed>
     *
     * @throws UnreadableSecret when a stored credential cannot be opened.
     */
    private function values(Settings $settings, string $name): array
    {
        $values = [];

        foreach ($this->options($settings)->section('providers')->section($name)->all() as $key => $value) {
            $values[$name.'_'.$key] = $value;
        }

        foreach (SettingsSchema::EDGE_PROVIDERS[$name] as $field => $type) {
            if ($type === SettingType::Secret) {
                $values[$name.'_'.$field] = $this->secret($settings, sprintf('edge.providers.%s.%s', $name, $field));
            }
        }

        return $values;
    }

    /**
     * A credential in force, opened; the SecretBox (and so APP_KEY) is
     * needed only for a stored one.
     *
     * @throws UnreadableSecret
     */
    private function secret(Settings $settings, string $key): ?string
    {
        return $settings->secret($key, $settings->isStored($key) ? $this->app->make(SecretBox::class) : null)?->reveal();
    }

    private static function empty(string $name): string
    {
        return sprintf('The %s edge has no credentials: set them on the panel\'s Edge firewalls page or in .env (shieldon.edge.providers.%s, docs/3.x/edge-firewalls.md).', self::DRIVERS[$name], $name);
    }

    /**
     * The exclusions: special-purpose ranges, "never_block", the allow
     * list in force and, when TrustedBotRule is switched on, the crawlers it
     * verified.
     *
     * @throws InvalidEdgeSetting when an address of never_block or the allow list is malformed.
     */
    public function safety(?Settings $settings = null): EdgeSafety
    {
        $settings ??= $this->settings();
        $options = $this->options($settings);
        $bots = $this->app->make(PipelineLayout::class)->isEnabled(BuiltinStages::TRUSTED_BOTS)
            ? $this->app->make(TrustedBotRule::class)->isVerified(...)
            : null;

        return new EdgeSafety(
            $options->strings('never_block'),
            Options::of($settings, 'rules.ip')->strings('allow'),
            $options->bool('skip_trusted_bots', true) ? $bots : null,
        );
    }

    /**
     * @throws InvalidEdgeSetting when the cap or an address that is never blocked is malformed.
     */
    public function desired(): DesiredBlocklist
    {
        $settings = $this->settings();

        return new DesiredBlocklist($this->app->make(RuleRepository::class), $this->safety($settings), $this->options($settings)->int('max_entries', 1000));
    }

    /**
     * The SyncEdge action over the configured drivers.
     *
     * @throws InvalidEdgeSetting|InvalidArgumentException when the cap, never_block or the allow list is malformed.
     */
    public function action(): SyncEdge
    {
        [$built, $failed] = $this->providers();

        return new SyncEdge(
            new EdgeSync($this->desired(), $built),
            $this->app->make(EdgeStateRepository::class),
            $this->app->make(Clock::class),
            $this->app->make(LaravelEventDispatcher::class),
            $failed,
            array_intersect_key(self::DRIVERS, $failed),
        );
    }

    /**
     * EdgeLog::describe(), with the configuration key of a setting at
     * fault ("cloudflare_api_token" is shieldon.edge.providers.cloudflare.api_token),
     * and the message of a setting that does not fit or a stored
     * credential that cannot be opened.
     *
     * Only a provider's error (EdgeSyncFailed) carries text from outside;
     * $quote, when given, is applied to it alone. The settings' messages
     * and the configuration key added here are Shieldon's own words.
     *
     * @param  (Closure(string): string)|null  $quote
     */
    public static function describe(Throwable $e, ?Closure $quote = null): string
    {
        // Their messages name the setting and never quote a credential.
        if ($e instanceof UnreadableSecret || $e instanceof InvalidSetting) {
            return $e->getMessage();
        }

        $message = EdgeLog::describe($e);

        if ($quote !== null && $e instanceof EdgeSyncFailed) {
            return $quote($message);
        }

        if ($e instanceof InvalidEdgeSetting && $e->key !== null) {
            foreach (array_keys(self::DRIVERS) as $name) {
                if (str_starts_with($e->key, $name.'_')) {
                    return sprintf('%s (shieldon.edge.providers.%s.%s)', $message, $name, substr($e->key, strlen($name) + 1));
                }
            }

            return sprintf('%s (%s)', $message, $e->key === 'allowed' ? 'shieldon.rules.ip.allow' : 'shieldon.edge.'.$e->key);
        }

        return $message;
    }
}
