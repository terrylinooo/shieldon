# 工作原理

[全部文档](README.md)

本页说明 Shieldon 如何处理请求：包括其使用的术语、防御层级、每个请求都会经过的检查管道、可能得出的裁决结果、做出裁决的规则与过滤器，以及随之触发的封禁机制。相关子模块的完整细节请参阅各链接页面。

## 核心术语

| 术语 | 含义 |
|---|---|
| Stage（阶段） | 检查管道中的一个步骤：一条规则或一个过滤器。 |
| Rule（规则） | 根据请求本身特征（地址、User-Agent、请求头、路径）做出判断的阶段。 |
| Filter（过滤器） | 根据客户端一段时间内行为特征（请求计数）做出判断的阶段。 |
| Component（组件） | 管理面板[规则组件](rule-components.md)页面所展示的阶段；也指在该页面无需代码直接创建的阶段。 |
| Verdict（裁决） | 阶段做出的决定：`allow`（允许）、`deny`（拒绝）、`challenge`（质询）或 `queue`（排队）。 |
| Blocked（已拦截） | 除 `allow` 以外获得任何裁决的请求。已拦截的请求会被记录到日志中。 |
| Trusted crawler（可信爬虫） | 经过 DNS 验证的搜索引擎爬虫（Google、Bing 等）。 |
| Temporary ban（临时封禁） | 当某个阶段（通常是过滤器）对访客发起质询时启动的封禁；会在一段时间后自动解除，或在访客完成验证码后解除。 |
| Permanent ban（永久封禁） | 不会自动过期且无法通过验证码解除的封禁：包括升级封禁、未设置过期时间的手动封禁，以及阶段请求的无期限封禁。这些封禁（以及带过期时间的手动封禁）会被推送至[边缘防火墙](edge-firewalls.md)。 |
| Manual ban（手动封禁） | 通过管理面板、Artisan 命令、Facade、API 或 AI 代理创建的封禁，可设置或不设置过期时间。验证码无法解除此类封禁。 |
| Stage-requested ban（阶段请求封禁） | 某个阶段在拒绝请求时主动发起的封禁，例如蜜罐触发的封禁：默认持续一天，也可设为永久。 |

## 防御层级

![Shieldon 的防御层级：请求首先经过边缘封禁列表（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）丢弃已封禁客户端的流量，随后进入可选的运行 fail2ban 的服务器层，最后进入 PHP 应用的防火墙中间件与检查管道，返回 allow、deny 403、challenge 验证码或 queue 503；带过期时间的封禁保留在应用层，而永久封禁（升级封禁，默认关闭）与手动封禁会推送至边缘节点并写入供 fail2ban 读取的日志。](../../images/layers.svg)

Shieldon 采用多层防御。从外到内，一次请求依次经过：

- **边缘层（Edge）。** 位于服务器前端的 Cloudflare、AWS WAF、Google Cloud Armor 或 Azure WAF。永久封禁会被推送到此处，使被封禁的客户端在消耗任何服务器资源之前就被直接丢弃。在边缘网络之后，Shieldon 会从边缘服务商的请求头中读取客户端真实地址。请参阅[边缘防火墙](edge-firewalls.md)。
- **服务器层（Server，可选）。** 位于边缘层与应用之间的 fail2ban。Shieldon 本身绝不会修改服务器的防火墙规则，但你可以编写几行自定义代码，将每次永久封禁写入 fail2ban 读取的日志中，让服务器防火墙在 PHP 运行前直接丢弃该客户端流量。这适合访客直接访问的单台服务器；若前方还有边缘网络，服务器看到的将只是边缘节点的地址。请参阅 [fail2ban](fail2ban.md)。
- **应用层（Application）。** Shieldon 运行在你的业务代码之前。规则根据请求特征进行判断，过滤器根据客户端行为进行判断；可疑客户端会收到验证码并进入临时封禁，而持续恶意访问的客户端则可能被永久封禁。

## 检查管道

![请求在检查管道中的流转过程：各阶段按顺序执行，首先是 IP 规则与存储规则，其次是可信爬虫、蜜罐、扫描器探测与其他规则，最后是各类过滤器；首个返回明确裁决的阶段决定最终结果；allow 放行请求进入应用，deny 返回 403，challenge 显示验证码并开始临时封禁，queue 返回 503；没有任何阶段给出裁决的请求将被放行。](../../images/pipeline.svg)

每次请求都会被封装为一个 `Visitor`（包含 IP、User-Agent、请求头、会话、请求方法和路径）。`Firewall` 会将其依次送入检查管道：即按顺序遍历已开启的阶段（配置于 `shieldon.stages`，或在面板[规则组件](rule-components.md)页面保存的顺序）。首个返回裁决的阶段直接决定结果；通过全部阶段的访客则被放行。

`config/shieldon.php` 中的默认顺序如下：

| 阶段 | 默认开启 | 判断依据 |
|---|---|---|
| `IpRule` | 是 | 配置文件和设置中的 IP 允许列表与拒绝列表。 |
| `RuleListRule` | 是 | 数据库中存储的允许规则与封禁规则。 |
| `TrustedBotRule` | 是 | 可信爬虫：通过 DNS 验证的搜索引擎爬虫。 |
| `HoneypotRule` | 是（在诱饵文件生成前不执行任何操作） | 对[诱饵 URL](honeypot.md) 的请求。 |
| `ProbeRule` | 是 | [漏洞扫描器](scanner-probes.md)尝试访问的路径。 |
| `UserAgentRule` | 是 | 请求的 User-Agent。 |
| `HeaderRule` | 是（列表默认为空） | 请求头信息。 |
| `RdnsRule` | 否 | 客户端的反向 DNS 域名。 |
| `FrequencyFilter` | 是 | 客户端发送请求的频率次数。 |
| `CookieFilter` | 否 | 客户端是否运行了 [JavaScript Cookie](javascript-cookie.md) 脚本。 |
| `RefererFilter` | 否 | 缺少 `Referer` 的请求。 |
| `MultiSessionFilter` | 否 | 单个客户端持有的会话数。 |
| `SessionLimitFilter` | 否 | 当前同时在线的访客数量。 |

请确保将规则放在过滤器之前：已被允许的 IP 或可信爬虫在其对应规则命中后会直接跳过后续所有阶段。未开启的阶段不会被实例化，因此不会带来任何性能开销。未获得任何阶段裁决的请求会得到 `Verdict::undecided()`（即放行）；在自定义代码中比较裁决结果之前，请参阅[扩展开发](extending.md)。

## 裁决结果

| 裁决 | 访客收到的响应 |
|---|---|
| `allow` | 正常进入你的应用程序。 |
| `deny` | 返回 403 拒绝访问页面。 |
| `challenge` | 返回带有[验证码](captcha.md)的 403 页面。完成验证即可解除临时封禁、重置计数并跳转回原本请求的页面。 |
| `queue` | 返回 503 页面，提示站点当前繁忙（达到在线人数上限）。 |

期望接收 JSON 响应的客户端则会收到 `{"message", "action"}`，并在封禁存在结束时间时附带 `retry_after` 字段及 `Retry-After` 响应头，或在排队时返回队列位置 `position`。返回 403 页面时同样会附带 `Retry-After` 响应头，这是刻意设计的：临时封禁有明确有效期，而这是客户端用于识别“稍后再试”的标准响应头。对于刚刚触发过滤器的访客，该值为临时封禁时长，而非过滤器的统计时间窗口。

除非开启 `pages.show_reason`，否则内部原因代码（例如 `minutely_limit`）绝不会展示给访客：开启它固然有助于技术支持排查，但也会向爬虫暴露其触碰了哪一项阈值。这些提示页面本身是可发布的 Blade 视图；请参阅[配置](configuration.md)。

## 规则

**规则**根据请求本身的特征进行判断：

- `IpRule`：支持 IPv4、IPv6 地址及 CIDR 网段。允许列表优先；`deny_all` 会拒绝所有未在允许列表中的地址。
- `RuleListRule`：读取数据库中存储的允许与封禁记录（包括手动允许与封禁、临时封禁，以及各阶段请求的封禁）。
- `TrustedBotRule`：通过反向和正向 DNS 解析验证 Google、Bing、Yahoo、Yandex、Facebook、Twitter 以及你自行添加的爬虫。验证通过的可信爬虫会被放行；伪造这些爬虫 User-Agent 的冒充者则会被拒绝。每个地址的验证结果都会被缓存，新地址会在单客户端及全局查询预算内（`rules.trusted_bots`）进行验证，从而防止大量伪造爬虫的洪水请求把所有工作进程拖死在 DNS 查询上。
- `HoneypotRule`：封禁请求诱饵 URL 的客户端；请参阅[蜜罐](honeypot.md)。
- `ProbeRule`：拒绝漏洞扫描器常试探的路径（如 `/.env` 或 `/wp-login.php`），并封禁持续试探的客户端；请参阅[扫描器探测](scanner-probes.md)。
- `UserAgentRule`：拦截匹配的 User-Agent 片段（默认拦截部分 SEO 爬虫和网页归档工具），并可选择拒绝空 User-Agent。
- `HeaderRule`：拦截指定的请求头值，或要求请求必须包含所有正常浏览器都会发送的请求头。
- `RdnsRule`：拒绝解析到所列域名下的主机名，并可选择拦截没有主机名或反向解析无法回环验证的客户端。由于它会在每次请求时执行 DNS 查询（按地址缓存）且没有查询预算限制，因此仅应在前端存在限流机制（如 CDN 或代理速率限制）时开启。

`config/shieldon.php` 中的 `rules` 配置段详细记录了每条规则的选项。

## 过滤器

**过滤器**统计每个客户端的行为数据，并在超出限制时发起质询：

- `FrequencyFilter`：限制每秒、每分钟、每小时和每天的请求次数（默认分别为 5、60、1,000 和 5,000；设为 `null` 可关闭对应限制）。
- `CookieFilter`：检查由 JavaScript 设置的 Cookie；请参阅 [JavaScript Cookie](javascript-cookie.md)。
- `RefererFilter`：拦截没有 `Referer` 请求头的请求。
- `MultiSessionFilter`：限制单个客户端拥有的不同会话数量。该过滤器要求 session 中间件在 Shieldon 中间件之前运行。
- `SessionLimitFilter`：限制同时在线访客数。超出上限的访客不会被质询，而是进入排队状态（返回 503）。由于访客按会话计数，丢弃会话 Cookie 的机器人每次请求都会占用一个新名额，因此请务必将频率过滤器放在它前面。

客户端按 IPv4 地址或 IPv6 `/64` 前缀（`shieldon.ipv6_prefix`）进行识别。计数值保存在计数器缓存存储（`shieldon.counters.cache_store`）中，所有服务器工作进程必须共享该存储。

## 封禁机制

- **临时封禁。** 当某个阶段（通常是过滤器）对访客发起质询时，访客会被封禁 `bans.temporary_seconds`（默认一小时），在此期间每次请求都会看到验证码，直到验证通过或封禁期满。将其设为 `null` 可关闭临时封禁：此时质询仅在触发限制的统计窗口内有效。
- **升级封禁**（与 2.x 一样默认关闭）。已经处于封禁状态的访客若仍接连快速发送请求，将被永久封禁：在连续 `bans.escalation.attempts`（10）次请求中，每次间隔不超过 `within`（5）秒即可触发；停顿超过 `reset_after`（1,800）秒则重新计数。该机制每次收到已封禁访客的请求都会产生一次数据库写入。请谨慎开启：永久封禁不会过期，而正常用户也可能误触（例如连续刷新验证页面、单个视图会并发多个请求的单页应用、共享同一出口 IP 的大量用户，或多次抓取同一链接的社交媒体爬虫）。
- **手动封禁**可在管理面板的 Rules 页面创建，也可通过 [`shieldon:ban`](artisan.md)、[Facade](artisan.md)、[REST API](api.md) 或 [AI 代理](mcp.md)创建。验证码无法解除手动封禁。
- **阶段请求的封禁。**[蜜罐](honeypot.md)和[扫描器探测](scanner-probes.md)会主动对客户端执行封禁，默认时长为一天；你也可以在[自定义阶段](extending.md)中主动请求封禁。

所有封禁记录均由 `RuleListRule` 阶段读取。如果关闭了 `RuleListRule`，临时封禁仍会被写入数据库，但不会产生任何拦截效果，因此此时也应将 `bans.temporary_seconds` 设为 `null`。永久封禁可进一步推送至[边缘防火墙](edge-firewalls.md)和 [fail2ban](fail2ban.md)。

## 延伸阅读

- [规则组件](rule-components.md)：在管理面板中调整检查阶段顺序、控制开关并创建自定义组件。
- [配置](configuration.md)：规则、过滤器与封禁机制的所有配置选项。
- [已知限制](known-limitations.md)。
