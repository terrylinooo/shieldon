# How it works

[All documentation](README.md)

This page explains what Shieldon does with a request: the terms it
uses, the layers it defends in, the inspection pipeline that every request goes through, the
verdicts it can reach, the rules and filters that reach them, and the
bans that follow. The pages linked from here cover each piece in full.

## Terms

| Term | Meaning |
|---|---|
| Stage | One step of the inspection pipeline: a rule or a filter. |
| Rule | A stage that decides from what the request looks like (its address, user agent, headers, path). |
| Filter | A stage that decides from how the client behaves over time (its counts). |
| Component | A stage as the panel's [Rule components](rule-components.md) page shows it; also a stage built on that page without code. |
| Verdict | What a stage decides: allow, deny, challenge or queue. |
| Blocked | A request that got any verdict but allow. Blocked requests are logged. |
| Trusted crawler | A search engine crawler (Google, Bing and others) verified by DNS. |
| Temporary ban | A ban that starts when a stage (usually a filter) challenges a visitor; it ends after a while, or when the visitor solves the CAPTCHA. |
| Permanent ban | A ban that never ends on its own and that a CAPTCHA cannot lift: an escalated ban, a manual ban without an expiry, or a stage-requested ban without one. These, and manual bans with an expiry, are pushed to the [edge firewalls](edge-firewalls.md). |
| Manual ban | A ban made on the panel, with Artisan, the facade, the API or an AI agent, with or without an expiry. A CAPTCHA cannot lift it. |
| Stage-requested ban | A ban a stage asks for when it denies, such as the honeypot's: for a day by default, or without an expiry. |

## Layers

![Shieldon's layers: requests pass the edge blocklist (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) which drops banned clients, then an optional server layer running fail2ban, then your PHP app's firewall middleware and inspection pipeline returning allow, deny 403, challenge CAPTCHA or queue 503; bans that expire stay in the app while permanent bans (by escalation, off by default) and manual bans are pushed to the edge and written to a log for fail2ban.](../images/layers.svg)

Shieldon defends in layers. From the outside in, a request meets:

- **Edge.** Cloudflare, AWS WAF, Google Cloud Armor or Azure WAF, in front
  of the server. Permanent bans are pushed there, so a banned client is
  dropped before it costs the server anything. Behind an edge, Shieldon
  reads the client's real address from the edge's header. See
  [Edge firewalls](edge-firewalls.md).
- **Server** (optional). fail2ban, between the edge and the app.
  Shieldon never changes the server's own firewall, but a few lines of
  your own can write each permanent ban to a log that fail2ban reads, so
  the server's firewall drops the client before PHP runs. This suits a
  single server that visitors reach directly; behind an edge, the server
  only sees the edge's address. See [fail2ban](fail2ban.md).
- **Application.** Shieldon runs in front of your code. Its rules decide
  from what a request looks like, its filters from how the client
  behaves; a suspicious client gets a CAPTCHA and a temporary ban, and
  one that keeps going can be banned for good.

## The inspection pipeline

![How a request moves through the inspection pipeline: the stages run in order, the IP rule and the stored rules first, then the trusted crawlers, the honeypot, the scanner probes and the other rules, then the filters; the first stage that returns a verdict decides; allow lets the request through to the app, deny answers 403, challenge shows a CAPTCHA and starts a temporary ban, queue answers 503; a request no stage decides is allowed.](../images/pipeline.svg)

Each request becomes a `Visitor` (IP, user agent, headers, session, method,
path). The `Firewall` runs it through the inspection pipeline: the stages
switched on, in order (`shieldon.stages`, or the order saved on the panel's
[Rule components](rule-components.md) page). The first stage that returns a
verdict decides; a visitor that passes every stage is allowed.

The default order, in `config/shieldon.php`:

| Stage | On by default | What it decides from |
|---|---|---|
| `IpRule` | Yes | The IP allow and deny lists in the configuration and settings. |
| `RuleListRule` | Yes | The allows and bans stored in the database. |
| `TrustedBotRule` | Yes | Trusted crawlers: search engines, verified by DNS. |
| `HoneypotRule` | Yes (does nothing until the trap file exists) | A request for a [decoy URL](honeypot.md). |
| `ProbeRule` | Yes | A path [vulnerability scanners](scanner-probes.md) try. |
| `UserAgentRule` | Yes | The user agent. |
| `HeaderRule` | Yes (its lists start empty) | The request's headers. |
| `RdnsRule` | No | The client's reverse DNS name. |
| `FrequencyFilter` | Yes | How many requests the client sent. |
| `CookieFilter` | No | Whether the client ran the [JavaScript cookie](javascript-cookie.md) script. |
| `RefererFilter` | No | Requests without a `Referer`. |
| `MultiSessionFilter` | No | Sessions per client. |
| `SessionLimitFilter` | No | Visitors online at once. |

Keep the rules before the filters: an allowed IP or a trusted crawler
skips every stage after its rule. A stage that is off is never built, so
it costs nothing. A request no stage decides gets `Verdict::undecided()`,
an allow; see [Extending](extending.md#your-own-stage) before comparing
verdicts in code of your own.

## Verdicts

| Verdict | What the visitor gets |
|---|---|
| allow | Your application. |
| deny | A 403 rejection page. |
| challenge | A 403 page with a [CAPTCHA](captcha.md). Solving it lifts the visitor's temporary ban, starts their counts over and sends them back to the page they asked for. |
| queue | A 503 page saying the site is busy (the online limit). |

Clients that expect JSON get `{"message", "action"}` instead, with
`retry_after` and a `Retry-After` header when the block ends, or a queue
`position`. `Retry-After` is sent with the 403 pages too, on purpose: a
temporary ban ends, and it is the header clients already read for "come
back later". For a visitor who just tripped a filter it is the length of
the temporary ban, not the filter window.

Internal reason codes (such as `minutely_limit`) are never shown unless you
turn `pages.show_reason` on: useful for support, but it tells a scraper
which limit it hit. The pages themselves are Blade views you can publish;
see [Configuration](configuration.md#pages-and-translations).

## Rules

**Rules** decide from what the request looks like:

- `IpRule`: IPv4 and IPv6 addresses and CIDR ranges. The allow list
  wins; `deny_all` denies everyone not allowed.
- `RuleListRule`: the allows and bans stored in the database (manual
  allows and bans, temporary bans, the bans stages asked for).
- `TrustedBotRule`: Google, Bing, Yahoo, Yandex, Facebook and Twitter, and
  any crawler you add, verified by reverse and forward DNS. A trusted
  crawler is allowed; impostors using their user agent are denied. Each outcome is remembered per address, and new
  addresses are verified within a lookup budget per client and in all
  (`rules.trusted_bots`), so a flood of fake crawlers cannot hold every
  worker in DNS lookups.
- `HoneypotRule`: bans a client that requests a decoy URL; see
  [Honeypot](honeypot.md).
- `ProbeRule`: denies the paths vulnerability scanners try, such as
  `/.env` or `/wp-login.php`, and bans a client that keeps trying; see
  [Scanner probes](scanner-probes.md).
- `UserAgentRule`: fragments of user agents to deny (SEO crawlers and
  archivers by default), and optionally an empty user agent.
- `HeaderRule`: header values to deny, and headers every browser sends
  that a request must have.
- `RdnsRule`: denies hostnames under the domains you list, and optionally
  clients without a hostname or whose hostname does not resolve back.
  It looks up DNS on every request (cached per address) with no lookup
  budget, so turn it on only behind something that bounds that, such as
  a CDN or a proxy rate limit.

`config/shieldon.php` documents each rule's options under `rules`.

## Filters

**Filters** count what each client does, and challenge a client over a
limit:

- `FrequencyFilter`: requests per second, minute, hour and day (5, 60,
  1,000 and 5,000 by default; `null` turns one limit off).
- `CookieFilter`: a cookie set by JavaScript; see
  [The JavaScript cookie](javascript-cookie.md).
- `RefererFilter`: requests without a `Referer`.
- `MultiSessionFilter`: distinct sessions per client. It needs the session
  middleware to run before Shieldon's.
- `SessionLimitFilter`: visitors online at once. Instead of a challenge,
  a visitor over the limit is queued (a 503). Visitors are counted by
  session, so a bot that drops its session cookie takes a new seat per
  request: keep the frequency filter in front.

A client is an IPv4 address or an IPv6 `/64` (`shieldon.ipv6_prefix`).
The counts are kept in the counters' cache store
(`shieldon.counters.cache_store`), which every worker must share.

## Bans

- **Temporary bans.** A visitor a stage (usually a filter) challenges is
  banned for `bans.temporary_seconds` (an hour) and sees the CAPTCHA on every request
  until they solve it or the ban ends. `null` turns this off: the
  challenge then lasts only as long as the window that tripped.
- **Escalation** (off by default, as in 2.x). A banned visitor that keeps
  sending requests in quick succession is banned for good:
  `bans.escalation.attempts` (10) requests, each at most `within` (5)
  seconds after the last; a pause longer than `reset_after` (1,800)
  seconds starts the count over. It costs one database write per request
  from a banned visitor. Turn it on with care: a permanent ban never
  expires, and people trip it too (someone reloading the challenge page,
  a single-page app that fires several requests per view, many users
  behind one shared IP, social media crawlers that fetch a link several
  times).
- **Manual bans** are made on the panel's Rules page, with
  [`shieldon:ban`](artisan.md), the [facade](artisan.md#the-facade), the
  [REST API](api.md) or an [AI agent](mcp.md). A CAPTCHA cannot lift them.
- **Bans a stage asks for.** The [honeypot](honeypot.md) and the
  [scanner probes](scanner-probes.md) ban the client themselves, for a
  day by default; a [stage of your own](extending.md#asking-for-a-ban)
  can too.

Bans are read by the `RuleListRule` stage. Without it, temporary bans are
still stored but nothing acts on them, so set `bans.temporary_seconds` to
`null` as well. Permanent bans can be pushed to the
[edge firewalls](edge-firewalls.md) and to [fail2ban](fail2ban.md).

## See also

- [Rule components](rule-components.md): reorder the stages, switch them,
  and build your own in the panel.
- [Configuration](configuration.md): every option of the rules, filters
  and bans.
- [Known limitations](known-limitations.md).
