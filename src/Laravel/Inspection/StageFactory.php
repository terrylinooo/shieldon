<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Inspection;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Filters\RefererFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Settings\Settings;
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
        $bots = $options->bool('defaults', true) ? TrustedBot::defaults() : [];

        foreach ($options->section('bots')->all() as $name => $definition) {
            if (! is_string($name) || ! is_array($definition)) {
                throw new InvalidArgumentException('shieldon.rules.trusted_bots.bots must map bot names to arrays.');
            }

            $bot = new Options('shieldon.rules.trusted_bots.bots.'.$name, $definition);
            $bots[] = new TrustedBot($name, $bot->strings('user_agents'), $bot->strings('domains'));
        }

        return new TrustedBotRule(
            $resolver,
            $counters,
            $clock,
            $bots,
            denyImpostors: $options->bool('deny_impostors', true),
            lookupsPerClient: $options->int('lookups_per_client', 10),
            lookupsTotal: $options->nullableInt('lookups_total', 100),
            ipv6Prefix: $this->ipv6Prefix(),
            rememberVerified: $options->int('remember_verified', 3600),
            rememberImpostors: $options->int('remember_impostors', 300),
        );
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
                throw new InvalidArgumentException('shieldon.rules.header.deny must map header names to fragments.');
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
