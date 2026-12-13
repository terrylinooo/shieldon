# REST API

[All documentation](README.md)

A REST API under `{panel.path}/api/v1` (`/shieldon/api/v1`) lets scripts
and agents read and change what the panel does. This page covers making
keys, calling the API, its pages and errors, its limits, the OpenAPI
document, and the API docs in the panel. AI agents can also use the same
keys through the [MCP server](mcp.md).

## What it covers

The API reads and changes the dashboard, the rules, the logs, the edge
firewalls (status, a sync, a connection test, the blocklists), the
settings in force (read only), the audit log and the
[System page](admin-panel.md#system-page)'s report (`GET /system`, read
only, without the network checks). It takes an API key, never a session:
no cookie, no CSRF token.

Accounts, API keys, settings and edge credentials are changed in the
panel only. There, changing a setting needs `settings:update`; managing
accounts, creating a key, changing an edge credential and a pipeline
change that loosens protection also ask for the password (or a code)
again ([sudo mode](panel-accounts.md#confirming-sensitive-changes)). The
pipeline and the rule components are not in the API yet.

Set `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) to turn the API
off; with cached routes, run `php artisan route:cache` again.
`shieldon.api.middleware` runs before the key is checked. Keys belong to
the panel's own accounts, so in gate mode the API and the API keys page
are not there.

## Keys

![The API keys page: the form to make a key with its name, expiry, allowed addresses, rate limit and scopes, and the keys with their account, scopes, expiry and last use.](../images/panel-api-keys.png)

Make one on the panel's API keys page (`api_keys:create`; it asks for
your password again after 15 minutes). Give it a name, an expiry (90 days
unless you pick another, `shieldon.api.key_days`, at most
`shieldon.api.max_key_days`, 365; only Owners may make one that never
expires), optionally the addresses or CIDR ranges it may be used from and
its own rate limit a minute (at most `shieldon.api.max_rate_limit`,
1,000), and tick its scopes. Only permissions you hold yourself can be
ticked, and only view is ticked to start, so a key reads unless you give
it more. A key made for an agent can also need a person's approval for
its writes; see [AI agents and MCP](mcp.md#making-a-key-for-an-agent).

The key is shown once, with a copy button: `shd_` and the key's id,
then its secret. Shieldon keeps only a SHA-256 hash of the secret, so a
lost key cannot be read back; make another and revoke the old one. The
`shd_` prefix lets secret scanners spot one that leaked
(`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

A key never does more than its account: the account's permissions are
read on every request, so a key loses a scope the moment its account
does. A key that never expires stops working once its account is no
longer an Owner. Deleting an account revokes its keys with it. The page
lists every key with its account, scopes (and what is left of them when
the account has lost some), expiry and last use (time and address);
revoking one (`api_keys:delete`) stops it at once.

Making, revoking and every change made with a key go into the
[audit log](admin-panel.md#audit-log), under the key's name and its
account's; so does a key refused (wrong secret, expired, from an address
it does not allow, or never expiring with an account that is no longer an
Owner).

## Calling the API

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Pages and errors

Lists take `page` and `per_page` (at most 100) and answer
`{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`.
Every error has one shape, whatever its cause:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Status | When |
|---|---|---|
| `unauthenticated` | 401 | No key, or a key refused. |
| `forbidden` | 403 | The key lacks the `permission` the answer names. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | With an `Allow` header naming the methods the path takes. |
| `conflict` | 409 | The address has a rule already. |
| `invalid` | 422 | With `fields`. |
| `throttled` | 429 | With `retry_after`. |
| `server_error` | 500 | The exception is never shown. |

## Limits

- Each key may send `shieldon.api.rate_limit` (60) requests a minute
  unless it was given its own; the answers carry `X-RateLimit-Limit` and
  `X-RateLimit-Remaining`.
- An address that sends 20 refused keys in a minute is turned away for
  the rest of it.
- A ban made with a key is held to the
  [hard limits](mcp.md#hard-limits) of the MCP server: refused with
  `invalid` and a `refusal` saying why (`reserved`, `never_block`,
  `allowed`, `trusted_bot`, `unchecked`), or `throttled` with
  `refusal: "limit"` past the key's bans an hour
  (`shieldon.api.bans_per_hour`, 20, unless the key was given its own).
- A key whose writes need a person's approval only reads here: a write it
  holds is `forbidden` with `approval_required: true` (make it through
  the MCP server, or use a key without approval).

## The OpenAPI document

The OpenAPI 3.1 document is served at `/shieldon/api/v1/openapi.json`
(with a key) and kept in [openapi.json](openapi.json); each operation
names its permission in `x-shieldon-permission`.

## In the panel

![The API docs page: the REST API tab with this install's base URL, how to sign in, the error shape, and each endpoint with the scope it needs, its parameters and a curl example.](../images/panel-api-docs.png)

The **API docs** link at the top right of the panel (for accounts with
`api_keys:view`) opens the same document, read in the panel: its
**REST API** tab shows this install's base URL and whether the API is on,
how to sign in, the error shape and pages, then every endpoint by tag
with the scope it needs, its parameters, body and answers, and a curl
example with `shd_YOUR_KEY` in place of a key, plus a
**Download openapi.json** button. Nothing there sends a request. The
page reads in the panel's language; the downloaded document stays in
English. The panel reads it from `GET {panel.path}/api/docs/openapi.json`
with its session, built by the same `OpenApi::document()` as the API's
copy and the committed one, with this install's URL as the server. The
**MCP** tab is described in [AI agents and MCP](mcp.md#in-the-panel).

## See also

- [AI agents and MCP](mcp.md): the same keys, for AI agents.
- [Panel accounts](panel-accounts.md#roles-and-permissions): the
  permissions a key's scopes are taken from.
