<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Net\Hostname;

/**
 * A crawler identified by its user agent and verified by its DNS domains.
 */
final readonly class TrustedBot
{
    /**
     * @var list<string>
     */
    public array $userAgents;

    /**
     * @var list<string>
     */
    public array $domains;

    /**
     * @param  iterable<string>  $userAgents  Case-insensitive fragments of the bot's User-Agent.
     * @param  iterable<string>  $domains  Domains its crawler hostnames belong to.
     *
     * @throws InvalidArgumentException when the name is blank or a list is empty.
     */
    public function __construct(public string $name, iterable $userAgents, iterable $domains)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A trusted bot needs a name.');
        }

        $this->userAgents = Fragments::from($userAgents, sprintf('trusted bot "%s" user agent', $name));
        $this->domains = Fragments::from($domains, sprintf('trusted bot "%s" domain', $name));

        if ($this->userAgents === [] || $this->domains === []) {
            throw new InvalidArgumentException(sprintf('Trusted bot "%s" needs at least one user agent and one domain.', $name));
        }
    }

    public function isClaimedBy(string $userAgent): bool
    {
        return Fragments::find($userAgent, $this->userAgents) !== null;
    }

    public function owns(string $hostname): bool
    {
        foreach ($this->domains as $domain) {
            if (Hostname::isWithin($hostname, $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The search engines and social networks 2.x trusted, with their
     * documented crawler user agents and reverse DNS domains.
     *
     * Domains that anyone can get a PTR record under (googleusercontent.com,
     * cloud hosting) are left out on purpose.
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [
            new self('google', [
                'Googlebot', 'AdsBot-Google', 'Mediapartners-Google', 'APIs-Google',
                'Google-InspectionTool', 'GoogleOther', 'Storebot-Google', 'FeedFetcher-Google',
            ], ['googlebot.com', 'google.com']),
            new self('bing', ['bingbot', 'msnbot', 'BingPreview', 'adidxbot'], ['search.msn.com']),
            new self('yahoo', ['Yahoo! Slurp'], ['crawl.yahoo.net', 'yahoo.com', 'yahoo.net']),
            new self('yandex', ['YandexBot', 'yandex.com/bots'], ['yandex.com', 'yandex.net', 'yandex.ru']),
            new self('facebook', ['facebookexternalhit', 'facebookcatalog', 'meta-externalagent'], ['fbsv.net']),
            new self('twitter', ['Twitterbot'], ['twttr.com']),
        ];
    }
}
