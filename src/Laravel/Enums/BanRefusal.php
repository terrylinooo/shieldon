<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Why a ban made with an API key was refused: the hard limits no key can
 * get past (BanGuard), on the REST API and the MCP server alike.
 */
enum BanRefusal: string
{
    /** A private, loopback, documentation or other special-purpose range. */
    case Reserved = 'reserved';

    /** In shieldon.edge.never_block: the server's own addresses, its load balancers, the office. */
    case NeverBlock = 'never_block';

    /** On the allow list, in the settings or as an allow rule. */
    case Allowed = 'allowed';

    /** A search engine or social network crawler verified by DNS. */
    case TrustedBot = 'trusted_bot';

    /** never_block or the allow list could not be read, so nothing is banned until it is fixed. */
    case Unchecked = 'unchecked';

    /** The key has made as many bans as it may this hour. */
    case Limit = 'limit';

    public function message(string $ip): string
    {
        return match ($this) {
            self::Reserved => sprintf('%s is in a private or reserved range, which a key may never ban.', $ip),
            self::NeverBlock => sprintf('%s is in shieldon.edge.never_block (the server\'s own addresses), which a key may never ban.', $ip),
            self::Allowed => sprintf('%s is on the allow list, which a key may never ban.', $ip),
            self::TrustedBot => sprintf('%s is a verified search engine crawler, which a key may never ban.', $ip),
            self::Unchecked => 'The addresses that must never be banned could not be read (check shieldon.edge.never_block and the allow list), so no key may ban until they can.',
            self::Limit => 'This key has made as many bans as it may this hour.',
        };
    }
}
