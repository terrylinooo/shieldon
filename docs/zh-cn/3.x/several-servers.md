# 多服务器运行

[全部文档](README.md)

只要共享下文所述的数据状态，Shieldon 在负载均衡器后的多台应用服务器、虚拟机或容器上的运行方式与单台服务器完全一致。本页列出各项状态的存储位置、必须共享的数据、未共享时会出现的问题，以及如何在多台服务器间运行队列 Worker、定时调度器和可信代理。

单台服务器无需任何额外配置：默认设置即可正常工作，`php artisan shieldon:doctor` 也只会针对一旦加入第二台服务器时将会失效的项目发出警告（不会直接报错失败）。

## 简要说明

在负载均衡器后方，每台服务器必须共享同一个数据库、同一个支持原子锁的缓存存储（`redis`、`memcached`、`database` 或 `dynamodb`，用于计数器、设置缓存以及边缘同步锁），以及相同的 `APP_KEY`。否则每台服务器都会各自独立计数，客户端只需将请求分散到多台服务器上就能绕过限流。运行定时命令时请加上 `->onOneServer()`。

面板中的设置、流水线顺序和自定义组件缓存在 `settings.cache_store` 中，并在变更时刷新：使用所有服务器共享的缓存存储时，下一个请求即可看到变更；若使用单机缓存（`file`、`array`），或在滚动发布期间旧代码仍在运行时，部分服务器最多可能会有长达一个 `settings.cache_ttl` 的延迟。

## 各项状态的存储位置

| 状态 | 存储位置（Laravel） | 共享方式 |
|---|---|---|
| 规则（封禁、白名单、临时封禁及升级尝试次数） | 数据库，`shieldon_rules` | 数据库 |
| 日志 | 数据库，`shieldon_logs`（由队列任务写入） | 数据库 |
| 在面板中编辑的设置、流水线顺序及开关 | 数据库，`shieldon_settings`，并缓存在 `shieldon.settings.cache_store` | 数据库；配合共享缓存存储使变更立即到达所有服务器 |
| 在面板中构建的组件 | 数据库，`shieldon_components`，与设置采用相同方式缓存 | 数据库；配合共享缓存存储 |
| 面板账号、审计日志、API 密钥、待审批请求 | 数据库，`shieldon_users`、`shieldon_audit`、`shieldon_api_keys`、`shieldon_approvals` | 数据库 |
| 面板 Logo、已刷新的边缘网段 | 数据库，`shieldon_files`（边缘网段与设置一样进行缓存） | 数据库 |
| 边缘同步状态（上次运行时间、已持有条目） | 数据库，`shieldon_edge_syncs`、`shieldon_edge_entries` | 数据库 |
| 过滤器计数器（频率、Cookie、Referer、多会话）、封禁前的探测计数、会话上限池、已使用的验证码令牌、滑块失败次数限制、可信爬虫查询配额、告警防刷限流 | 缓存存储 `shieldon.counters.cache_store`（`CounterStore`） | 共享缓存存储 |
| 可信爬虫和 rDNS 规则的 DNS 解析结果 | 缓存存储 `shieldon.dns.cache_store` | 无需共享：单机缓存最多只是重新查询一次 |
| 边缘同步锁 | 缓存存储 `shieldon.edge.lock_store` | 共享缓存存储 |
| 流水线变更及审批请求锁 | 缓存存储 `shieldon.settings.cache_store` | 共享缓存存储 |
| Session ID（多会话和会话限制过滤器依此计数） | 访客的 Session Cookie，使用 `APP_KEY` 加密；计数值存于计数器存储中 | 所有服务器使用相同的 `APP_KEY`（任意 Session 驱动均可） |
| 验证码令牌 | 访客表单，使用 `APP_KEY`（或 `SHIELDON_CAPTCHA_SECRET`）签名 | 所有服务器使用相同的密钥 |
| 滑块背景图的缩放副本 | `shieldon.captcha.drivers.slider.cache_path`，位于各服务器本地磁盘 | 无需共享：每台服务器各自解码一次图片 |
| 蜜罐陷阱文件 | `shieldon.honeypot.file`，随应用代码提交；其路由写入路由缓存 | 代码部署：每台服务器获得相同文件，并执行 `route:cache` |

控制面板的[系统页面](admin-panel.md)会在“Where data is kept”下方展示当前安装环境下本表的前几行信息：包括计数器与设置所使用的缓存存储及其驱动，规则、日志和设置所使用的数据库连接与表名（或替换 Shieldon 存储绑定的自定义类名），以及每项存储是否已在多服务器间共享（`file` 会标注为“one server only”，`array` 会标注为“counts nothing”）。[REST API](api.md) 也会在 `GET /system` 的 `storage` 字段中返回相同信息。

图形验证码、工作量证明和滑块验证码均不在 Session 中保存任何状态：它们的令牌针对访客 IP 签名，并在计数器存储中标记为已使用，因此只要每台服务器拥有相同的 `APP_KEY`（或 `shieldon.captcha.drivers` 下对应驱动的 `secret`）和相同的计数器存储，由一台服务器签发的令牌就能被另一台服务器验证通过。滑块的失败次数限制及其令牌同样存放在计数器存储中，因此共享该存储后即可跨服务器生效。reCAPTCHA 和 Turnstile 则交由各自的服务商校验。

每次渲染质询页面生成验证码都会消耗 CPU，在测试容器（PHP 8.4，无覆盖率扩展）上的实测结果：图形验证码约 1.0 毫秒，滑块验证码约 3.6 毫秒（两张图片，页面约 30 KB），工作量证明的服务器端开销为零（计算开销在浏览器端）。站点自定义的滑块背景图每台服务器仅需解码一次（1,200 万像素 PNG 耗时 95 到 145 毫秒，占用 83 MB 内存），之后每次都直接从 `slider.cache_path`（`storage/framework/cache/shieldon`，位于每台服务器各自磁盘上）读取缩放后的副本。请参阅[验证码驱动](captcha.md)。

## 必须共享的项目

- **同一个数据库**：供所有服务器使用（使用默认连接或指定 `SHIELDON_DB_CONNECTION`）。数据库迁移只需执行一次。
- **同一个支持原子锁的缓存存储**：用于计数器、设置缓存和边缘同步锁，支持 `redis`、`memcached` 或 `database`（以及 `dynamodb`）。Laravel 的[原子锁](https://laravel.com/docs/12.x/cache#atomic-locks)和 `onOneServer()` 要求所有服务器连接同一个中心化缓存服务器。请将 `shieldon.counters.cache_store`、`shieldon.settings.cache_store` 和 `shieldon.edge.lock_store` 指向该存储，或者将它们留空并将它设为默认存储（`CACHE_STORE`）。
- **相同的 `APP_KEY`**（若设置了 `SHIELDON_CAPTCHA_SECRET` 也需一致）：所有服务器必须完全一致。Session 过滤器（`MultiSessionFilter`、`SessionLimitFilter`）仅根据访客 Cookie 中的 Session ID 计数，从不依赖 Session 中保存的内容，而 Laravel 只要能够解密 Cookie 中的有效 ID，即使当前服务器的 Session 驱动里没有对应数据，也会继续沿用该 ID。因此这两个过滤器只需要共享计数器存储和一致的 `APP_KEY`，并不要求使用共享 Session 驱动或粘性会话（Sticky Sessions）；当然，你的应用本身可能仍需为自己的业务数据配置共享 Session 驱动。相同的 `APP_KEY` 也用于解密保存在面板中的边缘防火墙凭据。

## 未共享时会发生什么

- **计数器位于 `file`（或 `array`）存储中。** 每台服务器各自独立计数。攻击者只要将请求分散到 N 台服务器上，就能在触发过滤器前发送 N 倍于限制的请求；在一台服务器上用过的验证码令牌在另一台服务器上还能再次通过；而且每台服务器都会单独消耗可信爬虫的查询配额。`array` 更糟：每次请求结束后状态即丢失，哪怕在单台服务器上也不会触发任何限制。
- **设置缓存在 `file` 存储中。** 在面板中做出的修改只会写入处理该请求的那台服务器的缓存中；其他服务器在缓存条目过期（`shieldon.settings.cache_ttl`，默认 1 小时）前都会一直沿用旧设置。若无法共享缓存，可将 `cache_ttl` 设为 0 以在每次请求时直接读取数据表，或者配置共享存储。针对流水线变更和审批请求的锁也仅在单台服务器上有效。
- **边缘同步锁位于 `file` 或 `array` 存储中。** 两台服务器（在使用 `array` 时甚至是两个进程）可能会同时执行同步。虽然同步本身最终仍能收敛，但部分云提供商拒绝并发修改（Cloudflare 同一时间只允许一个批量操作；AWS WAF 和 Azure 会校验锁令牌）。
- **每台服务器拥有不同的 `APP_KEY`。** 无法解密 Session Cookie 的服务器会开启一个新的 Session，这会被多会话过滤器记为又一个新会话、被会话限制过滤器记为又一个占用名额：正常访客因此会遭到质询或被迫排队。在一台服务器上签名的验证码令牌也会被另一台服务器拒绝。

`php artisan shieldon:doctor` 会针对上述各项存储发出警告；不过它无法检测所有服务器的 `APP_KEY` 是否一致。

## 队列 Worker

日志记录、告警通知以及封禁后的边缘同步均作为队列任务运行。你可以在任意数量的服务器上运行 Worker，只要它们连接同一个队列连接（`redis`、`database`、`sqs` 等）：每个任务只会被成功领取它的那一个 Worker 执行一次。`SendAlertSummaries` 和 `SyncEdgeFirewall` 会在共享的计数器存储和锁存储中认领工作，因此两个 Worker 绝不会重复发送同一份汇总或同时执行同步。使用 `sync` 连接时，任务会在处理该请求的同一台服务器上同步执行。

## 定时调度

你可以在每台服务器上，或仅在某一台服务器上运行 Laravel 调度器（每分钟执行 `php artisan schedule:run`）。如果在多台服务器上运行，请将操作共享数据库或云提供商的任务标记为每个集群只运行一次。[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server) 要求所有服务器共享同一个 `database`、`memcached`、`dynamodb` 或 `redis` 默认缓存存储（或通过 `Schedule::useCache('redis')` 指定）：

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` 自身也会获取边缘同步锁，因此即使意外启动了第二次运行也会跳过（退出码 0）；而 `onOneServer()` 可以从源头上避免重复启动。
- `shieldon:edge-ranges` 将网段写入数据库（`shieldon_files` 表），所有服务器读取的都是同一份副本，因此只需在一台服务器上执行刷新即可。如果共享了设置缓存存储，每台服务器都会立即看到刷新结果，否则会在缓存过期（`cache_ttl`）后生效；常驻进程 Worker（Octane）最多每分钟重读一次缓存。只有用于纯 PHP 的 `--path` 参数会将文件写入本地磁盘，是单机独享的：使用该模式时请在每台服务器上都运行一次，或将目录置于共享存储上。

## 负载均衡器与边缘节点后的可信代理

客户端地址必须在每一跳转发中得以保留：

- **仅使用负载均衡器。** 在 Laravel 的 `TrustProxies` 中配置负载均衡器的地址或子网；Shieldon 会直接读取 `Request::ip()`。
- **在负载均衡器前方还有边缘节点（Cloudflare、CloudFront、Google、Azure Front Door）。** 将 `SHIELDON_TRUSTED_PROXY_PRESET` 设为对应的边缘服务商，并将负载均衡器的子网列入 `shieldon.trusted_proxies.proxies`：Shieldon 随后会同时信任边缘节点网段和你的负载均衡器，并从右向左跳过这两层读取 `X-Forwarded-For`。请参阅[边缘防火墙](edge-firewalls.md)。
- 请同样为应用其余部分配置 `TrustProxies`，并确保应用服务器仅能通过负载均衡器访问，否则客户端可以直接连接服务器并在请求头中伪造任意地址。
- 将所有服务器、负载均衡器以及 NAT 网关的地址列入 `shieldon.edge.never_block` 和 IP 白名单中，以免它们被误封或推送至边缘防火墙。

## 不使用 Laravel

纯 PHP 站点遵循相同的原则：

- 通过 PDO 存储（`PdoRuleRepository`、`PdoLogRepository`、`PdoSettingsRepository`、`PdoEdgeStateRepository`）将规则、日志、设置和边缘同步状态保存在同一个数据库中。
- 将计数器保存在所有服务器共享的存储中：可使用基于同一数据库的 `PdoCounterStore`（支持原子操作），或基于共享 PSR-16 缓存（如 Redis）的 `SimpleCacheCounterStore`（采用先读后写方式，并发竞争时可能丢失个别计数）。如前所述，APCu 或文件等单机缓存会在每台服务器上各自计数。
- 为每台服务器上的 `ImageCaptcha`、`ProofOfWorkCaptcha` 或 `SliderCaptcha` 配置相同的密钥。
- 通过 cron 在一台服务器上运行 `EdgeSync` 和 `PruneExpired`，或者自行加锁控制。
- `EdgeRanges::load($edge, $directory)` 从本地磁盘读取文件：请在每台服务器上刷新它们（`EdgeRanges::write()`），或将目录置于共享存储中。你也可以通过 `EdgeRanges::toArray()` 和 `fromArray()` 将刷新后的网段保存在自己的存储中。

## 另请参阅

- [安装](installation.md)。
- [不使用 Laravel](without-laravel.md)。
