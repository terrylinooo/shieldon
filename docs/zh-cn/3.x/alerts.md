# 告警通知

[全部文档](README.md)

Shieldon 会在封禁某个地址时向你发送通知：支持邮件、Slack、Discord 或 Telegram，无需额外安装扩展包。本页介绍如何配置通知渠道、测试发送、选择触发事件、防刷保护，以及通过其他渠道发送告警。如果在 Laravel 之外使用，请参阅[不使用 Laravel](without-laravel.md)。

## 配置通知渠道

在 `.env` 中配置你需要的通知渠道，不需要的留空即可：

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` 将每个渠道映射到对应的接收地址：`mail` 可传入单个地址或地址数组。未配置任何渠道时不会发送任何通知。

接着向所有已配置的渠道发送一条测试告警：

```bash
php artisan shieldon:alert-test
```

该命令会绕过队列立即发送，并针对每个渠道报告是否发送成功或失败原因：包括服务商返回的响应（例如 `"Telegram answered with HTTP 400: Bad Request: chat not found"`）或格式有误的配置项。`shieldon:doctor` 也会检查这些配置，但不会实际发送消息。

## 事件

`notifications.events` 列出了会触发告警的事件：

| 事件 | 触发时机 |
|---|---|
| `ban_escalated` | 临时封禁升级为永久封禁（[封禁升级](how-it-works.md)）。 |
| `temporary_ban` | 被质询的访客受到临时封禁；在流量较大的站点上会较为频繁。 |
| `manual_ban` | 管理员手动封禁了某个地址。 |
| `honeypot_ban` | 客户端请求了[诱饵 URL](honeypot.md)并被封禁。 |
| `probe_ban` | 客户端持续探测[扫描器常尝试的路径](scanner-probes.md)并被封禁；在任何公开站点上都会比较频繁。 |
| `stage_ban` | 你的[自定义阶段](extending.md)拒绝了访客并请求封禁。 |
| `approval_requested` | 某个 API 密钥的写操作正在等待人工审批；请参阅[AI Agent 与 MCP](mcp.md)。 |

默认启用的事件是 `ban_escalated` 和 `approval_requested`。可以在管理面板的 Settings 页面修改该列表。`approval_requested` 是 Laravel 集成特有的事件（Core 中没有审批机制）：无论绑定了哪种 `SettingsSchema`，服务提供者都会将它添加到选项中，因此 Settings 页面和 `GET {panel}/api/settings` 都会将它与其他事件一并列出。

## 告警发送机制

- **队列化。** 告警以队列通知的形式发送，因此触发封禁的请求绝不会等待邮件服务器或 Webhook 响应。发送由队列 Worker 执行，投递失败会导致任务失败并由 Worker 的 `--tries` 参数重试。`notifications.queue` 用于指定队列连接和队列名称，Webhook 等待响应的超时时间为 `notifications.timeout`（5 秒）。
- **防刷保护。** 默认每 10 分钟时间窗口内，每种类型只发送一条实时告警（`SHIELDON_NOTIFY_THROTTLE_WINDOW`，单位为秒；设为 `null` 或 `0` 则发送每一条告警）。之后的同类型封禁会被计数，并在时间窗口结束后发送一条汇总消息，说明期间新增了多少次封禁（例如 `"Shop: 37 more temporary bans during this period"`）。该汇总由延时任务或下一次同类型封禁触发，以先发生者为准。如果使用 `sync` 队列连接，则不存在延时任务：汇总消息会等待下一次同类型封禁触发，若在 `lookback`（默认 6 个窗口，即 1 小时）内没有新封禁发生则丢弃该汇总。计数存储在计数器缓存存储（`shieldon.counters`）中，因此共享该缓存的所有 Worker 和服务器共用同一个限流计数。时间窗口按整点时钟对齐（如 10:00、10:10……），而非从第一次封禁开始计算；修改窗口时长会丢弃仍在等待的汇总。在 SQS 上延时任务最长支持 15 分钟，因此请将窗口时长保持在该限制之内。`approval_requested` 不受限流保护，因为每条请求都需要等待审批决定。
- **密钥安全。** Webhook URL 和 Bot Token 保存在 `.env` 中。进入队列的通知对象只携带指向配置项的指针，因此密钥永远不会进入 `jobs` 或 `failed_jobs` 数据表，也不会出现在异常信息、日志或命令输出中。
- **消息文案。** 通知文案使用 `shieldon.notifications.locale` 或应用当前的语言环境（内置英文、繁体中文、简体中文和日文；可通过 `--tag=shieldon-lang` 发布语言文件进行修改）。如果使用了按访客切换语言环境的中间件，请显式设置 `locale`。所有渠道的消息均为纯文本格式。

## Telegram

通过 `@BotFather` 创建一个 Bot，将其添加到群组或频道（或直接与它发起私聊），然后使用群组/频道的数字 ID（群组和频道以 `-100...` 开头）或公开频道的 `@name`。
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` 可用于指向你自己的 Bot API 服务器。
Telegram 无法禁止消息中的 `@` 提及，因此如果你的应用名称中包含 `@username`，该成员将会收到提醒；Discord 则不会提醒任何人。

## 其他渠道

将 `notifications.notification` 设置为 `Shieldon\Laravel\Notifications\FirewallAlert` 的子类，在其中实现对应的 `to<Channel>()` 方法，并将路由添加到 `notifications.routes`。如果需要自定义发送到 Slack、Discord 和 Telegram 的内容，可重写其 `toAlert()` 方法。

对于其他自定义需求，每次封禁都会派发可监听的事件；请参阅[Artisan 命令与 Facade](artisan.md)及 [fail2ban](fail2ban.md) 示例。

## 另请参阅

- [配置](configuration.md)。
- [多服务器运行](several-servers.md)：队列 Worker 与共享计数器存储。
