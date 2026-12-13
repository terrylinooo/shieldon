# Artisan commands and the facade

[All documentation](README.md)

Everything the panel does can also be done from the server. This page
lists Shieldon's Artisan commands, the `Shieldon` facade for your own
code, and the events Shieldon dispatches.

## Commands

| Command | |
|---|---|
| `shieldon:install [--force]` | Publish the config and panel files; offers to migrate and create the first Owner. `--force` overwrites a config published before. |
| `shieldon:admin {task} [username]` | Manage the panel's accounts: `create`, `password`, `delete`, `list`, `reset-2fa`. See [Panel accounts](panel-accounts.md#creating-accounts). |
| `shieldon:doctor [--edge]` | Check the setup; `--edge` also asks each edge provider for its list. The panel's System page runs the same checks. |
| `shieldon:ban {ip} [--seconds=]` | Ban an address, for good or for a while. A CAPTCHA cannot lift it. |
| `shieldon:unban {ip} [--keep-counters]` | Lift a ban and start the address's counts over (`--keep-counters` keeps them, so a client still over a limit stays challenged). |
| `shieldon:list [--type=] [--limit=] [--page=]` | List the stored allows and bans, newest first (`--type`: `allow`, `deny` or `temporary_deny`; 50 a page). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Delete expired rules, old logs, old audit log entries and old requests for approval; schedule it daily. |
| `shieldon:migrate-config {path} [--dry-run]` | Convert a 2.x `config.json` into settings. See [UPGRADE.md](../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Make the honeypot's trap file, list its traps (`--json`: the paths, for a build without Vite), or check that no route answers one. See [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Print the inspection order in force and the stages the Rule components page switched; `--reset` puts them back to `shieldon.stages`, after asking (`--force` without a terminal). See [Rule components](rule-components.md#back-to-the-configuration). |
| `shieldon:alert-test` | Send a test alert to every route and report each one. See [Alerts](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Push the permanent bans to the edge firewalls; schedule it. See [Edge firewalls](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Refresh the edge's published ranges for the trusted-proxy preset, in the database every server reads; schedule it weekly. `--file` reads a file downloaded from the provider (Azure's service tags); `--path` writes a file into a directory instead, for plain PHP. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` and
`shieldon:pipeline --reset` are recorded in the
[audit log](admin-panel.md#audit-log).

## The facade

The same actions from code:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

The facade also has `unban($ip, resetCounters: false)`, `allow($ip,
seconds: ...)` for an allow that expires, `revokeAllow($ip)`,
`resetCounters($ip)`, `settings()` (the settings in force),
`updateSettings($values, forget: [...])` to bring keys back to the
configuration's value, and `prune($logDays)`.

`updateSettings()` writes settings directly, with no
[order check](rule-components.md#saving-at-the-same-time) for the
`pipeline.*` keys; keep the order to the panel and `shieldon:pipeline`.

## Events

Every action dispatches an event (`Shieldon\Core\Events\IpBanned`,
`VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) through Laravel's
event dispatcher, so you can listen to them like to any other event.
[fail2ban](fail2ban.md) shows a listener that logs each permanent ban.
A request for an agent's approval dispatches
`Shieldon\Laravel\Events\ApprovalRequested`.

## See also

- [Installation](installation.md): the commands to run and schedule.
- [Extending](extending.md).
