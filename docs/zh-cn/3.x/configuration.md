# 配置

[全部文档](README.md)

Shieldon 的配置位于 `config/shieldon.php` 中，其中许多选项也可以在运行时通过管理面板直接修改。本页将配置文件的各个部分映射到对应的说明文档，说明哪些选项支持通过面板修改以及数据库中的配置如何缓存，并介绍访客可见页面及其多语言翻译。

## config/shieldon.php

所有配置项都集中于 `config/shieldon.php`，并按配置段逐一附有注释说明（可通过 `php artisan shieldon:install` 发布）：

| 配置段 | 用途说明 |
|---|---|
| `enabled` | 在不移除中间件的前提下关闭防火墙（`SHIELDON_ENABLED`）。 |
| `stages` | 按运行顺序列出所有规则与过滤器。可在此添加自定义类。请参阅[工作原理](how-it-works.md)。 |
| `rules`、`filters`、`ipv6_prefix` | 各检查阶段的规则列表与阈值限制。 |
| `bans` | 临时封禁时长与升级封禁策略。请参阅[工作原理](how-it-works.md)。 |
| `honeypot`、`probes` | 蜜罐的诱饵文件与封禁设置；扫描器探测的内置目录、分组、匹配模式、例外路径及封禁设置。请参阅[蜜罐](honeypot.md)和[扫描器探测](scanner-probes.md)。 |
| `captcha` | 验证码驱动（`image`、`pow`、`slider`、`recaptcha`、`recaptcha_v3`、`turnstile`）、密钥以及质询验证路由。请参阅[验证码驱动](captcha.md)。 |
| `pages` | 为被误拦访客提供的联系链接，以及页面是否显示具体拦截原因。请参阅[下文](#页面与翻译)。 |
| `panel` | 管理面板的访问路径、域名、中间件、登录模式、空闲超时、仪表盘统计天数以及自定义 Logo。请参阅[管理面板](admin-panel.md)和[面板账号](panel-accounts.md)。 |
| `api`、`mcp` | REST API 的密钥与限流；MCP 服务器的开关与审批策略。请参阅 [REST API](api.md) 和 [AI 代理与 MCP](mcp.md)。 |
| `settings` | 运行时配置的缓存方式。请参阅[下文](#运行时设置)。 |
| `logs`、`audit` | 日志保留天数与队列设置；审计日志保留天数。 |
| `notifications` | 告警发送渠道（邮件、Slack、Discord、Telegram 或任意 Laravel 通知渠道）及发送频率控制。请参阅[告警通知](alerts.md)。 |
| `edge`、`trusted_proxies` | 边缘防火墙配置及其凭据；在边缘网络之后读取客户端真实地址。请参阅[边缘防火墙](edge-firewalls.md)。 |
| `database`、`counters`、`dns` | 数据库连接与表名，以及用于计数器和 DNS 解析结果的缓存存储。请参阅[多服务器部署](several-servers.md)。 |

管理面板的[系统页面](admin-panel.md)列出了该配置文件读取的每一个环境变量、对应的配置键以及当前生效值。

## 运行时设置

许多配置项还支持在运行时通过管理面板或调用 `Shieldon::updateSettings()` 进行修改，包括：规则列表、过滤器的阈值与时间窗口、封禁与升级策略、验证码驱动、页面选项、日志保留策略、通知事件、蜜罐与扫描器探测选项、检查管道的顺序与开关，以及边缘防火墙配置（完整可修改键列表见 `Shieldon\Core\Settings\SettingsSchema`）。存储在数据库中的值会覆盖配置文件中的默认值，直到将其重置（在面板中点击 "Use config value"）。检查阶段类列表、连接配置和路由配置仅从配置文件读取；除边缘防火墙凭据外，其余各类密钥与凭据也仅从配置文件读取。

![设置页面：支持上传自定义 Logo，并可在线调整验证码驱动、日志保留时间、通知事件与访客页面选项，每项均会显示其配置文件默认值。](../../images/panel-settings.png)

各个检查阶段自身的选项位于[规则组件](rule-components.md)页面的对应卡片中，而不在设置页面；边缘防火墙的选项则位于[边缘防火墙](edge-firewalls.md)页面。

存储在数据库中的设置仅从设置表读取一次，随后缓存到 `settings.cache_store`（设为 `null` 则使用默认缓存存储）中，缓存时长为 `settings.cache_ttl` 秒（默认一小时；设为 0 则每次请求都查询数据表）。修改设置时会立即将新配置写入缓存，因此共享同一缓存存储的服务器在下一次请求时即可生效；如果使用的是非共享存储（如 `file`），其他服务器则要等到各自缓存过期后才能感知变化。在 Octane 环境下，工作进程会沿用启动时加载的配置，直到进程重启。

无论启用了哪些检查阶段，每一个经过 `shieldon` 中间件的请求都依赖这些配置：在设置表尚未创建之前，或者缓存已过期而数据库不可用时，这些请求都会报错失败，而不会未经检查直接放行；如果手动在数据库中修改配置导致格式校验不通过，也会出现同样行为。将 `enabled` 设为 `false` 则会直接跳过 Shieldon，不再读取这些配置。

## 页面与翻译

质询页面、拒绝访问页面和排队页面均为 Blade 视图，内置英文、繁体中文、简体中文和日文翻译。如需自定义修改，可先发布这些视图和语言包：

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

如果你发布了 `layout.blade.php`，必须确保其 `<style>` 标签内保留 `@stack('styles')`：质询页面会通过它注入验证码驱动所需的样式（例如滑块拼图，或实现了 `HasStyles` 接口的自定义驱动）。在滑块驱动推出之前发布的旧版布局缺少该指令，会导致滑块拼图显示异常；请重新发布布局文件，或手动补上这一行。当启用滑块驱动时，若已发布的布局缺少该栈，或已发布的质询视图缺少 `@push('styles')` 块，`php artisan shieldon:doctor` 会发出警告。

`pages.contact_url`（`SHIELDON_CONTACT_URL`）可为被误拦的访客提供一个联系链接：支持 `http(s)`、`mailto` 链接或站内相对路径，其他格式的值会被忽略并记录日志。`pages.show_reason` 会在页面和 JSON 响应中附带原因代码（如 `minutely_limit`）；请参阅[工作原理](how-it-works.md)。

## 延伸阅读

- [安装](installation.md)。
- [Artisan 命令与 Facade](artisan.md)：`Shieldon::updateSettings()`。
- [扩展开发](extending.md)：自定义设置项。
