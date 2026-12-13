# Edge firewalls

[All documentation](README.md)

Shieldon decides who is banned; an edge firewall (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) can drop those clients before they reach
the server. This page covers what is pushed and what never is, setting
it up in Laravel and on the panel's Edge firewalls page, each provider's
setup and limits, and reading the client's real address behind an edge.
Outside Laravel, see [Without Laravel](without-laravel.md#edge-firewall);
for the design of the sync, see [EDGE.md](design/EDGE.md).

- [What is pushed](#what-is-pushed)
- [What is never pushed](#what-is-never-pushed)
- [How the sync works](#how-the-sync-works)
- [Setting it up](#setting-it-up)
- [The Edge firewalls page](#the-edge-firewalls-page)
- [Providers](#providers)
- [The real client IP behind an edge](#the-real-client-ip-behind-an-edge)

## What is pushed

- **Permanent bans and manual bans**: every manual ban (with or without
  an expiry), temporary bans escalated to permanent ones, and bans for good a stage
  asked for (the [honeypot](honeypot.md)'s, the
  [scanner probes](scanner-probes.md)'). A ban a stage asked for with an
  expiry is not pushed: it would churn the edge list and could push the
  manual bans past the cap.
- **Temporary bans stay in the application.** The firewall challenges
  those visitors, and solving the CAPTCHA lifts the ban, which a client
  dropped at the edge could never do.
- **Manual bans first, then the most recent, up to a cap**
  (`SHIELDON_EDGE_MAX_ENTRIES`, 1,000), so automatic bans never take a
  manual ban's place. Older bans past the cap stay with the firewall,
  which still refuses them. Keep the cap within the provider's limit
  (see each [provider](#providers)).

## What is never pushed

An entry is never pushed when it shares any address with:

- a special-purpose range: private, loopback, link-local, CGNAT,
  documentation, benchmarking, multicast and reserved space;
- `shieldon.edge.never_block`: addresses and ranges you list, such as the
  server's own addresses, its load balancers and the office;
- the IP allow list in force (settings and config);
- a crawler `TrustedBotRule` verified (`edge.skip_trusted_bots`, on by
  default).

## How the sync works

Each run reads the provider's list, compares it with the bans that should
be there and applies the difference, so lifted and expired bans leave the
list, and a failed run, an outage at the provider or a hand edit is put
right by the next run. Shieldon removes whatever it did not put there, so
**give Shieldon a list of its own**, blocked by one WAF rule. A provider
that is down never slows a request: nothing here runs on the request
path. No cloud SDK is needed.

## Setting it up

Set the providers up on the panel's
[Edge firewalls page](#the-edge-firewalls-page) (switch a provider on,
fill in its fields, "Test connection", "Sync now"), or name the
providers and their credentials in `.env`:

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
and map one to one to the fields under [Providers](#providers):
`shieldon.edge.providers.aws.region` is `SHIELDON_EDGE_AWS_REGION`.
`config/shieldon.php` lists every key. A provider that cannot be built is
named with the config key at fault
(`shieldon.edge.providers.cloudflare.list_id`), and the others still
sync. `never_block` takes addresses and CIDR ranges.

Check the setup, then see what a sync would change:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` proves the credentials and the permissions without changing
anything; the doctor also checks that each listed provider can be built,
the exclusions, the cap, the dry run, the queue and the last run.

Then schedule the sync, once for all your servers:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` needs a default cache store every server shares; see
[Running on several servers](several-servers.md#scheduling).

### The sync command and the queued sync

- `php artisan shieldon:edge-sync [--dry-run]` reconciles every listed
  provider, prints one line per provider (`+added -removed`, held, left
  out, over the cap; `-v` lists the changes) and exits with 1 when one
  failed.
- With `edge.sync_on_change` (on by default), a permanent ban, an unban
  of a permanent ban, an allow, a change to the allow list in the
  settings (`rules.ip.allow`), an escalation or a prune that removed
  rules queues a sync after `edge.delay` seconds (10); a burst of bans
  queues one job. The job is never retried: the schedule converges. A
  queue that is down is reported to the exception handler and never
  fails the request that banned. Run a queue worker: on the `sync`
  connection the request that bans waits for the provider.
- The command and the job take one cache lock (`edge.lock_store`, 30
  minutes), so they never run at once (on several servers, only when
  `lock_store` is a store they share: redis, memcached, database or
  dynamodb; `shieldon:doctor` warns about file and array). A busy lock
  makes the command skip the run (exit 0) and the job queue a new one 30
  seconds later (unless a ban has queued one since).
- `edge.dry_run` makes every run only report what it would change, as
  `--dry-run` does.
- Calls to the providers go through Laravel's HTTP client (so
  `Http::fake()` works in tests), without following redirects, within
  `edge.timeout` seconds (10).
- Each run is recorded (`shieldon_edge_syncs`, `shieldon_edge_entries`;
  a dry run is not). The panel's dashboard shows the last run of each
  provider, and each permanent ban on the Rules page says whether it is
  at the edge, partly, waiting for the next sync, or kept off it and
  why (an exclusion, or a provider that cannot hold it, such as an IPv6
  ban without an AWS IPv6 set). `GET {panel.path}/api/edge` returns the
  same.

## The Edge firewalls page

![The Edge firewalls page: the last sync of each provider with a link to the addresses it holds, the options every sync follows, the providers switched on, the edge in front of the site, and the Cloudflare card with its write-only API token, its fields, a link to its setup guide and a connection test.](../images/panel-edge.png)

The panel's **Edge firewalls** page (`edge:view` to see it,
`settings:update` to save it) sets up the same keys
without a deploy: the switch of each provider (`edge.drivers`),
`dry_run`, `sync_on_change`, `skip_trusted_bots`, `max_entries`,
`never_block`, and every field of every provider
(`edge.providers.<provider>.<field>`). `delay`, `timeout`, `lock_store`
and `queue` are read from the configuration only. The same rules hold as
on the Settings page:

- A value saved there replaces the one in `config/shieldon.php` and
  `.env` from the next sync, without a deploy; "Use config value"
  forgets it and brings that one back. Each field says where its value
  comes from. With `sync_on_change`, the change itself queues a sync.
- Switching a provider on is refused when it cannot be built (a missing
  or malformed field), with the message next to the field.
- Credentials (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) are
  write-only: stored only encrypted with `APP_KEY`, never sent back to
  the browser, never logged, and never in a message. Seeing whether one
  is set and where it comes from needs `edge_credentials:view`; changing
  one needs `edge_credentials:update` and a recent
  [password confirmation](panel-accounts.md#confirming-sensitive-changes).
  The page offers Enter or Replace, Clear (no credential, even if `.env`
  has one) and Use config value. The Google key must be the JSON itself
  (pasted or loaded from its file); a path to the key file is read only
  from `config/shieldon.php`, so the panel cannot make the server read
  files.
- After rotating `APP_KEY`, the stored credentials cannot be decrypted
  unless the old key is listed in `APP_PREVIOUS_KEYS`: those providers
  report "stored encrypted with another key", and `shieldon:doctor`
  names the settings to enter again.
- **Test connection** (`edge:test`, 10 a minute) builds the provider
  from the saved settings, whether it is switched on or not, and reads
  its list: the number of entries held, or the provider's safe message.
  **Sync now** (`edge:sync`, 6 a minute) queues a sync at once, as a ban
  does, so `dry_run` and the lock apply; on the `sync` connection it runs
  before the page hears back.
- The trusted-proxy preset (`shieldon.trusted_proxies.preset`) is shown
  read-only: it is read once per process, and a wrong edge would give
  every visitor the edge's own address.

Every change made on the page is recorded in the
[audit log](admin-panel.md#audit-log).

### What each provider holds

![The addresses Cloudflare blocks: the time of the sync the list reflects, a form to ban an address, and the entries held, each with its ban and a link to it on the Rules page, two marked removed at next sync, with tabs for the bans waiting and those kept off.](../images/panel-edge-blocklist.png)

"View addresses" in the sync status lists, for each provider switched
on, what it held after its last sync. It is read from the recorded sync,
searched and paged on the server, never from the provider, so a provider
holding tens of thousands of entries is never sent at once. Entries are
listed in text order of their address (fixed, so pages are stable, but
IPv4 and IPv6 interleave); the search matches a part of an address, and a
whole address is first written the canonical way (`2001:0DB8::1` finds
`2001:db8::1/128`). Three tabs:

- **Held**: the entries the provider held after the sync whose time the
  page shows, each with the permanent ban it stands for (reason, since
  when, a link to it on the Rules page) and what the next sync does with
  it: kept, or "Removed at next sync" with why (no permanent ban any
  more, an exclusion such as `never_block`, or past the cap).
- **Waiting**: permanent bans the provider does not hold yet.
- **Kept off**: permanent bans the next sync leaves out, with the
  exclusion.

Your permanent bans stay the one source of what is pushed, so changes
made there are changes to them:

- **Add address** (`edge:create`) bans an address for good, as the Rules
  page does. Rules hold single addresses, so a range is refused (keep a
  range off the edge with `never_block`); an address that has a rule
  already answers 409, to be changed on the Rules page.
- **Remove** (`edge:delete`), for one entry or a selection of up to 100,
  asks first how: lift the ban (and the filters' counts start over, as on
  the Rules page), or keep the ban on the site and add the addresses to
  `never_block`. The run-time setting then holds the list in force, the
  configuration's included, so a later change to `never_block` in
  `config/shieldon.php` applies only after "Use config value"; the
  dialog says so.

Both are stored in the database, announced by the usual events
(`IpBanned`, `IpUnbanned`, `SettingsUpdated`), recorded in the audit log,
and queue a sync when `sync_on_change` is on; until it runs the entry
shows as waiting or "Removed at next sync". These changes are limited to
30 a minute.

### Edge network ranges

The **Edge network ranges** card shows the ranges each
[trusted-proxy preset](#the-real-client-ip-behind-an-edge) trusts, as
every server reads them (the copy in the database, or the ranges
Shieldon ships): whether it is the preset in use, where they come from
(shipped, refreshed on a date, or edited by an administrator on a date,
with the source URL), how many IPv4 and IPv6 ranges, and why a stored
copy cannot be used, if it cannot. Each edge's list can be searched and
paged, checks whether an address is inside, and edits that database copy:

- **Add ranges** (`edge:create`): besides the width a provider's list is
  held to (no `0.0.0.0/0`, nothing wider than the edge has), a private,
  loopback, documentation or other special-purpose range is refused,
  since no edge connects from one and trusting it would let anyone name
  their own client IP. A load balancer of your own belongs in
  `shieldon.trusted_proxies.proxies`.
- **Remove** (`edge:delete`) asks first, and at least one range must
  stay.
- **Refresh** (`edge:update`, 6 a minute) fetches Cloudflare's or AWS's
  published list (Azure's file moves every week: use
  `shieldon:edge-ranges azure --file`; Google publishes none).
- **Reset** (`edge:update`) deletes the copy, so the shipped ranges apply
  again; it is offered whenever a copy is stored, a copy that cannot be
  read included, so a broken copy can be cleared from the panel.

An edit is made to the ranges in force and stored whole, marked with its
date. A refresh replaces the list with the provider's, edits included,
and the page says so. Every change is written to the database and to the
settings cache store, so every server uses it within a minute, without a
deploy. Adding, removing and resetting are limited to 30 a minute.

## Providers

The provider names are `cloudflare`, `aws`, `google` (or `gcp`) and
`azure`. Each section gives the setup with the least permissions, the
fields, and the limits to keep `max_entries` within. How each driver
talks to its provider's API is in [EDGE.md](design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

One account-level **IP list**, used by one **WAF custom rule** on each
zone that should drop the clients.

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
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; 32 hexadecimal
   characters each for the ids; the list id is in the list's URL in the
   dashboard, or from `GET /accounts/{account_id}/rules/lists`).

Limits ([custom lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[availability](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- An IP list takes IPv4 addresses and ranges from /8 to /32 and IPv6
  addresses and ranges from /12 to /128; wider ones are refused.
- List items across all custom lists: 10,000 on Free, Pro and Business,
  500,000 on Enterprise; one custom list on Free. Set `max_entries` below
  your plan's limit minus what other lists hold.
- At most 1,000,000 item changes, and at most 30,000 API requests that
  change items, in 12 hours. Every batch is one request, so keep the
  batch size large: with the default of 1000 and a run every five
  minutes neither limit is near, but a batch size of 1 could reach the
  request limit.
- Cloudflare documents no maximum of items per request; the batch size
  (1000 by default, at most 10,000) is the driver's own choice.

### AWS WAF

Two **IP sets**, one `IPV4` and one `IPV6` (an IP set holds one address
version), each referenced by an IP set reference statement in a Block
rule of the web ACL. One driver keeps both, so no ban is reported as
unsupported; give it only one set and the other version's bans are left
out as `unsupported`.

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
   `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([actions, resources and condition keys for AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Configure `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` with `aws_ipv4_set_id`, `aws_ipv6_set_name` with
   `aws_ipv6_set_id`, and `aws_scope` (`REGIONAL`, the default, or
   `CLOUDFRONT`) (`SHIELDON_EDGE_AWS_*`). With temporary credentials,
   also `aws_session_token`; they expire, so whatever runs the sync must
   refresh them.

The commercial and GovCloud (`us-gov-*`) Regions are supported
([AWS WAF endpoints](https://docs.aws.amazon.com/general/latest/gr/waf.html));
China (`cn-*`) and isolated (`*-iso*-*`) Regions are refused as an
`aws_region` setting error. Addresses go out in CIDR notation
(`192.0.2.44/32`); every range but `/0` is accepted.

Limits ([AWS WAF quotas](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10,000 addresses in CIDR notation per IP set (fixed; the driver refuses
to write more, so keep `max_entries` within 10,000 per version); 100 IP
sets per account and Region by default; one call per second to an
Update action and five per second to a Get action, per account and
Region, which the batch size of 10,000 (the default and the maximum)
keeps a run well within.

### Google Cloud Armor

A Cloud Armor security policy rule holds only ten ranges
([quotas](https://docs.cloud.google.com/armor/quotas)), so bans go to
Network Security **address groups** referenced by one deny rule. A group
is IPv4 or IPv6, fixed at creation, as is its capacity
([overview](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
so the driver keeps two, one per version (either may be left out).
Address groups need **Cloud Armor Enterprise** and work with global
backend security policies only. The driver signs in with the service
account's key, which needs PHP's openssl extension.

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
   key's `project_id` by default) and `google_location` (`global`)
   (`SHIELDON_EDGE_GOOGLE_*`).

Limits ([quotas](https://docs.cloud.google.com/armor/quotas)): a group
holds up to the capacity set at its creation, at most 150,000 IPv4 or
50,000 IPv6 ranges; one call changes at most 50,000 IPv4 or 20,000 IPv6
ranges, so the batch size (1000 by default) is at most 20,000. The
capacity of all project-scoped groups also counts against a per-project
and per-organization quota, an IPv6 range three times. Keep
`max_entries` within the groups' capacity; past it Google refuses the
change and the result says so.

### Azure WAF

Custom rules with an `IPMatch` condition in a **Front Door** or an
**Application Gateway** WAF policy. The driver owns the rules named
`{prefix}1`, `{prefix}2`, ... (`ShieldonBans1`, ... by default) with the
priorities from `azure_first_priority` up (90 to 99 by default), and
leaves every other rule and setting of the policy as it reads it. One
rule holds at most 600 ranges, so the bans are split across as many rules
as they need, up to `azure_max_rules` (10 by default).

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
   `azure_match_variable` and `azure_ipv6` (below)
   (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php` lists those it reads
   from `.env`).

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
  else's address blocked). The `azure` trusted-proxy preset reads
  `X-Azure-SocketIP`. Set `RemoteAddr` only when a trusted proxy sits in
  front of Front Door and Shieldon reads the address it forwards.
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
entries (6,000 or 5,400 by default); keep `max_entries` within it.

## The real client IP behind an edge

Behind an edge, the connection comes from the edge: every ban would fall
on the edge's address. Set `SHIELDON_TRUSTED_PROXY_PRESET`
(`shieldon.trusted_proxies.preset`) to the edge, and Shieldon reads the
client from the edge's header, only when the connection comes from the
edge's published ranges (or the proxies listed in
`shieldon.trusted_proxies.proxies`), walking `X-Forwarded-For` from the
right. One preset at a time: the edges send different headers.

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
- The ranges ship with Shieldon, with their publication date.
  `php artisan shieldon:edge-ranges [preset]` fetches Cloudflare's and
  AWS's lists (or reads Azure's service tags file with `--file`, since
  Microsoft publishes it behind a download page) and stores them in the
  database (a row of the `shieldon_files` table), which then wins over
  the shipped data. Every server reads that one copy, so run it on one
  server, weekly. A request reads the copy from the settings cache store
  (the table on a miss, then once per `cache_ttl`), and a refresh writes
  it into the cache at once; a long-running worker keeps it in memory for
  a minute. Nothing is fetched on a request. Google documents its ranges
  in prose only, so they change with a Shieldon release.
- `shieldon:doctor` warns when the ranges in use are more than 90 days
  old or the stored copy cannot be read or used. The panel shows the
  same copy and edits it ([Edge network ranges](#edge-network-ranges));
  a later refresh replaces those edits.

This covers Shieldon's own `Visitor` only. Laravel's `TrustProxies` and
`Request::ip()` are left alone, so configure them too for the rest of the
app (for Cloudflare, trust its ranges and read `CF-Connecting-IP`, or use
a package that does). With a load balancer between the edge and PHP, see
[Running on several servers](several-servers.md#trusted-proxies-behind-a-load-balancer-and-an-edge).

## See also

- [fail2ban](fail2ban.md): blocking on a single server reached directly,
  without an edge.
- [EDGE.md](design/EDGE.md): the design of the sync, for contributors.
- [Artisan commands](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
