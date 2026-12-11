# Edge firewalls

Shieldon decides who is banned; an edge firewall (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) can drop those clients before they reach
the server. This document is the design contract for that sync and the
setup guide for each provider. Code and reviews are judged against it, as
against [ARCHITECTURE.md](ARCHITECTURE.md).

Status: phase P1 (Core: contract, value objects, desired set, reconciler,
Cloudflare driver) is done. The other drivers, the Laravel layer and the
trusted-proxy presets are listed under [Phases](#phases).

## Outward: pushing bans to the edge

### What is pushed

- **Permanent bans only**: active `RuleType::Deny` rules, that is manual
  bans (with or without an expiry) and temporary bans escalated to
  permanent ones. Temporary bans (`RuleType::TemporaryDeny`) are not
  pushed: the firewall challenges those visitors, and solving the CAPTCHA
  lifts the ban, which a client dropped at the edge could never do.
- **Most recent first, up to a cap.** `DesiredBlocklist` reads the bans
  newest first (`RuleRepository::list()`, 500 a page) and stops at
  `maxEntries` (1000 by default). Older bans past the cap stay with the
  firewall, which still refuses them. They are not examined, so the
  result's `overCap` counts all of them, an upper bound of the bans the
  cap kept out (some would have been excluded anyway), and its
  `excluded` counts only the bans examined. Keep the cap within the
  provider's limit (see each provider).

### What is never pushed

`EdgeSafety` refuses an entry that shares any address with:

- a special-purpose range from the IANA registries
  ([IPv4](https://www.iana.org/assignments/iana-ipv4-special-registry/),
  [IPv6](https://www.iana.org/assignments/iana-ipv6-special-registry/)):
  private, loopback, link-local, CGNAT, documentation, benchmarking,
  multicast and reserved space (`EdgeSafety::RESERVED`);
- `neverBlock`: addresses and ranges you list, such as the server's own
  addresses, its load balancers and the office;
- `allowed`: the allow list (`IpRule`'s `allow`);
- a verified crawler, through `isTrustedBot`, for example
  `$trustedBotRule->isVerified(...)`, which reads what `TrustedBotRule`
  remembered (no DNS lookup; a verification is remembered for
  `rememberVerified` seconds, an hour by default).

The check runs on the entry in the provider's form
(`EdgeBlocklist::normalize()`), so a driver that widens an address to a
range never covers a protected address with it. Every exclusion is
counted by `EdgeExclusion` in the result.

### Reconciliation

`EdgeSync::run()` does, for each provider:

1. Work out the desired set (`DesiredBlocklist::for($edge)`). If the bans
   cannot be read, or a safety check fails, nothing is pushed: a set built
   on half the facts could remove every entry.
2. Read the provider's current set (`EdgeBlocklist::read()`).
3. Diff by canonical CIDR (`EdgeEntry::$cidr`): what is desired and
   missing is added; what the provider holds and is not desired is
   removed, including entries added by hand, so **give Shieldon a list
   of its own**. Items the provider holds twice for one entry (a hand
   edit can add `::ffff:192.0.2.1` next to `192.0.2.1`, or
   `2001:db8::1/64` next to `2001:db8::/64`) are read into
   `EdgeSet::duplicates()` by id and removed too, so the list converges
   on one item per entry; the result counts them as `duplicates`.
4. Apply removals (duplicates first), then additions, in batches of
   `batchSize()` (removals first, so a full list has room). A failed
   batch stops that provider for this run; the result counts what was
   applied.

Because each run converges on the desired set, a failed run, a provider
outage, a ban lifted or expired meanwhile and a hand edit at the provider
are all put right by the next run. Run it from a scheduler (every few
minutes), and, in Laravel (P2), also from a queued job after a ban or an
unban for near-real-time pushes. Run one sync at a time per list: two at
once would only repeat each other's changes, but some providers refuse
concurrent updates (Cloudflare allows one pending bulk operation per
account, AWS WAF and Azure check a lock token or ETag).

`run(dryRun: true)` reads and diffs, changes nothing, and reports what
would be added and removed (`EdgeSyncResult::$toAdd`, `$toRemove`).

### Failures and secrets

- `run()` never throws. Each provider's `EdgeSyncResult` carries the
  counts and, on failure, `error`, safe to log and to show
  (`EdgeLog::describe()`): Core's own exceptions (`EdgeSyncFailed`,
  `InvalidEdgeSetting`) are quoted, anything else is named by its class
  only, since an HTTP client's or a database driver's message may quote a
  URL, a header or a DSN.
- Credentials come only from configuration or the environment, are kept in
  a `Secret` (hidden from `var_dump()`, `serialize()` refused), are sent
  only in headers, and every non-empty credential is redacted from the
  provider's error text.
- `EdgeHttp` implementations never follow redirects (they would carry the
  credentials to another host) and bound the answer
  (`Psr18EdgeHttp::MAX_BODY`).
- Nothing here runs on the request path; an edge outage never slows or
  fails a visitor's request.

### Pieces

```
Contracts/EdgeBlocklist   a provider's list: provider(), batchSize(), normalize(), read(), apply()
Contracts/EdgeHttp        one API request; Psr18EdgeHttp on any PSR-18 client
Edge/EdgeEntry            an address or CIDR range: cidr, family (IpFamily), reason, since
Edge/EdgeSet              what a provider holds: entries, provider ids, versions (lock tokens, ETag), duplicate ids
Edge/EdgeSafety           the exclusions
Edge/DesiredBlocklist     the desired set for one provider (DesiredSet)
Edge/EdgeSync             the reconciler; EdgeSyncResult per provider
Edge/EdgeProviders        the built-in drivers from flat settings
Edge/CloudflareIpList     the Cloudflare driver
Enums/IpFamily, Enums/EdgeExclusion
```

Settings follow the alert module: `EdgeProviders::fromSettings()` takes
flat keys, leaves a provider out quietly when all its keys are empty, and
leaves it out and reports it (`InvalidEdgeSetting::$key` names the key)
when they are incomplete or malformed. The driver constructors stay strict.

## Providers

### Cloudflare (P1, done)

One account-level **IP list**, used by one **WAF custom rule** on each
zone that should drop the clients.

Setup:

1. Create a custom list of type IP in the account (Manage Account >
   Configurations > Lists), for example `shieldon_bans`. Use it for
   nothing else: the sync removes whatever it did not put there.
2. Add a WAF custom rule to the zone, expression `ip.src in $shieldon_bans`,
   action Block
   ([using lists in expressions](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Create an API token with the single permission **Account Filter Lists
   Edit** for that account
   ([permissions of the items endpoints](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Configure `cloudflare_api_token`, `cloudflare_account_id` and
   `cloudflare_list_id` (32 hexadecimal characters each for the ids; the
   list id is in the list's URL in the dashboard, or from
   `GET /accounts/{account_id}/rules/lists`).

How the driver talks to the
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/endpoints/):

- Read: `GET /accounts/{account_id}/rules/lists/{list_id}/items`,
  `per_page=500` (the documented maximum), following
  `result_info.cursors.after`.
- Add: `POST .../items` with `[{"ip": ..., "comment": ...}]` (the comment
  says "Shieldon: manual_ban since 2026-12-01T08:00:00Z"); remove:
  `DELETE .../items` with `{"items": [{"id": ...}]}`.
- Both are asynchronous bulk operations that answer with an
  `operation_id`; the driver polls
  `GET /accounts/{account_id}/rules/lists/bulk_operations/{operation_id}`
  ([reference](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/bulk_operations/methods/get/))
  until `completed` or `failed`, once a second, up to 120 polls, because
  Cloudflare allows
  [one pending bulk operation per account](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/create/).
  An operation still pending after that is reported; the next run starts
  from what the list then holds.

Limits ([custom lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[availability](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- An IP list takes IPv4 addresses and ranges from /8 to /32 and IPv6
  addresses and ranges from /12 to /128; `normalize()` refuses wider
  ones.
- List items across all custom lists: 10,000 on Free, Pro and Business,
  500,000 on Enterprise; one custom list on Free. Set `maxEntries` below
  your plan's limit minus what other lists hold.
- At most 1,000,000 item changes, and at most 30,000 API requests that
  change items, in 12 hours
  ([Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)).
  Every batch is one request, so keep the batch size large: with the
  default of 1000 and a run every five minutes neither limit is near, but
  a batch size of 1 could reach the request limit.
- Cloudflare documents no maximum of items per request; the batch size
  (1000 by default, at most 10,000) is the driver's own choice.
- A change sent while a bulk operation is in progress is, by the
  [endpoints page](https://developers.cloudflare.com/waf/tools/lists/lists-api/endpoints/),
  queued and processed in order; by the
  [create items reference](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/create/)
  and the [Lists API overview](https://developers.cloudflare.com/waf/tools/lists/lists-api/)
  (HTTP 429), refused. The driver waits for each operation before
  sending the next, which is right either way; a 429 from another
  client's change is reported, and the next run retries.

### AWS WAF (planned, P3)

Two **IP sets** (one `IPV4`, one `IPV6`; an IP set holds one address
version), each referenced by an IP set reference statement in a block rule
of the web ACL. Updates go through `UpdateIPSet`, which replaces the
whole address list and needs the `LockToken` from `GetIPSet`; a stale
token is refused, so the driver reads again and retries once.

Layout (decided before the contract is released): **one driver for
both IP sets**, so `normalize()` accepts both families and no ban is
reported as unsupported. `read()` reads both sets and keeps each lock
token in `EdgeSet::$versions` under its `IpFamily` value (`ipv4`,
`ipv6`); `apply()` splits the batch by family and calls `UpdateIPSet`
for each set the batch changes, returning the new tokens through
`EdgeSet::with(..., versions: [...])`, which keeps the other set's
token.

Requests are signed with Signature Version 4, implemented in Core and
checked against the test vectors AWS publishes. Fixed quotas
([AWS WAF quotas](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10,000 addresses in CIDR notation per IP set, 100 IP sets per account
and Region by default, one `Update` call per second and five `Get`
calls per second per account and Region. CloudFront web ACLs live in
`us-east-1`.

### Google Cloud Armor (planned, P4)

A Cloud Armor security policy rule holds only a few ranges, so bans go to
a Network Security **address group** (`purpose: CLOUD_ARMOR`), referenced
by one deny rule, `evaluateAddressGroup('shieldon-bans', origin.ip)`
([configure address groups](https://docs.cloud.google.com/armor/docs/address-groups-using)).
A group is IPv4 or IPv6, fixed at creation, as is its capacity
([overview](https://docs.cloud.google.com/armor/docs/address-groups-overview));
address groups need Cloud Armor Enterprise and work with global backend
security policies only. Items are changed with `addItems` and
`removeItems`. Authentication: a service-account key, signed into a JWT
with openssl and exchanged for an OAuth access token, in Core. The
capacity and API limits will be checked against the documentation when
the driver is written.

### Azure WAF (planned, P5)

A custom rule with an `IPMatch` condition on the client address in the
Front Door or Application Gateway WAF policy (which match variable fits
each will be checked against the documentation with the driver), read
and written whole with its `etag` (`If-Match`), so a concurrent edit is
refused instead of lost
([Front Door custom rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-custom-rules));
the driver keeps the `etag` in `EdgeSet::$versions` under one key.
Authentication: an Entra ID app (client credentials) for an access token,
in Core. The per-rule and per-policy limits will be checked against the
documentation when the driver is written.

## Inward: the real client IP behind an edge (planned, P6)

Behind an edge, `REMOTE_ADDR` is the edge's address. Presets for
`VisitorFactory` (and Laravel's trusted proxies) will name the edge's
published ranges and its header: Cloudflare's IP ranges and
`CF-Connecting-IP`; CloudFront and ALB `X-Forwarded-For`; the Google load
balancer's `X-Forwarded-For`; Azure Front Door `X-Azure-ClientIP` /
`X-Forwarded-For`. The ranges ship as data with a refresh command or a
documented update path; nothing is fetched on a request.

## Phases

- P1 (done): Core contract, value objects, desired set with the safety
  exclusions and the cap, reconciler with dry run, Cloudflare driver,
  `Psr18EdgeHttp`, README example.
- P2: Laravel: configuration and `.env` keys, an `EdgeHttp` on Laravel's
  HTTP client, `shieldon:edge-sync [--dry-run]` (schedulable), a queued
  sync after bans and unbans, `shieldon:doctor` checks.
- P3: AWS WAF. P4: Google Cloud Armor. P5: Azure WAF.
- P6: trusted-proxy presets (inward).

## Out of scope

- Temporary bans at the edge (see [What is pushed](#what-is-pushed)).
- The system layer (nftables, iptables, ipset) on the server itself:
  future work, after the cloud providers.
- Cloud SDKs: the drivers speak the providers' HTTP APIs through PSR-18,
  and the few pieces they need (SigV4, a service-account JWT, an Entra ID
  token) are implemented in Core, so `composer.json` gains no SDK.
