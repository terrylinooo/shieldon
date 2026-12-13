# Alerts

[All documentation](README.md)

Shieldon tells you when it bans an address: by mail, on Slack, on Discord
or on Telegram, with no extra package. This page covers setting up the
routes, testing them, choosing the events, the flood protection, and
sending alerts through other channels. Outside Laravel, see
[Without Laravel](without-laravel.md#alerts).

## Setting up the routes

Set the routes you want in `.env` and leave the others out:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` maps each channel to its route: `mail`
takes an address or a list of them. Nothing is sent while no route is
set.

Then send a test alert to every route:

```bash
php artisan shieldon:alert-test
```

It sends right away, without the queue, and says for each route whether
the alert went out or why not: what the service answered ("Telegram
answered with HTTP 400: Bad Request: chat not found") or which setting is
malformed. `shieldon:doctor` checks the routes too, without sending.

## Events

`notifications.events` lists the events that send an alert:

| Event | When |
|---|---|
| `ban_escalated` | A temporary ban became permanent ([escalation](how-it-works.md#bans)). |
| `temporary_ban` | A challenged visitor was banned for a while; frequent on a busy site. |
| `manual_ban` | An administrator banned an address. |
| `honeypot_ban` | A client requested a [decoy URL](honeypot.md) and was banned. |
| `probe_ban` | A client kept probing for [paths scanners try](scanner-probes.md) and was banned; frequent on any public site. |
| `stage_ban` | A [stage of your own](extending.md#asking-for-a-ban) denied a visitor and asked for a ban. |
| `approval_requested` | An API key's write waits for a person's approval; see [AI agents and MCP](mcp.md#approvals). |

The default is `ban_escalated` and `approval_requested`. The admin
panel's Settings page can change the list. `approval_requested` is the
Laravel integration's own (Core has no approvals): the service provider
adds it to the setting's choices whatever `SettingsSchema` is bound, so
the Settings page and `GET {panel}/api/settings` list it with the rest.

## How alerts are sent

- **Queued.** The alerts are queued notifications, so the banned request
  never waits for a mail server or a webhook. A queue worker sends them,
  and a failed delivery fails its job, which the worker's `--tries`
  retries. `notifications.queue` picks the connection and queue, and the
  webhooks wait `notifications.timeout` (5) seconds for an answer.
- **Flood protection.** One alert of each kind per window, 10 minutes by
  default (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, in seconds; `null` or `0`
  sends every alert). The bans after it are counted, and once the window
  is over, one summary says how many there were ("Shop: 37 more
  temporary bans during this period"). A delayed job sends it, or the
  next ban of that kind, whichever comes first. On a `sync` queue
  connection there is no delayed job: the summary waits for the next ban
  of that kind, and is dropped if none comes within the `lookback` (six
  windows, an hour by default). The count lives in the counters' cache
  store (`shieldon.counters`), so every worker and server sharing it
  shares the limit. Windows follow the clock (10:00, 10:10, ...), not the
  first ban; changing the window drops the summaries still waiting. On
  SQS, which delays a job by 15 minutes at most, keep the window that
  short. `approval_requested` is not throttled, since each one waits for
  a decision.
- **Secrets.** Webhook URLs and the bot token stay in `.env`. The queued
  notification carries only a pointer to the configuration, so they never
  reach the jobs or `failed_jobs` table, and they never appear in the
  errors, the logs or the commands' output.
- **Wording.** The messages are in `shieldon.notifications.locale`, or
  the app's current locale (English, Traditional Chinese, Simplified
  Chinese and Japanese ship; publish them with
  `--tag=shieldon-lang` to change them). Set `locale` if a middleware
  switches the locale per visitor. They are plain text everywhere.

## Telegram

Create a bot with @BotFather, add it to the group or channel (or start a
chat with it), and use the chat's numeric id (`-100...` for groups and
channels) or a public channel's `@name`.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` points at your own Bot API server.
Telegram cannot keep a message from pinging, so an `@username` in your
app's name notifies that member; Discord pings no one.

## Other channels

Set `notifications.notification` to a subclass of
`Shieldon\Laravel\Notifications\FirewallAlert` with your channel's
`to<Channel>()` method and add its route to `notifications.routes`. To
change what Slack, Discord and Telegram get, override its `toAlert()`.

For anything else, every ban dispatches an event you can listen to; see
[Artisan commands and the facade](artisan.md#events) and the
[fail2ban](fail2ban.md) example.

## See also

- [Configuration](configuration.md).
- [Running on several servers](several-servers.md#queue-workers): queue
  workers and the shared counter store.
