# Edge firewalls: design

[All documentation](../README.md)

Shieldon decides who is banned; an edge firewall (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) can drop those clients before they reach
the server. This document is the design contract for that sync, for
contributors: the desired set, the reconciler, failures and secrets, the
pieces in Core and Laravel, and how each driver talks to its provider.
Code and reviews are judged against it, as against
[ARCHITECTURE.md](ARCHITECTURE.md). Setting it up, the panel page, each
provider's setup and limits, and the trusted-proxy presets are in the
user guide, [Edge firewalls](../edge-firewalls.md).

Status: phases P1 (Core: contract, value objects, desired set,
reconciler, Cloudflare driver), P2 (AWS WAF, Google Cloud Armor and
Azure WAF drivers) and P3 (the Laravel layer, the recorded sync state in
the panel and the trusted-proxy presets) are done. There is no system
layer (nftables); see [Out of scope](#out-of-scope).

## Outward: pushing bans to the edge

### The desired set

What is pushed and what never is, as users see it, is in
[Edge firewalls](../edge-firewalls.md#what-is-pushed). The contract behind
it:

- Only active `RuleType::Deny` rules are pushed; `RuleType::TemporaryDeny`
  never is. A `Deny` a stage asked for with an expiry is left out too.
- `DesiredBlocklist` reads the bans it pushes newest first
  (`RuleRepository::edgeBans()`, 500 a page, paged by key so a ban saved
  or deleted meanwhile neither repeats nor skips one), the manual bans
  then the rest, and stops at `maxEntries` (1000 by default). Expiring
  automatic bans are never read, however many there are; the rules table
  has an index for each read. `DesiredBlocklist::pushes()` says whether a
  ban is pushed; the Laravel listener queues a sync only for those.
- Bans past the cap are not examined, so the result's `overCap` counts
  all of them, an upper bound of the bans the cap kept out (some would
  have been excluded anyway), and its `excluded` counts only the bans
  examined.

### Safety

`EdgeSafety` refuses an entry that shares any address with:

- a special-purpose range from the IANA registries
  ([IPv4](https://www.iana.org/assignments/iana-ipv4-special-registry/),
  [IPv6](https://www.iana.org/assignments/iana-ipv6-special-registry/))
  (`EdgeSafety::RESERVED`);
- `neverBlock`: addresses and ranges the administrator lists;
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
   removed, including entries added by hand. Items the provider holds
   twice for one entry (a hand edit can add `::ffff:192.0.2.1` next to
   `192.0.2.1`, or `2001:db8::1/64` next to `2001:db8::/64`) are read into
   `EdgeSet::duplicates()` by id and removed too, so the list converges
   on one item per entry; the result counts them as `duplicates`.
4. Apply removals (duplicates first), then additions, in batches of
   `batchSize()` (removals first, so a full list has room). A failed
   batch stops that provider for this run; the result counts what was
   applied.

Because each run converges on the desired set, a failed run, a provider
outage, a ban lifted or expired meanwhile and a hand edit at the provider
are all put right by the next run. Run it from a scheduler (every few
minutes), and, in Laravel, also from a queued job after a ban or an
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
- Credentials come only from configuration, the environment or (in
  Laravel) the encrypted settings, are kept in a `Secret` (hidden from
  `var_dump()`, `serialize()` refused), are sent only in headers, and
  every non-empty credential is redacted from the provider's error text.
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
Edge/AwsWafIpSets         the AWS WAF driver; AwsSigV4 signs its requests
Edge/GoogleAddressGroups  the Google Cloud Armor driver; GoogleServiceAccount signs in
Edge/AzureWafPolicy       the Azure WAF driver; AzureClientCredentials signs in
Edge/AccessToken          an OAuth access token, kept until a minute before it expires
Edge/EdgeSyncRecord       one provider's last recorded run, as the panel shows it
Contracts/EdgeStateRepository  the last run of each provider and the entries it held (in memory, PDO, Laravel DB)
Actions/SyncEdge          runs EdgeSync, records each result, dispatches Events/EdgeSynced
Enums/IpFamily, Enums/EdgeExclusion, Enums/AwsWafScope, Enums/AzureWafPolicyType, Enums/AzureMatchVariable
```

Settings follow the alert module: `EdgeProviders::fromSettings()` takes
flat keys (`cloudflare_api_token`, `aws_region`, ...), leaves a provider
out quietly when all its keys are empty, and leaves it out and reports it
(`InvalidEdgeSetting::$key` names the key) when they are incomplete or
malformed. The driver constructors stay strict. The provider names are
`cloudflare`, `aws`, `google` and `azure`.

The cloud drivers sign in with OAuth (Google, Azure) or sign every request
(AWS) with code of Shieldon's own, so `composer.json` gains no SDK. An
access token lives in memory only, in the driver, and is fetched again a
minute before it expires; a sync run from cron signs in once per run.

## Laravel

The Laravel layer reads `shieldon.edge` in `config/shieldon.php`, with the
values saved on the panel's Edge firewalls page over it.

- `EdgeSetup` reads the settings in force on every run and builds the
  listed drivers with `EdgeProviders::fromSettings()`, again when their
  settings change; `shieldon.edge.providers.aws.region` maps to
  `aws_region`. A driver that cannot be built is named with the config
  key at fault, and the others still sync.
- `QueueEdgeSync` queues `SyncEdgeFirewall` after the events listed in
  [the user guide](../edge-firewalls.md#the-sync-command-and-the-queued-sync).
  The job has one try and is never retried: the schedule converges.
- `EdgeRunner` holds one cache lock (`lock_store`, 30 minutes) around a
  run, shared by the command and the job. The job never releases itself
  on a busy lock, since with one try a released job would fail on its
  next pickup: it queues a new one 30 seconds later instead (unless a
  ban has queued one since).
- `HttpEdgeHttp` sends through Laravel's HTTP client, without following
  redirects, within `timeout` seconds, and names only the provider and
  the class of a failure.
- `DatabaseEdgeStateRepository` records each run (`shieldon_edge_syncs`,
  `shieldon_edge_entries`; a dry run is not). `EdgeStatus` says where a
  ban stands (at the edge, partly, waiting, kept off and why) for the
  Rules page, the blocklist page and `GET {panel}/api/edge`.
- Credentials saved in the panel are `SettingType::Secret`, sealed by the
  encrypter (`APP_KEY`) and opened only where a driver is built.

### The panel

The page and its endpoints, under `{panel}` (`shieldon.panel.path`):

| Endpoint | Permission | What it does |
|---|---|---|
| `GET {panel}/api/edge` | `edge:view` | The providers, their setup problems and their last runs. |
| `POST {panel}/api/edge/test/{provider}` | `edge:test` (10 a minute) | Builds the provider from the saved settings and reads its list. |
| `POST {panel}/api/edge/sync` | `edge:sync` (6 a minute) | Queues `SyncEdgeFirewall` at once. |
| `GET {panel}/api/edge/blocklist/{provider}` | `edge:view` | What the provider held after its last sync, paged and searched (the page `{panel}/edge/blocklist/{provider}`). |
| `POST {panel}/api/edge/blocklist` `{ip}` | `edge:create` (30 a minute) | Add address. |
| `POST {panel}/api/edge/blocklist/remove` `{addresses, keep_ban}` | `edge:delete` (30 a minute) | Remove, up to 100. |
| `GET {panel}/api/edge/ranges`, `.../ranges/{edge}`, `.../ranges/{edge}/check` | `edge:view` | The presets' ranges, one edge's list, and an address checked against it (the page `{panel}/edge/ranges/{edge}`). |
| `POST`, `DELETE {panel}/api/edge/ranges/{edge}` | `edge:create`, `edge:delete` (30 a minute) | Add or remove ranges. |
| `POST {panel}/api/edge/ranges/{edge}/reset`, `.../refresh` | `edge:update` (30 and 6 a minute) | Reset to the shipped ranges; refresh from the provider. |

The REST API (`{panel}/api/v1`) serves the same edge endpoints, with
the same permissions, except the ranges; its test and sync keep their
limits, and the rest are held to the key's rate limit.

- **What each provider holds** reads only what the sync recorded
  (`EdgeStateRepository::entries()` and `countEntries()`, paged and
  searched in the database) and the bans in force; it never calls the
  provider. Entries are ordered by the text of their CIDR (so `45.x`
  follows `2a0b::`). Where a ban stands comes from `EdgeStatus`, as on the
  Rules page, and the cap is applied as `DesiredBlocklist` applies it,
  most recent bans first, so the page agrees with what the next sync does
  and does no more work than a sync.
- **Add address** is `BanIp`, reason "banned by an administrator".
  **Remove** is `UnbanIp`, or `KeepOffEdge` through `UpdateSettings`,
  which stores the `never_block` list in force with the new addresses.
- **Edge network ranges** reads `EdgeRangesStore` (a row of
  `shieldon_files`, or the shipped ranges) and edits it through
  `EdgeRangesEditor`, which `shieldon:edge-ranges` uses too. Ranges added
  by hand are checked by `EdgeRanges::manual()`, stricter than a
  provider's list (`EdgeSafety::RESERVED` is refused on top of the
  width checks).
- A refresh replaces the list with the provider's, edits included:
  keeping hand-made additions as a second list merged into every refresh
  would leave a range the provider has dropped trusted with nothing to
  show it, which is the worse failure for the client-IP logic.
- Every endpoint names its permission (`edge:view`, `edge:create`,
  `edge:update`, `edge:delete`, `edge:sync`, `edge:test`, and
  `edge_credentials:update` checked in `SettingsController`), checks the
  CSRF token on the panel's routes (the REST API under
  `{panel.path}/api/v1` takes a Bearer key and no CSRF token instead),
  and is recorded in the audit log at the entry point
  (`edge.sync`, `edge.blocklist_add`, `edge.blocklist_remove`,
  `edge.ranges_*`, `edge_credentials.update`).

## How each driver talks to its provider

### Cloudflare

The [Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/endpoints/):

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
- A change sent while a bulk operation is in progress is, by the
  [endpoints page](https://developers.cloudflare.com/waf/tools/lists/lists-api/endpoints/),
  queued and processed in order; by the
  [create items reference](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/create/)
  and the [Lists API overview](https://developers.cloudflare.com/waf/tools/lists/lists-api/)
  (HTTP 429), refused. The driver waits for each operation before
  sending the next, which is right either way; a 429 from another
  client's change is reported, and the next run retries.
- `normalize()` refuses IPv4 ranges wider than /8 and IPv6 ranges wider
  than /12.

### AWS WAF

The [WAFV2 API](https://docs.aws.amazon.com/waf/latest/APIReference/Welcome.html):
JSON 1.1 `POST https://wafv2.{region}.amazonaws.com/` with
`X-Amz-Target: AWSWAF_20190729.{Action}`, signed with
[Signature Version 4](https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html)
for the service `wafv2`. That endpoint serves the commercial and
GovCloud (`us-gov-*`) Regions; China (`cn-*`, `amazonaws.com.cn`) and
isolated (`*-iso*-*`) Regions are refused as an `aws_region` setting
error. `AwsSigV4` is Shieldon's own and is checked against the
[AWS SigV4 test suite](https://github.com/awslabs/aws-c-auth/tree/main/tests/aws-signing-test-suite/v4)
(`tests/Core/Edge/AwsSigV4Test.php`).

- Read: [`GetIPSet`](https://docs.aws.amazon.com/waf/latest/APIReference/API_GetIPSet.html)
  for each set; the lock tokens go to `EdgeSet::$versions` under `ipv4`
  and `ipv6`.
- Change: [`UpdateIPSet`](https://docs.aws.amazon.com/waf/latest/APIReference/API_UpdateIPSet.html)
  replaces the whole address list **and the description** and needs the
  `LockToken` of the last `GetIPSet`. So `apply()` reads the set again,
  applies the batch to what it holds then (a hand edit made meanwhile is
  kept for the next run to judge), sends the description back, and
  updates with the fresh token; only the sets a batch touches are
  updated. On `WAFOptimisticLockException` it reads and tries again, on
  `ThrottlingException` it waits (one second, then two) and tries again,
  three tries in all.

### Google Cloud Armor

The [Network Security API](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups):

- Sign-in: `GoogleServiceAccount` signs a JWT (RS256, with PHP's openssl
  extension; claims `iss`, `scope` `https://www.googleapis.com/auth/cloud-platform`,
  `aud`, `iat`, `exp` one hour later) and exchanges it at
  `https://oauth2.googleapis.com/token`
  ([service accounts](https://developers.google.com/identity/protocols/oauth2/service-account#httprest)).
  The key file's own `token_uri` is not followed. The access token is
  kept in memory and reused until a minute before it expires.
- Read: `GET /v1/projects/{project}/locations/{location}/addressGroups/{group}`;
  the items are kept as Google holds them, so a removal names them
  exactly.
- Change: `POST .../{group}:removeItems`, then `.../{group}:addItems`,
  with `{"items": [...]}`. Each starts a long-running operation, polled
  at `GET /v1/{operation name}` once a second, up to 120 polls, until it
  is `done`.

### Azure WAF

Azure Resource Manager:

- Sign-in: the [client credentials flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow),
  `POST https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token`
  with scope `https://management.azure.com/.default`. The access token is
  kept in memory and reused until a minute before it expires.
- Read and write the whole policy:
  [Front Door](https://learn.microsoft.com/en-us/rest/api/frontdoorservice/webapplicationfirewall/policies/create-or-update)
  (`Microsoft.Network/FrontDoorWebApplicationFirewallPolicies`,
  api-version 2024-02-01) or
  [Application Gateway](https://learn.microsoft.com/en-us/rest/api/application-gateway/web-application-firewall-policies/create-or-update)
  (`Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies`,
  api-version 2024-05-01). `apply()` reads the policy again, applies
  the batch to Shieldon's rules as they are then, and writes it back,
  JSON objects kept as objects, so nothing else changes.
- Concurrency: the policy's `etag` is kept in `EdgeSet::$versions` under
  `policy` and sent back in the body and in `If-Match`. Neither REST
  reference documents an `If-Match` parameter, so Shieldon cannot promise
  Azure checks it: when Azure refuses a write as a conflict (HTTP 409 or
  412) the driver reads and tries again, three tries in all; when it
  does not check, the last write wins and the next run converges.
- A Front Door write may answer 202 (accepted, still running); the driver
  then reads the policy once a second, up to 120 times, until its
  `provisioningState` is `Succeeded`, and reports `Failed` or `Canceled`.

## Inward: the real client IP behind an edge

The presets, their headers and ranges are in
[Edge firewalls](../edge-firewalls.md#the-real-client-ip-behind-an-edge).
The design:

- A preset (`TrustedEdge`) names the edge's header and its published
  ranges, and `VisitorFactory::forEdge()` reads the header only when the
  connection comes from those ranges (or the proxies listed next to
  them), walking `X-Forwarded-For` from the right as before.
- The ranges ship as data in `src/Core/Http/EdgeRanges/` with their
  publication date. In Laravel, `EdgeRangesStore` keeps the refreshed
  copy in the database, cached in the settings cache store, and it wins
  over the shipped data. Plain PHP reads refreshed files with
  `EdgeRanges::load($edge, $directory)`; see
  [Without Laravel](../without-laravel.md#edge-firewall).
- Maintainers refresh the shipped files before a release:
  `php artisan shieldon:edge-ranges --path=src/Core/Http/EdgeRanges`.
- In Laravel the preset covers Shieldon's own `Visitor` only; Laravel's
  `TrustProxies` and `Request::ip()` are left alone.

## Phases

- P1 (done): Core contract, value objects, desired set with the safety
  exclusions and the cap, reconciler with dry run, Cloudflare driver,
  `Psr18EdgeHttp`, the plain PHP example
  ([Without Laravel](../without-laravel.md#edge-firewall), run by
  `tests/Core/PlainPhpEdgeTest.php`).
- P2 (done): the AWS WAF, Google Cloud Armor and Azure WAF drivers in
  Core, with `AwsSigV4`, `GoogleServiceAccount` and
  `AzureClientCredentials`, and their settings in
  `EdgeProviders::fromSettings()`.
- P3 (done): Laravel: configuration and `.env` keys, `HttpEdgeHttp`,
  `shieldon:edge-sync [--dry-run]` (schedulable), a queued sync after
  bans and unbans, `shieldon:doctor [--edge]` checks, the recorded sync
  state in the panel, and the trusted-proxy presets with
  `shieldon:edge-ranges` (inward).

## Out of scope

- Temporary bans at the edge (see [The desired set](#the-desired-set)).
- The system layer (nftables, iptables, ipset) on the server itself: it
  needs a root helper that PHP could drive, and behind a CDN, a load
  balancer or a proxy the server sees the proxy's address, so a ban
  would block the proxy. A single server reached directly can let
  fail2ban read a log of bans; see [fail2ban](../fail2ban.md).
- Cloud SDKs: the drivers speak the providers' HTTP APIs through PSR-18,
  and the few pieces they need (SigV4, a service-account JWT, an Entra ID
  token) are implemented in Core, so `composer.json` gains no SDK.
