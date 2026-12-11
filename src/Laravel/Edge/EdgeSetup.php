<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Edge;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Shieldon\Core\Actions\SyncEdge;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\AwsWafIpSets;
use Shieldon\Core\Edge\AzureWafPolicy;
use Shieldon\Core\Edge\CloudflareIpList;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeLog;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\GoogleAddressGroups;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Listeners\QueueOptions;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * The "edge" section of config/shieldon.php, turned into Core's edge
 * sync: the drivers listed in "drivers", built by
 * EdgeProviders::fromSettings() from "providers", the safety exclusions
 * and the cap.
 *
 * The drivers are built once per process and kept, so a queue worker
 * signs in to Google or Azure once per token, not once per job. The
 * allow list and the cap are read again for every run, since the panel
 * can change the allow list while a worker runs.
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

    /** @var array{array<string, EdgeBlocklist>, array<string, string>}|null */
    private ?array $built = null;

    public function __construct(private Container $app, private Config $config) {}

    private function options(): Options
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
    public function drivers(): array
    {
        $drivers = $this->options()->all()['drivers'] ?? [];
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
        return max(0, $this->options()->int('delay', 10));
    }

    public function timeout(): int
    {
        return max(1, $this->options()->int('timeout', 10));
    }

    /**
     * @return array{?string, ?string} The queue connection and name.
     */
    public function queue(): array
    {
        return QueueOptions::from($this->options());
    }

    /**
     * The drivers that could be built, and a safe message for each listed
     * driver that could not, keyed by name.
     *
     * @return array{array<string, EdgeBlocklist>, array<string, string>}
     */
    public function providers(): array
    {
        if ($this->built !== null) {
            return $this->built;
        }

        $failed = [];
        $settings = [];
        $providers = $this->options()->section('providers');

        foreach ($this->drivers() as $name) {
            if (! isset(self::DRIVERS[$name])) {
                $failed[$name] = sprintf('"%s" is not an edge driver; use %s.', $name, implode(', ', array_keys(self::DRIVERS)));

                continue;
            }

            foreach ($providers->section($name)->all() as $key => $value) {
                $settings[$name.'_'.$key] = $value;
            }
        }

        $built = EdgeProviders::fromSettings(
            $this->app->make(EdgeHttp::class),
            $settings,
            static function (Throwable $e, string $name) use (&$failed): void {
                $failed[$name] = self::describe($e);
            },
        );

        foreach ($this->drivers() as $name) {
            if (isset(self::DRIVERS[$name]) && ! isset($built[$name]) && ! isset($failed[$name])) {
                $failed[$name] = sprintf('shieldon.edge.providers.%s is empty: set its credentials in .env (docs/3.x/EDGE.md).', $name);
            }
        }

        return $this->built = [$built, $failed];
    }

    /**
     * The exclusions: special-purpose ranges, "never_block", the allow
     * list in force and, when TrustedBotRule is a stage, the crawlers it
     * verified.
     *
     * @throws InvalidEdgeSetting when an address of never_block or the allow list is malformed.
     */
    public function safety(): EdgeSafety
    {
        $settings = $this->app->make(SettingsLoader::class)->load();
        $stages = $this->config->get('shieldon.stages', []);
        $bots = is_array($stages) && in_array(TrustedBotRule::class, $stages, true)
            ? $this->app->make(TrustedBotRule::class)->isVerified(...)
            : null;

        return new EdgeSafety(
            $this->options()->strings('never_block'),
            Options::of($settings, 'rules.ip')->strings('allow'),
            $this->options()->bool('skip_trusted_bots', true) ? $bots : null,
        );
    }

    /**
     * @throws InvalidEdgeSetting when the cap or an address that is never blocked is malformed.
     */
    public function desired(): DesiredBlocklist
    {
        return new DesiredBlocklist($this->app->make(RuleRepository::class), $this->safety(), $this->options()->int('max_entries', 1000));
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
     * fault ("cloudflare_api_token" is shieldon.edge.providers.cloudflare.api_token).
     */
    public static function describe(Throwable $e): string
    {
        $message = EdgeLog::describe($e);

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
