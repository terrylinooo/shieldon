# Edge firewalls

Shieldon decides who is banned; an edge firewall (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) can drop those clients before they reach
the server. This document is the design contract for that sync and the
setup guide for each provider. Code and reviews are judged against it, as
against [ARCHITECTURE.md](ARCHITECTURE.md).

Status: phases P1 (Core: contract, value objects, desired set,
reconciler, Cloudflare driver), P2 (AWS WAF, Google Cloud Armor and
Azure WAF drivers) and P3 (the Laravel layer, the recorded sync state in
the panel and the trusted-proxy presets) are done. There is no system
layer (nftables); see [Out of scope](#out-of-scope).

## Outward: pushing bans to the edge

### What is pushed

- **Permanent bans only**: active `RuleType::Deny` rules, that is manual
  bans (with or without an expiry), temporary bans escalated to
  permanent ones and bans for good a stage asked for (the honeypot's,
  the scanner probes').
  A ban a stage asked for with an expiry is not pushed: it would churn
  the edge list and could push the manual bans past the cap. Temporary bans (`RuleType::TemporaryDeny`) are not
  pushed: the firewall challenges those visitors, and solving the CAPTCHA
  lifts the ban, which a client dropped at the edge could never do.
- **Manual bans first, then the most recent, up to a cap.**
  `DesiredBlocklist` reads the bans it pushes newest first
  (`RuleRepository::edgeBans()`, 500 a page, paged by key so a ban saved
  or deleted meanwhile neither repeats nor skips one), the manual bans
  then the rest, and stops at `maxEntries` (1000 by default), so
  automatic bans never take a manual ban's place. Expiring automatic
  bans are never read, however many there are; the rules table has an
  index for each read. `DesiredBlocklist::pushes()` says whether a ban is pushed;
  the Laravel listener queues a sync only for those. Older bans past the cap stay with the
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
minutes), and, in Laravel (P3), also from a queued job after a ban or an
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
flat keys, leaves a provider out quietly when all its keys are empty, and
leaves it out and reports it (`InvalidEdgeSetting::$key` names the key)
when they are incomplete or malformed. The driver constructors stay strict.
Each provider's keys are under its setup below; the provider names are
`cloudflare`, `aws`, `google` and `azure`.

The cloud drivers sign in with OAuth (Google, Azure) or sign every request
(AWS) with code of Shieldon's own, so `composer.json` gains no SDK. An
access token lives in memory only, in the driver, and is fetched again a
minute before it expires; a sync run from cron signs in once per run.

## Laravel

The Laravel layer (P3) reads `shieldon.edge` in `config/shieldon.php`,
with the values saved on the panel's Edge firewalls page over it (see
[The panel](#the-panel) below); `config/shieldon.php` documents every key
next to it. In `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

The keys of the other providers follow the same pattern
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
and map one to one to the settings under [Providers](#providers):
`shieldon.edge.providers.aws.region` is `aws_region`. `EdgeSetup` builds
the listed drivers with `EdgeProviders::fromSettings()`; a driver that
cannot be built is named with the config key at fault
(`shieldon.edge.providers.cloudflare.list_id`), and the others still
sync. `never_block` takes addresses and CIDR ranges, and the IP allow
list in force (settings and config) is never pushed either.

- `php artisan shieldon:edge-sync [--dry-run]` reconciles every listed
  provider, prints one line per provider (`+added -removed`, held,
  left out, over the cap; `-v` lists the changes) and exits with 1 when
  one failed. Schedule it once for all your servers, for instance
  `Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer()`
  (`onOneServer()` needs a default cache store every server shares; see
  [SCALING.md](SCALING.md#scheduling)).
- With `sync_on_change` (on by default), a permanent ban, an unban of a
  permanent ban, an allow, a change to the allow list in the settings
  (`rules.ip.allow`), an escalation or a prune that removed rules
  queues `SyncEdgeFirewall` after `delay` seconds; a burst of bans
  queues one job. The job is never retried: the schedule converges.
  A queue that is down is reported to the exception handler and never
  fails the request that banned.
- The command and the job take one cache lock (`lock_store`, 30
  minutes), so they never run at once (on several servers, only when
  `lock_store` is a store they share: redis, memcached, database or
  dynamodb; `shieldon:doctor` warns about file and array); a busy lock
  skips the run (exit 0) or makes the job queue a new one 30 seconds
  later (unless a ban has queued one since); the job never releases
  itself, since with one try a released job would fail on its next
  pickup.
- `HttpEdgeHttp` sends through Laravel's HTTP client (so `Http::fake()`
  works in tests), without following redirects, within `timeout`
  seconds, and names only the provider and the class of a failure.
- Each run is recorded (`shieldon_edge_syncs`, `shieldon_edge_entries`;
  a dry run is not). The panel's dashboard shows the last run of each
  provider, and each permanent ban on the Rules page says whether it is
  at the edge, partly, waiting for the next sync, or kept off it and
  why (a safety exclusion, or a provider that cannot hold it, such as an
  IPv6 ban without an AWS IPv6 set). `GET {panel}/api/edge` returns
  the same.
- `php artisan shieldon:doctor` checks that each listed driver can be
  built, the exclusions, the cap, the dry run, the queue and the last
  run; `--edge` also asks each provider for its list, which proves the
  credentials and the permissions without changing anything.

### The panel

The panel's **Edge firewalls** page (`{panel}/edge`) sets up the same
keys without a deploy: the switch of each provider (`edge.drivers`),
`dry_run`, `sync_on_change`, `skip_trusted_bots`, `max_entries`,
`never_block`, and every field of every provider
(`edge.providers.<provider>.<field>`, the names above). They are
run-time settings (`SettingsSchema`), so the same rules hold as on the
Settings page:

- A value saved there replaces the one in `config/shieldon.php` and
  `.env`; "Use config value" forgets it and brings that one back. Each
  field says where its value comes from.
- `EdgeSetup` reads the settings in force on every run and builds the
  drivers again when their settings change, so the next sync uses the
  change; with `sync_on_change`, the change itself queues one.
- Switching a provider on is refused when it cannot be built (a missing
  or malformed field), with the message next to the field.
- Credentials (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) are
  `SettingType::Secret`: stored only encrypted with Laravel's encrypter
  (`APP_KEY`), never sent back to the browser (the API says only whether
  one is set and where it comes from), never logged, and never in a
  message. The page offers Enter or Replace, Clear (no credential, even
  if `.env` has one) and Use config value. The Google key must be the
  JSON itself (pasted or loaded from its file); a path to the key file
  is read only from `config/shieldon.php`, so the panel cannot make the
  server read files.
- After `APP_KEY` changes, the stored credentials cannot be decrypted
  unless the old key is listed in `APP_PREVIOUS_KEYS`: those providers
  report "stored encrypted with another key", and `shieldon:doctor`
  names the settings to enter again.
- **Test connection** (`POST {panel}/api/edge/test/{provider}`) builds
  the provider from the saved settings, whether it is switched on or
  not, and reads its list: the number of entries held, or the provider's
  safe message. **Sync now** (`POST {panel}/api/edge/sync`) queues
  `SyncEdgeFirewall` at once, as a ban does, so `dry_run` and the lock
  apply; on the `sync` connection it runs before the page hears back.
  Both are behind the `viewShieldon` gate, CSRF-checked, and limited to
  10 and 6 a minute.
- The trusted-proxy preset (`shieldon.trusted_proxies.preset`) is shown
  read-only: it is read once per process, and a wrong edge would give
  every visitor the edge's own address.

#### What each provider blocks

"View addresses" in the sync status opens `{panel}/edge/blocklist/{provider}`
for each provider switched on. It reads only what the sync recorded
(`EdgeStateRepository::entries()` and `countEntries()`, paged and
searched in the database, so a provider holding tens of thousands of
entries is never sent at once) and the bans in force; it never calls the
provider. Entries are listed in text order of their CIDR (fixed, so pages
are stable, but IPv4 and IPv6 interleave and `45.x` follows `2a0b::`);
the search matches a part of a CIDR, and a whole address is first
written the canonical way (`2001:0DB8::1` finds `2001:db8::1/128`).
Three lists:

- **Held**: the entries the provider held after the sync whose time the
  page shows, each with the permanent ban it stands for (reason, since
  when, a link to it on the Rules page) and what the next sync does with
  it: kept, or "Removed at next sync" with why (no permanent ban any
  more, an exclusion such as `never_block`, or past the cap).
- **Waiting**: permanent bans the provider does not hold yet.
- **Kept off**: permanent bans the next sync leaves out, with the
  exclusion (`EdgeExclusion`).

Where a ban stands comes from `EdgeStatus`, as on the Rules page, and the
cap is applied as `DesiredBlocklist` applies it, most recent bans first,
so the page agrees with what the next sync does and does no more work
than a sync.

The permanent bans stay the one source of what is pushed: the
reconciler takes anything else off the provider at the next sync. So the
page changes them, through the same actions as the Rules page:

- **Add address** (`POST {panel}/api/edge/blocklist`, `{ip}`) is
  `BanIp`: a permanent ban, reason "banned by an administrator". Rules
  hold single addresses, so a range is refused (keep a range off the
  edge with `never_block`); an address that has a rule already answers
  409, to be changed on the Rules page.
- **Remove**, for one entry or a selection of up to 100
  (`POST {panel}/api/edge/blocklist/remove`, `{addresses, keep_ban}`),
  asks first how: lift the ban (`UnbanIp`, and the filters' counts start
  over, as on the Rules page), or keep the ban on the site and add the
  addresses to the `edge.never_block` run-time setting (`KeepOffEdge`,
  through `UpdateSettings`, so the list in force, the configuration's
  included, is stored with them; the dialog says so, since a later change
  to `never_block` in `config/shieldon.php` then applies only after "Use
  config value" on the Edge firewalls page).

Both are stored in the database, announced by the usual events
(`IpBanned`, `IpUnbanned`, `SettingsUpdated`), and so queue a sync when
`sync_on_change` is on; until it runs the entry shows as waiting or
"Removed at next sync". The panel keeps no separate audit log; the
events are where to listen for one. The endpoints sit behind the
`viewShieldon` gate, check the CSRF token and allow 30 changes a minute.

#### The edge networks' ranges

The **Edge network ranges** card lists the four presets' ranges as every
server reads them (`EdgeRangesStore`: the copy in the database, or the
ranges Shieldon ships): whether it is the preset in use, where they come
from (shipped, refreshed on a date, or edited by an administrator on a
date, with the source URL), how many IPv4 and IPv6 ranges, and why a
stored copy cannot be used, if it cannot. `{panel}/edge/ranges/{edge}`
lists them (searched, paged), checks whether an address is inside, and
edits the database copy through `EdgeRangesEditor`, which
`shieldon:edge-ranges` uses too:

- **Add ranges**: each is checked by `EdgeRanges::manual()`, stricter than
  a provider's list: besides the width a provider's list is held to (no
  `0.0.0.0/0`, nothing wider than the edge has), a private, loopback,
  documentation or other special-purpose range (`EdgeSafety::RESERVED`)
  is refused, since no edge connects from one and trusting it would let
  anyone name their own client IP. A load balancer of your own belongs
  in `shieldon.trusted_proxies.proxies`.
- **Remove** asks first, and at least one range must stay.
- **Refresh** fetches Cloudflare's or AWS's published list (Azure's file
  moves every week: use `shieldon:edge-ranges azure --file`; Google
  publishes none). **Reset** deletes the copy, so the shipped ranges
  apply again; it is offered whenever a copy is stored, a copy that
  cannot be read included, so a broken copy can be cleared from the
  panel.

An edit is made to the ranges in force and stored whole, marked with
its date. A refresh replaces the list with the provider's, edits
included, and the page says so: keeping hand-made additions as a second
list merged into every refresh would leave a range the provider has
dropped trusted with nothing to show it, which is the worse failure for
the client-IP logic. Every change is written to the database and to the
settings cache store, so every server uses it within a minute, without a
deploy. These endpoints are behind the same gate and CSRF check, with
30 changes a minute and 6 refreshes.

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

### AWS WAF (P2, done)

Two **IP sets**, one `IPV4` and one `IPV6` (an IP set holds one address
version), each referenced by an IP set reference statement in a Block
rule of the web ACL. One driver, `AwsWafIpSets`, keeps both, so no ban is
reported as unsupported; give it only one set and the other version's
bans are left out as `unsupported`.

Setup:

1. Create the IP sets in the web ACL's Region (for CloudFront, scope
   `CLOUDFRONT` in `us-east-1`), for example `shieldon-v4` (IPv4) and
   `shieldon-v6` (IPv6), empty. Use them for nothing else.
2. Add a rule to the web ACL: "IP set" match on each set, action Block
   (or one rule with an OR statement over both).
3. Create an IAM identity for the sync with only this policy (the two
   ARNs are on each IP set's page):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   With `aws_scope` `CLOUDFRONT` the sets are global, so their ARNs read
   `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`.
   ([actions, resources and condition keys for AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Configure `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` with `aws_ipv4_set_id`, `aws_ipv6_set_name` with
   `aws_ipv6_set_id`, and `aws_scope` (`REGIONAL`, the default, or
   `CLOUDFRONT`). With temporary credentials, also `aws_session_token`;
   they expire, so whatever runs the sync must refresh them.

How the driver talks to the
[WAFV2 API](https://docs.aws.amazon.com/waf/latest/APIReference/Welcome.html):
JSON 1.1 `POST https://wafv2.{region}.amazonaws.com/` with
`X-Amz-Target: AWSWAF_20190729.{Action}`, signed with
[Signature Version 4](https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html)
for the service `wafv2`. That endpoint serves the commercial and
GovCloud (`us-gov-*`) Regions
([AWS WAF endpoints](https://docs.aws.amazon.com/general/latest/gr/waf.html));
China (`cn-*`, `amazonaws.com.cn`) and isolated (`*-iso*-*`) Regions are
refused as an `aws_region` setting error. `AwsSigV4` is Shieldon's own and is checked
against the [AWS SigV4 test suite](https://github.com/awslabs/aws-c-auth/tree/main/tests/aws-signing-test-suite/v4)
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
- Addresses go out in CIDR notation (`192.0.2.44/32`); every range but
  `/0` is accepted.

Limits ([AWS WAF quotas](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10,000 addresses in CIDR notation per IP set (fixed; the driver refuses
to write more, so keep `maxEntries` within 10,000 per version); 100 IP
sets per account and Region by default; one call per second to an
Update action and five per second to a Get action, per account and
Region, which the batch size of 10,000 (the default and the maximum)
keeps a run well within.

### Google Cloud Armor (P2, done)

A Cloud Armor security policy rule holds only ten ranges
([quotas](https://docs.cloud.google.com/armor/quotas)), so bans go to
Network Security **address groups** referenced by one deny rule. A group
is IPv4 or IPv6, fixed at creation, as is its capacity
([overview](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
so `GoogleAddressGroups` keeps two, one per version (either may be left
out). Address groups need **Cloud Armor Enterprise** and work with
global backend security policies only.

Setup ([configure address groups](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Enable the Network Security API (`networksecurity.googleapis.com`).
2. Create the groups, for example:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Add a deny rule to the backend security policy, expression
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Create a service account and a JSON key for it, and grant it, on the
   project, a custom role with only `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` and
   `networksecurity.operations.get` (the permissions the
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   and [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems)
   references name, and reading the operations they start). The
   predefined Compute Network Admin role also works, but grants much
   more.
5. Configure `google_credentials` (the JSON key itself, or the path of
   the file holding it, readable by the sync only), `google_ipv4_group`
   and/or `google_ipv6_group`, and optionally `google_project_id` (the
   key's `project_id` by default) and `google_location` (`global`).

How the driver talks to the
[Network Security API](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups):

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

Limits ([quotas](https://docs.cloud.google.com/armor/quotas)): a group
holds up to the capacity set at its creation, at most 150,000 IPv4 or
50,000 IPv6 ranges; one call changes at most 50,000 IPv4 or 20,000 IPv6
ranges, so the batch size (1000 by default) is at most 20,000. The
capacity of all project-scoped groups also counts against a per-project
and per-organization quota, an IPv6 range three times. Keep `maxEntries`
within the groups' capacity; past it Google refuses the change and the
result says so.

### Azure WAF (P2, done)

Custom rules with an `IPMatch` condition in a **Front Door** or an
**Application Gateway** WAF policy. `AzureWafPolicy` owns the rules named
`{prefix}1`, `{prefix}2`, ... (`ShieldonBans1`, ... by default) with the
priorities from `azure_first_priority` up (90 to 99 by default), and
leaves every other rule and setting of the policy as it reads it. One
rule holds at most 600 ranges, so the bans are split across as many rules
as they need, up to `azure_max_rules` (10 by default).

Setup:

1. Create (or pick) the WAF policy associated with the Front Door
   endpoint or the Application Gateway. Keep the priorities
   `azure_first_priority` to `azure_first_priority + azure_max_rules - 1`
   free: the sync refuses to run while another rule holds one.
2. Register an app in Entra ID, create a client secret for it, and give
   its service principal, on the policy only, a custom role with:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     and `/write`;
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     and `/write`
   ([networking permissions](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Configure `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, the default, or
   `application_gateway`), and optionally `azure_rule_prefix`,
   `azure_first_priority`, `azure_max_rules`, `azure_values_per_rule`,
   `azure_match_variable` and `azure_ipv6` (below).

How the driver talks to Azure Resource Manager:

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

The address a rule compares:

- Front Door has `SocketAddr`, the address that connected to Front Door,
  and `RemoteAddr`, the original client address, usually from
  `X-Forwarded-For`, which the client can write
  ([IP restriction rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` is the TCP peer, which Front Door passes on as
  `X-Azure-SocketIP` and appends as the rightmost `X-Forwarded-For`
  entry; `RemoteAddr` matches `X-Azure-ClientIP`, which Microsoft says
  "can be arbitrarily overwritten by a user"
  ([Front Door HTTP headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  The driver uses `SocketAddr` by default, one a banned client cannot
  change. `azure_match_variable` must agree with the header Shieldon
  reads the client IP from: with `SocketAddr`, read `X-Azure-SocketIP`
  (or the rightmost `X-Forwarded-For` entry), never `X-Azure-ClientIP`,
  or Shieldon bans an address the client wrote and the edge rule
  compares another (a forged `X-Forwarded-For` could even get someone
  else's address blocked). Set `RemoteAddr` only when a trusted proxy
  sits in front of Front Door and Shieldon reads the address it
  forwards.
- Application Gateway rules compare `RemoteAddr`, the address of the
  connection, and its `IPMatch` takes IPv4 only
  ([custom rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  IPv6 bans are left out as `unsupported`.
- The Front Door references do not say whether `IPMatch` takes IPv6, so
  IPv6 bans are left out there too unless `azure_ipv6` is set; try it on
  your policy before you set it, since a refused write stops the IPv4
  bans as well.

Limits ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 custom rules per policy on both, shared with your own rules; 600 IP
ranges per custom rule (Front Door classic) or per match condition (Front
Door Standard and Premium); 540 IP ranges per match condition on
Application Gateway, 600 with CRS 3.2 or DRS. `azure_values_per_rule` is
600 on Front Door and 540 on Application Gateway by default (at most
600), and Application Gateway priorities run from 1 to 100. The driver
refuses to write more than `azure_max_rules × azure_values_per_rule`
entries (6,000 or 5,400 by default); keep `maxEntries` within it.

## Inward: the real client IP behind an edge

Behind an edge, `REMOTE_ADDR` is the edge's address: every ban would fall
on the edge. A preset (`TrustedEdge`) names the edge's header and its
published ranges, and `VisitorFactory::forEdge()` reads the header only
when the connection comes from those ranges (or the proxies listed next
to them), walking `X-Forwarded-For` from the right as before.

| Preset | Header | Ranges trusted | Sources |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Cloudflare's IP ranges | [HTTP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFront's origin-facing servers (`CLOUDFRONT_ORIGIN_FACING`) | [Custom origin behaviour](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json syntax](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (or `gcp`) | `X-Forwarded-For`, less the load balancer's own address | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | the `AzureFrontDoor.Backend` service tag | [Front Door headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [origin security](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [service tags download](https://www.microsoft.com/download/details.aspx?id=56519) |

- Google's load balancer appends `client, load-balancer` to
  `X-Forwarded-For`, so the preset skips one entry after each hop from
  Google's ranges, and only then; a reverse proxy of your own in front
  of PHP does not shift the client.
- `X-Azure-SocketIP` is the address Front Door's `SocketAddr` rules
  compare; the client-writable `X-Azure-ClientIP` is never read.
- An AWS Application Load Balancer has no published ranges: add its
  subnets to `proxies`. Behind CloudFront and an ALB, the preset trusts
  both.
- The ranges ship as data in `src/Core/Http/EdgeRanges/` with their
  publication date. `php artisan shieldon:edge-ranges [preset]` fetches
  Cloudflare's and AWS's lists (or reads Azure's service tags file with
  `--file`, since Microsoft publishes it behind a download page) and
  stores them in the database (`EdgeRangesStore`, a row of the
  `shieldon_files` table), which then wins over the shipped data. Every
  server reads that one copy, so run it on one server:
  `Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer()`.
  A request reads the copy from the settings cache store (the table on a
  miss, then once per `cache_ttl`), and a refresh writes it into the
  cache at once; a long-running worker keeps it in memory for a minute.
  Nothing is fetched on a request. Google documents its ranges in prose
  only, so they change with a Shieldon release. `shieldon:doctor` warns
  when the ranges in use are more than 90 days old or the stored copy
  cannot be read or used. The panel shows the same copy and edits it
  ([The panel](#the-edge-networks-ranges)); a later refresh replaces
  those edits.
- Plain PHP reads refreshed files with `EdgeRanges::load($edge,
  $directory)`; `shieldon:edge-ranges --path=<dir>` writes one
  (atomically), as does `EdgeRanges::write()`. Files are per server:
  refresh them on each, or keep the directory on shared storage
  ([SCALING.md](SCALING.md#without-laravel)).
- Maintainers refresh the shipped files the same way
  (`shieldon:edge-ranges --path=src/Core/Http/EdgeRanges`) before a
  release.

In Laravel, `shieldon.trusted_proxies.preset`
(`SHIELDON_TRUSTED_PROXY_PRESET`) turns this on for Shieldon's own
`Visitor`. One preset at a time: the edges send different headers.
Laravel's `TrustProxies` and `Request::ip()` are left alone, so configure
them too for the rest of the app (for Cloudflare, trust its ranges and
read `CF-Connecting-IP`, or use a package that does).

## Phases

- P1 (done): Core contract, value objects, desired set with the safety
  exclusions and the cap, reconciler with dry run, Cloudflare driver,
  `Psr18EdgeHttp`, README example.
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

- Temporary bans at the edge (see [What is pushed](#what-is-pushed)).
- The system layer (nftables, iptables, ipset) on the server itself: it
  needs a root helper that PHP could drive, and behind a CDN, a load
  balancer or a proxy the server sees the proxy's address, so a ban
  would block the proxy. A single server reached directly can let
  fail2ban read a log of bans; the README shows how ("Blocking on the
  server with fail2ban").
- Cloud SDKs: the drivers speak the providers' HTTP APIs through PSR-18,
  and the few pieces they need (SigV4, a service-account JWT, an Entra ID
  token) are implemented in Core, so `composer.json` gains no SDK.
