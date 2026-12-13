<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Inspection;

use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Filters\RefererFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\InvalidProbePattern;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;

/**
 * Builds the built-in stages from their sections of the settings in force:
 * config/shieldon.php with the settings stored at run time over it.
 */
final readonly class StageFactory
{
    public function __construct(private Settings $settings) {}

    public function ipRule(): IpRule
    {
        $options = $this->options('rules.ip');

        return new IpRule(
            allow: $options->strings('allow'),
            deny: $options->strings('deny'),
            denyAll: $options->bool('deny_all', false),
        );
    }

    public function ruleListRule(RuleRepository $rules, Clock $clock): RuleListRule
    {
        $options = $this->options('bans')->section('escalation');

        $escalation = $options->bool('enabled', false) ? new Escalation(
            attempts: $options->int('attempts', 10),
            within: $options->int('within', 5),
            resetAfter: $options->int('reset_after', 1800),
        ) : null;

        return new RuleListRule($rules, $clock, $escalation);
    }

    public function trustedBotRule(HostnameResolver $resolver, CounterStore $counters, Clock $clock): TrustedBotRule
    {
        $options = $this->options('rules.trusted_bots');

        return new TrustedBotRule(
            $resolver,
            $counters,
            $clock,
            $this->trustedBots(),
            denyImpostors: $options->bool('deny_impostors', true),
            lookupsPerClient: $options->int('lookups_per_client', 10),
            lookupsTotal: $options->nullableInt('lookups_total', 100),
            ipv6Prefix: $this->ipv6Prefix(),
            rememberVerified: $options->int('remember_verified', 3600),
            rememberImpostors: $options->int('remember_impostors', 300),
        );
    }

    /**
     * honeypot.ban_seconds of 0 or null (empty on the panel) bans for
     * good. A client claiming one of the trusted crawlers gets a short ban
     * only while the crawlers' stage runs before it ($crawlersChecked) and
     * denies impostors: otherwise anyone may claim a crawler's name.
     */
    public function honeypotRule(TrapFile $traps, bool $crawlersChecked): HoneypotRule
    {
        $options = $this->options('honeypot');

        return new HoneypotRule(
            $traps,
            self::banSeconds($options->nullableInt('ban_seconds', 86400)),
            $this->checkedCrawlers($crawlersChecked),
            $options->bool('ban_cross_site', false),
        );
    }

    /**
     * The scanner probes, with probes.ban_seconds read as the honeypot's
     * and the crawlers spared as there. $routes are the app's: a path one
     * of them answers is never a probe.
     */
    public function probeRule(ProbeCatalogue $catalogue, AppRoutes $routes, bool $crawlersChecked): ProbeRule
    {
        $options = $this->options('probes');

        return new ProbeRule(
            $catalogue,
            self::banSeconds($options->nullableInt('ban_seconds', 86400)),
            $options->int('ban_after', 3),
            $options->int('ban_window', 600),
            $this->checkedCrawlers($crawlersChecked),
            $options->bool('ban_cross_site', false),
            $routes,
        );
    }

    /**
     * What the probes stage checks: the administrator's own patterns
     * (ProbeCatalogue::CUSTOM) first, then the groups of probeGroups() not
     * switched off (offProbeGroups()), in their order, and the
     * exceptions. A name switched off or on that the catalogue lacks
     * changes nothing, so a group taken out of the configuration never
     * breaks the settings stored before, and a group the catalogue gains
     * is on.
     *
     * @throws InvalidConfig when the catalogue or a pattern does not fit.
     */
    public function probeCatalogue(): ProbeCatalogue
    {
        $options = $this->options('probes');
        $groups = [ProbeCatalogue::CUSTOM => $options->strings('patterns')]
            + array_diff_key($this->probeGroups(), array_flip($this->offProbeGroups()));

        try {
            return new ProbeCatalogue($groups, $options->strings('exceptions'));
        } catch (InvalidProbePattern $e) {
            throw new InvalidConfig(sprintf('shieldon.probes: %s', $e->getMessage()), previous: $e);
        }
    }

    /**
     * Every group the stage may check, switched off or not, by name:
     * shieldon.probes.catalogue (DefaultCatalogue::GROUPS unless a site
     * replaces it), then shieldon.probes.extra, whose group of a name the
     * catalogue has adds its patterns to that group.
     *
     * @return array<string, list<string>>
     *
     * @throws InvalidConfig when either does not map group names to lists of patterns.
     */
    public function probeGroups(): array
    {
        $options = $this->options('probes');
        $groups = [];

        foreach (['catalogue', 'extra'] as $key) {
            $section = array_key_exists($key, $options->all())
                ? $options->section($key)
                : new Options('shieldon.probes.'.$key, $key === 'catalogue' ? DefaultCatalogue::GROUPS : []);

            foreach ($section->all() as $name => $patterns) {
                if (! is_string($name) || preg_match(ProbeCatalogue::GROUP_NAME, $name) !== 1 || $name === ProbeCatalogue::CUSTOM) {
                    throw new InvalidConfig(sprintf(
                        'shieldon.probes.%s must map group names (lower case letters, digits and "_", starting with a letter; not "%s") to lists of patterns, "%s" given.',
                        $key,
                        ProbeCatalogue::CUSTOM,
                        $name,
                    ));
                }

                $groups[$name] = [...$groups[$name] ?? [], ...$section->strings($name)];
            }
        }

        return $groups;
    }

    /**
     * The groups switched off: DefaultCatalogue::OFF less
     * probes.enabled_groups, and probes.disabled_groups. Both settings
     * hold the administrator's changes from the defaults, so a group a
     * release adds to the catalogue is on, and one it adds to OFF is off,
     * at a site that saved its choices before.
     *
     * @return list<string>
     *
     * @throws InvalidConfig when either is not a list of names.
     */
    public function offProbeGroups(): array
    {
        $options = $this->options('probes');
        $list = static fn (string $key): array => array_key_exists($key, $options->all()) ? $options->strings($key) : [];

        return array_values(array_unique([...array_diff(DefaultCatalogue::OFF, $list('enabled_groups')), ...$list('disabled_groups')]));
    }

    /**
     * shieldon.honeypot.file, from the configuration alone: the routes
     * are registered from it at boot, before any setting is read.
     *
     * @throws InvalidConfig when the path is not set.
     */
    public static function trapFile(Config $config): TrapFile
    {
        $path = Options::from($config, 'honeypot')->nullableString('file');

        if ($path === null || trim($path) === '') {
            throw new InvalidConfig('shieldon.honeypot.file must be the path of the trap file.');
        }

        return new TrapFile($path);
    }

    public function userAgentRule(): UserAgentRule
    {
        $options = $this->options('rules.user_agent');

        return new UserAgentRule($options->strings('deny'), $options->bool('deny_empty', false));
    }

    public function headerRule(): HeaderRule
    {
        $options = $this->options('rules.header');
        $deny = [];
        $section = $options->section('deny');

        foreach ($section->all() as $name => $fragments) {
            if (! is_string($name)) {
                throw new InvalidConfig('shieldon.rules.header.deny must map header names to fragments.');
            }

            // One fragment may be given as a plain string, as HeaderRule accepts.
            $deny[$name] = is_string($fragments) ? [$fragments] : $section->strings($name);
        }

        return new HeaderRule($deny, $options->strings('require'));
    }

    public function rdnsRule(HostnameResolver $resolver): RdnsRule
    {
        $options = $this->options('rules.rdns');

        return new RdnsRule(
            $resolver,
            $options->strings('deny'),
            $options->bool('require_hostname', false),
            $options->bool('require_forward_match', false),
        );
    }

    public function frequencyFilter(CounterStore $counters, Clock $clock): FrequencyFilter
    {
        $options = $this->options('filters.frequency');

        return new FrequencyFilter(
            $counters,
            $clock,
            perSecond: $options->nullableInt('per_second'),
            perMinute: $options->nullableInt('per_minute'),
            perHour: $options->nullableInt('per_hour'),
            perDay: $options->nullableInt('per_day'),
            ipv6Prefix: $this->ipv6Prefix(),
        );
    }

    public function cookieFilter(CounterStore $counters, Clock $clock): CookieFilter
    {
        $options = $this->options('filters.cookie');

        return new CookieFilter(
            $counters,
            $clock,
            name: $options->string('name', 'ssjd'),
            value: $options->string('value', '1'),
            limit: $options->int('limit', 5),
            window: $options->int('window', 3600),
            ipv6Prefix: $this->ipv6Prefix(),
        );
    }

    public function refererFilter(CounterStore $counters, Clock $clock): RefererFilter
    {
        $options = $this->options('filters.referer');

        return new RefererFilter(
            $counters,
            $clock,
            limit: $options->int('limit', 10),
            window: $options->int('window', 3600),
            ipv6Prefix: $this->ipv6Prefix(),
        );
    }

    public function multiSessionFilter(CounterStore $counters): MultiSessionFilter
    {
        $options = $this->options('filters.multi_session');

        return new MultiSessionFilter(
            $counters,
            limit: $options->int('limit', 5),
            window: $options->int('window', 3600),
            ipv6Prefix: $this->ipv6Prefix(),
        );
    }

    public function sessionLimitFilter(CounterStore $counters): SessionLimitFilter
    {
        $options = $this->options('filters.session_limit');

        return new SessionLimitFilter(
            $counters,
            limit: $options->int('limit', 1000),
            period: $options->int('period', 300),
            ipv6Prefix: $this->ipv6Prefix(),
        );
    }

    /**
     * 0 or null (empty on the panel) bans for good.
     */
    private static function banSeconds(?int $seconds): ?int
    {
        return $seconds === null || $seconds === 0 ? null : $seconds;
    }

    /**
     * The crawlers a stage that bans spares a long ban: those of
     * rules.trusted_bots while that stage runs before it and denies
     * impostors, none otherwise.
     *
     * @return list<TrustedBot>
     */
    private function checkedCrawlers(bool $crawlersChecked): array
    {
        return $crawlersChecked && $this->options('rules.trusted_bots')->bool('deny_impostors', true) ? $this->trustedBots() : [];
    }

    /**
     * The crawlers of rules.trusted_bots: the defaults unless switched
     * off, and the app's own.
     *
     * @return list<TrustedBot>
     */
    private function trustedBots(): array
    {
        $options = $this->options('rules.trusted_bots');
        $bots = $options->bool('defaults', true) ? TrustedBot::defaults() : [];

        foreach ($options->section('bots')->all() as $name => $definition) {
            if (! is_string($name) || ! is_array($definition)) {
                throw new InvalidConfig('shieldon.rules.trusted_bots.bots must map bot names to arrays.');
            }

            $bot = new Options('shieldon.rules.trusted_bots.bots.'.$name, $definition);
            $bots[] = new TrustedBot($name, $bot->strings('user_agents'), $bot->strings('domains'));
        }

        return $bots;
    }

    private function options(string $section): Options
    {
        return Options::of($this->settings, $section);
    }

    /**
     * Read like every other integer option, so an environment string works.
     */
    private function ipv6Prefix(): int
    {
        return Options::of($this->settings)->int('ipv6_prefix', 64);
    }
}
