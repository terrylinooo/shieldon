# 管理面板

[全部文档](README.md)

管理面板可以查看 Shieldon 拦截了哪些请求，并让你无需重新部署即可修改规则、限制和边缘防火墙。本页先带你概览面板的各个页面，再介绍审计日志、系统状态页面和自定义标志。关于登录、账户、角色和双因素认证，请参阅[面板账户](panel-accounts.md)。

## 访问位置

管理面板位于 `/shieldon`（`shieldon.panel.path`、`SHIELDON_PANEL_PATH`），除非 `shieldon.panel.domain` 指定了其他域名，否则部署在应用自身的主机下。在任何环境中，面板的所有内容都必须登录后才能访问。

- 面板的 JSON API 运行在 `shieldon.panel.middleware`（`web`）之下，因此会使用你的会话并检查 CSRF 令牌。该中间件必须像 `web` 一样启动会话并校验 CSRF 令牌：如果没有令牌校验，其他站点就可能以你的名义封禁地址。
- 面板的所有响应都会禁止在 frame 中显示（`X-Frame-Options` 和 CSP `frame-ancestors`）。
- `shieldon.panel.path` 不能为空（否则面板会占用应用的首页）；若要关闭面板，请将 `shieldon.panel.enabled`（`SHIELDON_PANEL_ENABLED`）设为 false。如果路由已缓存，在开启或关闭面板后请重新运行 `php artisan route:cache`。
- 面板的构建文件由 `shieldon:install` 发布；每次升级后请重新发布这些文件（请参阅[安装](installation.md)）。

面板采用统一的浅色外观；即使操作系统设为深色模式，面板也保持浅色。

## 面板页面

| 页面 | 权限 | 显示内容 |
|---|---|---|
| 概览 | `dashboard:view` | 最近 `panel.dashboard_days` 天（默认 7 天，可选 1 到 90 天）内被拒绝、要求验证和排队的请求、每日拦截请求数、生效中的规则、当前配置以及边缘防火墙的最近一次同步状态。 |
| 规则 | `rules:view` | 已保存的放行与封禁规则，以及每条封禁在边缘的状态；可添加、修改和解除规则。 |
| 日志 | `logs:view` | 防火墙拦截的请求，可按 IP 地址、动作、原因和时间筛选。 |
| [规则组件](rule-components.md) | `components:view` | 按顺序排列的检查阶段、各阶段的选项与开关、在面板中创建的组件，以及试运行功能。 |
| [边缘防火墙](edge-firewalls.md) | `edge:view` | 各服务商及其设置和最近一次同步状态、每个服务商当前持有的地址列表，以及边缘网络的 IP 范围。 |
| [设置](configuration.md) | `settings:view` | 运行时设置以及你的自定义标志。 |
| [系统状态](#系统状态页面) | `system:view` | 安装配置方式及运行健康状态。 |
| [用户](panel-accounts.md) | `users:view` | 面板账户及其角色和权限。 |
| [审计日志](#审计日志) | `audit:view` | 谁在何时修改了什么。 |
| [待审批](mcp.md) | `approvals:view` | AI 代理请求执行的变更。 |
| [API 密钥](api.md) | `api_keys:view` | 用于 REST API 和 MCP 服务器的密钥。 |

![Shieldon 管理面板概览页：显示最近 7 天内被拒绝、要求验证和排队的请求、每日拦截请求数、生效中的规则与当前配置。](../../images/panel-dashboard.png)

![规则页面：为 IP 地址添加放行或封禁规则，以及已保存的规则和每条封禁在边缘的状态。](../../images/panel-rules.png)

![日志页面：按 IP 地址、动作、原因和时间筛选，以及防火墙拦截的请求列表。](../../images/panel-logs.png)

服务器会在每一次 API 调用时检查权限；面板前端只会隐藏账户无权使用的部分。

## 账户菜单

当前登录的账户位于菜单底部：点击其按钮会打开菜单，包含你的**账户**（密码和双因素认证）、**API 密钥**（需具备 `api_keys:view` 权限）、语言切换（English、繁體中文、简体中文、日本語、한국어、Français、Deutsch、Español、Português (Brasil)、Italiano、Русский、Türkçe、Tiếng Việt、Bahasa Indonesia，以及采用从右到左布局的 العربية；在你自行选择前会使用应用的默认语言，选择后当前浏览器会记住该语言）和**退出登录**。右上角的 **API 文档**链接（需具备 `api_keys:view` 权限）用于打开 [REST API](api.md) 和 [MCP](mcp.md) 参考页面。

在 `gate` 模式下，该菜单显示应用自身的用户，并且仅提供语言切换；请参阅[改用应用自身的用户](panel-accounts.md)。

## 审计日志

在面板中所做的每一项变更都会写入审计日志（`shieldon_audit` 数据表）：包括规则、设置和边缘凭据、规则组件和检查流程顺序、边缘封禁列表和 IP 范围、手动发起的同步请求、标志、账户、角色与权限、双因素认证要求，以及每个人自己的密码和第二因素设置。以下操作同样会被记录：

- 每次登录和敏感变更的确认（连同所使用的第二因素方式：应用验证码，或恢复码及剩余数量）；
- 每次密码或验证码校验失败（包括尝试的用户名，以及设置第二因素时输错的验证码）和退出登录；
- `shieldon:admin`、`shieldon:ban`、`shieldon:unban` 和 `shieldon:pipeline --reset` 所做的变更，以“artisan”及命令名称作为记录来源；
- 每次创建或撤销 API 密钥、使用密钥所做的每一项变更以及每次被拒绝的密钥（请参阅 [REST API](api.md)），还有每次审批请求及其处理决定（请参阅 [AI 代理与 MCP](mcp.md)）。

每条日志都会记录操作者（面板账户、API 密钥及其所属账户，或在 `gate` 模式下记录应用用户的邮箱、名称或 ID）、操作内容、涉及的地址或账户、变更前后的值，以及来源 IP 地址和浏览器信息。没有具体操作者的变更（例如过滤器自动添加的封禁、应用代码调用门面触发的操作、定时任务命令）不会被记录。

机密信息绝不会被记录：不会记录任何密码、验证码、TOTP 密钥或恢复码；边缘凭据也只按其键名记录为已设置、已清除或已还原。操作者名称会直接复制进日志条目中，因此即使账户日后被删除，日志仍然可读。

![审计日志页面：按操作者、区域、事件和时间筛选，以及由面板账户和命令行 shieldon:ban 添加或修改规则、登录的记录，包含每条操作的来源地址和浏览器。](../../images/panel-audit.png)

审计日志页面（拥有 `audit:view` 权限的账户可见：默认为所有者和管理员）按时间倒序列出日志条目，支持按操作者、区域、事件和时间筛选，点击每条记录即可查看具体变更内容。由于日志会显示每个账户的角色、权限以及登录来源地址，其中包括“用户”页面可能会隐藏的账户详情，因此授予 `audit:view` 权限时请留意这一点。保存账户或双因素认证要求时如果未作任何更改，不会新增日志条目。`shieldon:prune` 会删除超过 `shieldon.audit.retention_days`（默认 365 天；设为 null 则全部保留）或 `--audit-days` 指定天数的条目。

## 系统状态页面

系统状态页面（`system:view`：默认为所有者和管理员）用于展示 Shieldon 的安装配置情况以及当前是否健康，让你无需打开 `.env` 文件或运行 Artisan 命令即可了解详情：

![系统状态页面：安装信息卡片展示 Shieldon、PHP 和 Laravel 版本、生产环境、调试模式关闭状态、应用密钥状态、面板路径、登录方式和缓存状态，并显示每项可配置设置对应的环境变量与配置键。](../../images/panel-system.png)

- **安装信息：** Shieldon、PHP 和 Laravel 的版本、`APP_ENV`、调试模式、`APP_KEY` 是否已设置、面板路径、域名和登录方式，以及配置和路由是否已缓存。当配置已缓存时，修改 `.env` 后只有在重新执行 `php artisan config:cache`（或 `config:clear`）后才会生效；开启或关闭面板、REST API 或 MCP 服务器后，只有在重新执行 `php artisan route:cache`（或 `optimize`）后才会生效；页面上也会给出相应提示。
- **功能：** 列出每个开关的当前值以及设置它的环境变量：防火墙、日志及其保留时间、REST API、MCP 服务器（是否通过 `SHIELDON_MCP_ENABLED=false` 关闭、是否已安装 `laravel/mcp`、是否缺失于缓存路由中、其端点 URL）、验证码驱动、受信任代理预设、每个边缘防火墙（未使用、可用或缺少设置）及其试运行模式、每个告警渠道、双因素认证要求、队列与缓存存储。在面板中保存过的值会加以标记，并提供跳转到相应修改页面（设置、边缘防火墙或用户页面）的链接。
- **数据存放位置：** 各类存储与数据表，以及每项数据是否由所有服务器共享；请参阅[在多台服务器上运行](several-servers.md)。
- **环境变量：** `config/shieldon.php` 读取的每一个变量（直接从你的已发布配置文件或扩展包自带的配置文件中读取），连同其配置键和当前生效的值。
- **健康检查：** 每次打开该页面时都会运行与 `shieldon:doctor` 相同的检查，显示正常、警告、失败或跳过状态及详细说明。这些检查不会发起网络请求；点击**运行网络检查**（同样需要 `edge:test` 权限，每分钟限三次）还会向每个边缘防火墙拉取其列表，与 `shieldon:doctor --edge` 的行为一致。当前生效的检查流程以及通过“规则组件”页面开关过的阶段也会一并列出。

该页面为只读页面。凭据、`APP_KEY`、令牌、Webhook URL、告警地址或包含密码的 URL 只会显示为“已设置”或“未设置”；检查中引用的外部文本（例如异常信息或服务商返回的错误）会清除配置中保存的机密值以及在边缘防火墙页面保存的凭据，如果服务商报错中带出了机密信息，会显示为 `[hidden]`。`shieldon:doctor` 自身的文案，以及 Shieldon 针对不合法配置给出的自身提示信息（其中只写明 `shieldon.*` 配置键名，绝不引用凭据本身）不会被修改。[REST API](api.md) 也在 `GET /system` 提供相同的报告，但不包含网络检查。

## 自定义标志

在“设置”页面（`settings:update`）可以替换左上角的 Shieldon 标志：选择一张不超过 256 KB 的 PNG、JPEG、WebP 或 SVG 文件，检查预览后保存即可。“恢复默认标志”会还原为 `config/shieldon.php` 中设置的标志，若未设置则还原为 Shieldon 默认标志。

标志保存在 `shieldon_files` 数据表中，因此所有服务器都会显示同一张图片。它会绘制在左上角菜单上方、与顶栏等高的专属区域内，高度为 40 像素，按比例缩放适应而不拉伸；其 alt 文本为应用名称（`app.name`）。Shieldon 默认标志是一份矢量文件，连同盾牌和大象图案的网站图标（favicon）一起随面板的构建文件发布。

如果你更希望在部署时直接指定标志，可以为 `shieldon.panel.logo`（或 `SHIELDON_PANEL_LOGO`）设置一个 URL 或 `public/` 下的相对路径；在面板中上传的标志优先级更高。

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

上传的文件会根据实际内容进行校验，而不是依赖文件名或浏览器发送的类型，任何不符合要求的文件都会被拒绝。包含脚本、事件处理器、声明或嵌入式文档的 SVG 同样会被拒绝；而且标志始终仅通过 `<img>` 标签显示，在其中 SVG 无法执行脚本。标志通过面板自身的地址（`/shieldon/logo`）提供服务，附带对应的 Content-Type、`X-Content-Type-Options: nosniff` 以及沙箱化的 Content-Security-Policy，因此你自己的 Content-Security-Policy 只需为其允许 `img-src 'self'`；保存前的预览则使用 `blob:` URL。

## 另请参阅

- [面板账户](panel-accounts.md)：登录、角色、双因素认证与 `gate` 模式。
- [REST API](api.md) 与 [AI 代理与 MCP](mcp.md)：面向脚本与代理的面板操作接口。
