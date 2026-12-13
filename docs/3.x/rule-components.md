# Rule components

[All documentation](README.md)

The panel's **Rule components** page orders the inspection stages,
switches them on and off, holds their options, and builds new components
without code. This page covers where the order comes from, the order check
that judges every change, how changes from several people are kept apart,
the components you build in the panel, and the dry run that tries a
request against the pipeline. For the stages themselves, see
[How it works](how-it-works.md).

## The page

![The Rule components page: each inspection stage as a card in the order it runs, with what it decides, what it costs on a request, its options, a switch, and up and down buttons.](../images/panel-components.png)

The page (`components:view`) lists every stage of the pipeline as a card,
in the order it runs: what it decides and what it costs on a request
(checked in memory, one database lookup, counter writes or DNS lookups),
its options (the settings that were on the Settings page, saved from the
card with `settings:update`), a switch and up and down buttons. A screen
reader hears each move ("Request frequency moved to position 3 of 12").
Every change applies from the next request and is recorded in the
[audit log](admin-panel.md#audit-log).

Four permissions cover the page:

| Permission | What it allows |
|---|---|
| `components:view` | See the page, check an order and try a request. |
| `components:create` | Build a component. |
| `components:update` | Change a component, save the order and the switches, and put the pipeline back to the configuration. |
| `components:delete` | Delete a component. |

![The About tab of the Rule components page: how the inspection pipeline works, and the server-side order check reporting nothing to fix.](../images/panel-components-about.png)

The page's **About** tab explains how the order works and lists what the
[order check](#the-order-check) finds in the order being edited; the tab
shows a dot when it has errors or warnings.

## Where the order comes from

`shieldon.stages` stays the default, and the page stores only what you
change over it, in three settings that only this page changes (the
Settings endpoint refuses them):

- `pipeline.order`: the order, stored only once it differs from the
  default.
- `pipeline.enabled` and `pipeline.disabled`: the stages switched on, or
  off, against their default. A stage you never switched keeps following
  the configuration.

They are merged with the configuration on every request:

- With nothing saved, the configured stages run in their order. Shieldon's
  own stages that `shieldon.stages` leaves out are listed too, switched
  off, after the built-in stage before them in the default order; the
  components built in the panel come before the first filter, switched
  off.
- A saved order is kept. A stage added since (a class added to
  `shieldon.stages`, a new component) is placed after the stage before it
  in the default order; a stage that is gone is left out and named by
  `shieldon:doctor` and the page until the order is saved again.
- A stage in `pipeline.disabled` is off, one in `pipeline.enabled` is on,
  and any other is on when `shieldon.stages` lists it. So adding a class
  to `shieldon.stages`, or taking one out, still works after the page
  has saved an order, unless that stage was switched there.

A stage that is off is never built, so its constructor costs nothing and
its broken options cannot break a request.

### Back to the configuration

The page marks each switch set there ("Set here"). **Back to the
configuration** (`components:update`, audited; the API is
`DELETE /shieldon/api/components/pipeline`) forgets all three settings.
Its confirmation says how many components built there it switches off
(a component is off unless switched on there), and it is judged like an
order: a reset that leaves the stored rules off while bans are on asks
for the password again.

`php artisan shieldon:pipeline --reset` does the same from the server: it
lists the stages it switches off and what the order check then finds,
and asks; without a terminal (a deploy script) it needs `--force`. It is
recorded in the audit log too. `shieldon:pipeline` alone prints the order
in force and which stages the page switched; so do `shieldon:doctor` and
the [System page](admin-panel.md#system-page).

## The order check

Every order is judged on the server before it is saved (and every change
to a component that is switched on), and the page shows what it finds
while you edit. An order with an error is refused (422, with the
findings). Only stages that say what they are
([`DescribedStage`](extending.md#describing-your-stage)) are judged.

Some rules apply to any stage, from what it says it does:

| Finding | Kind | Why |
|---|---|---|
| A stage that can allow runs below a filter | error for Shieldon's own stages, warning for a component or an app stage | The visitor it lets through is counted, and may be challenged, first. A component may mean it (count everyone, then let an API past the cookie check). |
| A stage that denies or challenges (not a filter, and that cannot allow) runs below a filter | warning | The request is counted first, and the filter may challenge or ban it instead. |
| A DNS lookup that cannot allow runs before a cheaper stage that denies | warning | The request the cheap stage would deny costs a lookup. |
| Every stage is off | warning | Every request is let through. |

Others guard what an administrator expects of Shieldon's own stages, by
their id:

| Finding | Kind | Why |
|---|---|---|
| The stored rules (`rule_list`) run below a stage that blocks (not a filter), other than the IP rule and a stage that can allow (the next row) | error | An address allowed on the Rules page can still be blocked. |
| A stage that can allow, other than the IP rule, runs above the stored rules | error for the trusted crawlers, warning for a component or an app stage | Who it lets in skips the manual and temporary bans. |
| The IP rule (`ip`) runs below a stage that blocks, other than the stored rules | error | Its allow list no longer wins. |
| The stored rules run above the IP rule | warning | A ban wins over the IP allow list. |
| A component or an app stage that can allow runs above the IP rule | warning | Who it lets in skips the IP deny list. |
| A stage that blocks (not a filter) and cannot allow, other than the IP rule, the stored rules and a stage that asks for bans, runs above the trusted crawlers | warning | A real search engine it matches is blocked before it is verified. |
| A stage that asks for bans (the honeypot, the scanner probes) runs above a stage that can allow, other than the IP rule and the stored rules | warning | Whoever that stage would let in, such as a trusted crawler, is banned instead. |
| The online limit runs without the frequency filter above it | warning | A bot dropping its cookie takes a seat on every request. |
| The stored rules are off while temporary bans are on | warning | Bans are stored and nothing acts on them. |

So keep the [honeypot](honeypot.md#where-it-sits-in-the-order) and the
[scanner probes](scanner-probes.md#hits-that-do-not-ban) below the IP
rule, the stored rules and the trusted crawlers, as they are by default.

### Changes that loosen the firewall

A change that brings in a finding that loosens the firewall asks for
the password again like the other sensitive changes (423 until it is
given): every stage off, the stored rules off while temporary bans are
on, or a component or an app stage that can allow placed above the
stored rules or the IP rule (whoever it lets in, by a header or a user
agent anyone can send, skips the bans or the IP deny list). That holds
for saving an order, for changing a component that is switched on (a
deny turned into an allow) and for the reset. It is the usual
[confirmation window](panel-accounts.md#confirming-sensitive-changes):
within 15 minutes of giving the password there is no prompt, and the
findings card still names what the change loosens.

## Saving at the same time

Changes to the order and to the components are made one at a time
under a cache lock (`settings.cache_store`), and each is judged against
the state inside the lock, so two people saving at once cannot together
store what neither check would allow; one that waits too long gets a
409 and tries again. The lock is only as good as the store: one without
locks, or the `null` or `array` driver, locks nothing between two
requests, and `file` or `apc` lock on one server only
(`shieldon:doctor` says so once components are in use).

The page also sends back the version of the pipeline it loaded (`version`
in `GET /shieldon/api/components`, a hash of the three settings and the
stored components) with a save, a reset or a change to a component: when
someone else changed the pipeline since, the server answers 409, the
page loads it again, keeps your edit fitted to it, and you save again. A
script calling the panel API may leave `version` out and take the last
word.

`Shieldon::updateSettings()` and `shieldon:migrate-config` write settings
directly, with no order check and no lock. `updateSettings()` takes the
`pipeline.*` keys too, so an order written that way is not judged;
`migrate-config` never writes them (it says which classes to add to
`shieldon.stages`). Keep the order to the page and `shieldon:pipeline`.

## Components built in the panel

With `components:create`, build a component without code: a name, what it
is for, one to 20 conditions, and whether a request must meet all of them
or any, then allow, deny or challenge it. A condition reads the path, the
method, a header (is sent, is, contains), the user agent (contains, is) or
the address (in an IPv4 or IPv6 range), and can be negated.

### How a path is matched

- A request's path is read two ways, both decoded once: as Laravel's
  router matches it (the trailing `/` trimmed, then decoded, so a
  leading `//`, `.`, `..` and an encoded `/` stay), and resolved, with
  them collapsed. So `/%61dmin` and `/admin/` are `/admin` either way,
  while `/x/../admin`, `//admin` and `/admin%2F` are other routes to the
  router (a catch-all route answers them) and `/admin` resolved. Other
  routers may read a path differently; since an allow needs both
  readings, that errs on the safe side. "Starts with" never counts an
  empty segment as below the path, so `/webhooks//x` is not under
  `/webhooks`.
- A component that denies or challenges matches when its conditions hold
  on either reading, so `/x/../admin` is still blocked by a deny on
  `/admin`; one that allows matches only when they hold on both, so
  `/x/../webhooks` or `/webhooks/../admin` cannot borrow an allow written
  for `/webhooks`. A negated path condition follows the same rule: a deny
  on "POST and not `/api`" blocks `POST /login/../api`.
- A condition's path is written resolved (the form refuses `%`-escapes,
  `//`, `.`, `..` and a trailing `/`).
- "Is" compares the whole path; "starts with" stops at a segment, so
  `/webhooks` matches `/webhooks` and `/webhooks/github` but not
  `/webhooksevil`; a pattern's `*` stands for any run of characters,
  `/` included.
- A method of `GET` also matches `HEAD`, which Laravel routes the same.

There are no regular expressions, so a condition cannot be made slow; a
pattern holds at most 8 `*` and is matched in O(n·m) time at worst (path
times pattern length, both capped).

### Using a component

A request a component blocks is logged with the reason `custom_rule` and
the component's name. A new component starts switched off: try a request
first, then switch it on and save the order.

Components are kept in the `shieldon_components` table (at most 100) and
cached with the settings (`settings.cache_store`, `settings.cache_ttl`);
each server builds a component once per version of the table, and only
the components switched on are read, so a site that runs none pays
nothing for them.

A row that no longer fits (edited by hand in the database) is listed on
the page with what is wrong and can be deleted there. While it is
switched off nothing reads it; while it is switched on every request
through the middleware fails with a 500, since the firewall fails closed
rather than skip a rule, until it is deleted on the page;
`shieldon:doctor` fails on it until then.

Components cannot read the query string or the body (a `Visitor` holds
neither). For anything a condition cannot express, write a
[stage of your own](extending.md#your-own-stage).

## Try a request

The page runs a sample request (address, method, path, user agent,
headers) through the saved order or the one being edited, and says which
stage would decide it and why. Only the stages checked in memory run: the
stored rules, the trusted crawlers, the reverse DNS rule and the filters
are skipped, so a try counts, stores and looks up nothing.

## See also

- [How it works](how-it-works.md): the stages and their verdicts.
- [Extending](extending.md): stages of your own, which show on this page.
- [Known limitations](known-limitations.md): the REST API and the MCP
  server do not read or change the pipeline yet.
