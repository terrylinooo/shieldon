# AI agents and MCP

Shieldon serves an [MCP](https://modelcontextprotocol.io) (Model Context
Protocol) server at `{panel.path}/mcp` (`/shieldon/mcp`), so an AI agent
such as Claude Code, or any other MCP client, can see what the firewall
blocks and why, and, when you allow it, ban or unban an address or push
the bans to the edge firewalls. It signs in with an API key, the same
keys as the [REST API](../../README.md#api), and it can do no more than
the key's scopes.

## In the panel

The panel's **API keys** page has a **Connect an AI agent (MCP)** card
(the button at the top of the page jumps to it). It shows:

- this install's endpoint URL, built from the address the panel is
  reached at and `shieldon.panel.path` (and `shieldon.panel.domain`);
- whether the server is ready, turned off with
  `SHIELDON_MCP_ENABLED=false`, or waiting for `laravel/mcp`, with the
  `composer require` line to run;
- the recommended key (below), the tools with the scopes each needs, and
  the Claude Code command and an `mcpServers` block to copy, with
  `shd_YOUR_KEY` in place of the key.

Right after a key is made, the same command and block are shown with the
new key filled in. That is the only time: Shieldon keeps only the key's
hash, so once the card is closed the key cannot be shown again.

The panel's **API docs** (the link at the top right, `api_keys:view`)
has an **MCP** tab with the full reference: the endpoint and its state,
the transport and the key header, the client setups, the guardrails and
hard limits, the instructions the server gives agents, and every tool
with its title, description, input parameters, scopes, whether it
writes, `dry_run` and approval. It reads `GET {panel.path}/api/docs`,
built by `Shieldon\Laravel\Agents\McpCatalog` from `McpTool`, which
holds each tool's title, description and input schema: the server's
tools take theirs from it, so what the tab shows is what `tools/list`
answers. It needs nothing from `laravel/mcp`, so the tools are listed
before the package is installed; their input schemas are built with
Illuminate's JSON Schema builder (Laravel 12.41 and later), and the tab
says so on an older Laravel.

Both tabs read in the panel's language: the panel asks with
`?locale=`, and `Shieldon\Laravel\Http\Panel\DocsTranslator` puts each
title, summary, description and the instructions into it from
`resources/lang/{locale}/api_docs.php`, which maps each English text to
its translation (override one in `lang/vendor/shieldon/{locale}/`). What
an agent and a key read, and the downloaded `openapi.json`, stay
English. A test fails when an English text has no translation, so
changing a description means updating the three language files too.

The card reads `GET {panel.path}/api/api-keys` (`api_keys:view`), whose
`mcp` field holds `status` (`available`, `disabled` or `not_installed`),
`url` and `tools` (each with its `name`, `scopes` and whether it
`writes`). The tool list comes from `Shieldon\Laravel\Enums\McpTool`,
the same list the server registers its tools from.

## Turning it on

The server is built on the official [laravel/mcp](https://github.com/laravel/mcp)
package, which Shieldon suggests but does not require:

```bash
composer require laravel/mcp
```

With the package installed the endpoint is there; without it, or with
`SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), there is no
`/mcp` route at all. Run `php artisan migrate` after upgrading Shieldon:
the requests waiting for approval live in `shieldon_approvals`, and keys
gain two columns.

The route is decided when the routes are registered. If the app caches
them (`php artisan route:cache` or `optimize`, as most deployments do),
run that again after installing `laravel/mcp` or changing
`SHIELDON_MCP_ENABLED`; with a cached configuration, run
`php artisan config:clear` (or `config:cache`) after changing `.env`
first. The API keys page and the panel's System page report the
endpoint from the cached routes then, so they never call it ready
without a route ("not in the cached routes").

Like the REST API, the endpoint is stateless: no session, cookie or CSRF
token, a key on every request (`Authorization: Bearer shd_...`), the
key's rate limit a minute, and nothing in gate mode, where keys do not
exist. `shieldon.mcp.middleware` runs before the key is checked.

## Making a key for an agent

Make the key on the panel's API keys page, as for a script:

1. Name it after the agent and where it runs ("Claude Code on Ada's
   laptop"), so the audit log and the Approvals page say who asked.
2. Tick only the scopes the tools you want need (below). View is ticked
   to start, so a new key reads unless you give it more.
3. Leave **Writes need a person's approval** ticked (the default). The
   agent's bans, unbans and syncs then wait on the Approvals page until
   someone approves them.
4. Keep the expiry short, add the addresses it is used from if they are
   fixed, and set **Bans an hour** lower than the default if you like.

The recommended setup is a key that reads, plus `rules:create` (and
`rules:delete` or `edge:sync` if wanted) with approval on: the agent
investigates on its own and proposes changes, and a person decides.
Untick approval only for an agent you trust to act alone, and even then
the hard limits below still hold.

A key whose writes need approval only reads on the REST API: the
approval queue belongs to the MCP server, so the same key cannot write
around it with `curl`. A write it tries there is refused with 403,
`error.approval_required: true` and a message saying so.

## Tools

| Tool | What it does | Scopes |
|---|---|---|
| `get_dashboard` | What the firewall blocked in the last day and days, the rules it holds, how it is set up | `dashboard:view` |
| `search_logs` | The firewall log, newest first, filtered by address, action, reason and time, in pages | `logs:view` |
| `list_rules` | The stored allows and bans, with expiry and their state at the edge | `rules:view` |
| `check_ip` | Where an address stands, and whether a key may ban it at all | `rules:view` |
| `explain_ip` | Why an address was blocked: its rule (who or which filter, since when, until when) and its latest log entries, summed up in a sentence | `rules:view`, `logs:view` |
| `get_edge_status` | The edge firewalls, their setup problems and their last syncs (never a credential) | `edge:view` |
| `ban_ip` | Ban an address that has no rule yet, for `seconds` or for good | `rules:create` |
| `unban_ip` | Lift a ban, and start the filters' counts over unless `reset_counters` is false | `rules:delete` |
| `sync_edge` | Queue a sync of the permanent bans to the edge firewalls now | `edge:sync` |

The server lists only the tools the key may use, and checks the scopes
again on every call, as the account's own permissions shrink. The tools
call the panel's own controllers and Core Actions, so an agent reads what
the panel shows and a change runs the same checks.

### Write tools

Every write tool takes:

- `dry_run`: `true` answers what the call would do (`would`), whether it
  would wait for approval and, for a ban, how many bans the key has left
  this hour, and changes nothing. Nothing is recorded for a dry run.
- `note`: why, in the agent's words (500 characters at most), shown to
  the person who approves it.

The answer is `status: "done"` with what was done, or, for a key whose
writes need approval, `status: "pending"` with the request's id and its
expiry: nothing has happened yet, and the agent should not ask again. A
key may have 50 requests waiting at once.

A refusal (a hard limit, an address that already has a rule, no ban to
lift, no edge firewall on) is a tool error with a message the agent can
act on.

## Approvals

The panel's Approvals page (`approvals:view`) lists what agents asked
for: the change in words, the agent's note, the key, when and from where
it asked, and when the request expires. Approving one (`approvals:update`
and the change's own permission, so no one approves what they could not
do themselves) makes the change at once, recorded under the person who
approved it; rejecting one does nothing. Each request is decided once.

Nobody has to watch the page: each request is sent to the alert routes
of `shieldon.notifications` (mail, Slack, Discord, Telegram) as it comes
in, naming the key, the change, the address and the agent's note, with a
link to the page. It is the `approval_requested` event, on by default;
take it out of `notifications.events` (config or the Settings page) to
stop it. These alerts are not throttled, since each one waits for a
decision; a key may have 50 requests waiting at once (one decided or
expired frees its place), counted under a lock so requests sent together
cannot pass it. The lock is in the settings cache store, which must be
one every server shares: redis or database (file only on a single host;
never array). The link is under `app.url`, so include in it any
subdirectory the app is served from. Each request also dispatches
`Shieldon\Laravel\Events\ApprovalRequested`, for a listener of your
own. Without a route set up, nothing is sent and the requests expire
unseen, so set one up before handing out keys with approval on.

Before an approved request runs it is checked again: the key must still
exist, not have expired and hold the scope, and the change must still be possible, hard
limits included. If not, it is marked failed, nothing is done, and the
page says why. A request not decided within `shieldon.mcp.approval_minutes`
(1440, a day) expires. `shieldon:prune` deletes requests decided or
expired more than `shieldon.mcp.approval_retention_days` (30) ago; the
audit log keeps the decisions.

The Operator and Admin presets can approve; Viewers can see the list.

## Hard limits

No key, scope or approval gets past these, on the MCP server and the
REST API alike. A key may never ban:

- a private or reserved range (RFC 1918, loopback, link-local,
  documentation and other special-purpose ranges, IPv4 and IPv6);
- an address in `shieldon.edge.never_block`: the server's own addresses,
  its load balancers, the office;
- an allowed address, on the allow list in the settings or as an allow
  rule;
- a search engine or social network crawler verified by DNS
  (`TrustedBotRule`), whatever `edge.skip_trusted_bots` says.

If those lists cannot be read, every ban made with a key is refused until
they can. And each key makes at most `shieldon.api.bans_per_hour` (20)
bans an hour, or the number it was given (0 to 1000; 0 for none); past
it, a ban is refused until the hour is up (429 with `Retry-After` on the
REST API). A dry run does not count. With approval on, each ban counts
when it is asked for, whether it is later approved, rejected or left to
expire: the limit holds how many bans an agent may propose, too. People banning in the panel are not held to these: they see
what they ban.

`check_ip` tells an agent in advance whether an address is protected
(`never_banned_by_keys`), so it need not try.

## Audit log

Every change made through the MCP server is recorded as one made with
the key (its public id, its name and its account): the ban, unban or
sync itself, each request for approval (`approvals.request`), and each
ban a hard limit refused (`rules.ban_refused`). Decisions are recorded
under the person who made them (`approvals.approve`, `approvals.reject`,
`approvals.approve_failed`), and the change an approval makes names the
request it came from.

## Connecting a client

The endpoint speaks MCP's Streamable HTTP transport. Use HTTPS outside
your own machine: the key travels in a header.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Or in the project's `.mcp.json`, reading the key from the environment so
it stays out of the repository:

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Other clients.** Any MCP client that speaks Streamable HTTP and can
send a header works the same way: the URL above and
`Authorization: Bearer shd_...`. A client that only speaks stdio can
reach it through a bridge such as `mcp-remote` (the header is passed
through an environment variable, without a space after the colon, since
some clients split arguments on spaces):

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Then ask, for example: "Why was 203.0.113.7 blocked yesterday?" or
"Look at what was blocked in the last hour and propose bans for the
worst offenders." With approval on, the bans appear on the
Approvals page for you to approve.

## Keeping a key safe

- Treat the key as a password: keep it in an environment variable or a
  secret store, never in a committed file. The `shd_` prefix lets secret
  scanners spot one that leaked; revoke it on the API keys page and it
  stops at once.
- One key per agent and machine, so revoking one stops only that one and
  the audit log tells them apart.
- An agent reads untrusted text (log paths, user agents); with approval
  on, a prompt injected into a log can at worst propose a change that a
  person then reads.
