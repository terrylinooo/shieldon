# 安装

[全部文档](README.md)

本指南介绍如何在 Laravel 应用中安装 Shieldon：包括安装扩展包、创建数据表、配置中间件、获取代理后的客户端地址、运行队列工作进程、配置定时清理任务以及创建首个管理面板账号，并在最后说明安装验证与更新 Shieldon 后的操作。如果不使用 Laravel，请参阅[非 Laravel 环境](without-laravel.md)。

## 环境要求

- PHP 8.2 及以上版本。
- Laravel 12 或 13（Laravel 13 需要 PHP 8.3）。
- 用于存储规则、日志和配置的数据库：MySQL、MariaDB、PostgreSQL 或 SQLite。
- 所有工作进程共享的缓存存储（Redis、Memcached、数据库；单台服务器可使用 file），用于保存计数器。`array` 驱动会在每次请求结束后丢弃所有数据，导致规则永远无法触发。
- GD 扩展（用于默认图片验证码和滑块拼图）；工作量证明（PoW）验证码无需额外扩展；Google reCAPTCHA 和 Cloudflare Turnstile 需要配置各自密钥。请参阅[验证码驱动](captcha.md)。

可选依赖：

- [laravel/mcp](https://github.com/laravel/mcp)（`^1.4`），用于供 AI 代理使用的 [MCP 服务器](mcp.md)。
- openssl 扩展，用于 Google Cloud Armor [边缘防火墙](edge-firewalls.md)（需使用服务账号密钥进行签名认证）。

## 安装扩展包

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` 会发布 `config/shieldon.php` 配置文件以及管理面板构建后的静态资源文件。如果之前已经发布过配置文件，除非传入 `--force`，否则会保留原有配置文件；面板静态资源文件则会始终更新至最新版本。在交互式终端中运行该命令时，还会提示是否立即执行数据库迁移并创建首个管理面板账号。

## 数据库迁移

迁移文件默认不会发布到应用目录中：`php artisan migrate` 会直接从扩展包加载并执行迁移。因此升级 Shieldon 后，只需运行 `php artisan migrate` 即可自动创建新增的数据表和字段。

如需修改迁移文件，请在首次执行 `migrate` 之前发布它们：

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

发布后的迁移文件会替代扩展包自带的迁移文件执行。如果在首次 `migrate` 之后再发布，新生成的文件会带有新的时间戳，从而导致重复建表。将 `shieldon.database.migrations` 设为 `false` 可完全跳过扩展包的迁移，适用于自行管理数据表的应用。

数据表名称在 `shieldon.database.tables` 中配置，而 `shieldon.database.connection`（`SHIELDON_DB_CONNECTION`）可用于指定非默认数据库连接。迁移在执行时会按照当时的配置名称建表；若之后修改了表名，请手动重命名数据表或回滚迁移后重新执行。

> **在启用中间件之前先运行迁移。** 默认检查阶段会在每次请求时读取 Shieldon 的规则表，且每次请求都依赖其配置项。在数据表尚未创建之前，或数据库发生故障期间，经过该中间件的请求都会直接报错失败，而不会未经检查直接放行：防火墙采用“故障关闭”（fail closed）策略。运行 `php artisan shieldon:doctor` 可检查数据表、配置项、检查阶段、计数器存储、验证码驱动和面板状态；管理面板的[系统页面](admin-panel.md)也会执行相同的检查。

## 保护路由

使用 `shieldon` 中间件来保护你的路由。若需全站启用，请在 `bootstrap/app.php` 中将其追加到 `web` 中间件组，并确保位于 session 中间件之后（会话过滤器依赖 session）：

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

也可以仅针对部分路由启用：

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

将其追加到 `web` 中间件组不会影响 `routes/api.php`，当你启用 [JavaScript Cookie](javascript-cookie.md) 时，这正是保证 API 客户端正常工作的做法。Shieldon 中有两个部分会独立于该中间件运行：[蜜罐](honeypot.md)的诱饵路由，以及让[扫描器探测](scanner-probes.md)阶段能够捕获无路由响应路径的全局 `CatchProbes` 中间件。

设置 `SHIELDON_ENABLED=false`（`shieldon.enabled`）可在不移除中间件的情况下关闭防火墙。

## 在 CDN 或负载均衡器之后

在 CDN 或负载均衡器之后，TCP 连接来自代理服务器而非真实访客。在正确配置之前，Shieldon 会将所有访客视为同一个代理地址：所有人共享同一套计数器，高峰期几分钟内就可能向所有人弹出验证码，而一旦触发封禁，整个代理——连同所有访客——都会被封禁。请在启用中间件前完成此项配置：

- **位于边缘网络之后**（Cloudflare、Amazon CloudFront、Google 负载均衡器、Azure Front Door），在 `.env` 中指定预设名称：

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # 或 aws、google、azure
  ```

  配置后，Shieldon 会从对应边缘服务商的请求头中读取客户端地址，且仅当连接来自该服务商公网 IP 段列表时才采信。该预设仅作用于 Shieldon 内部；如果应用其他地方需要通过 `Request::ip()` 获取真实 IP，请同时配置 Laravel 的 `TrustProxies`。请参阅[边缘防火墙](edge-firewalls.md)。
- **位于自建负载均衡器或反向代理之后**，请在 Laravel 的 `TrustProxies` 中配置代理地址；Shieldon 会直接读取 `Request::ip()`。如果前面同时还有一层边缘网络，请参阅[多服务器部署](several-servers.md)。

`php artisan shieldon:doctor` 会检查该预设及其 IP 段数据的更新时间。

## 运行队列工作进程

被拦截请求的日志记录和通知发送均通过队列任务异步执行，绝不会阻塞访客请求，因此请务必运行队列工作进程：

```bash
php artisan queue:work
```

如果使用 `sync` 队列连接，这些工作仍会在当前请求期间同步完成。可通过 `shieldon.logs.queue` 和 `shieldon.notifications.queue` 指定连接与队列名称（`SHIELDON_QUEUE_CONNECTION`、`SHIELDON_QUEUE`）。在遭受攻击期间，每次被拦截的请求都会产生一个队列任务：如果不希望应用中的其他任务排队等待，建议为 Shieldon 单独分配一个队列。

## 安排定时清理任务

在 `routes/console.php` 中调度 `shieldon:prune` 命令，用于清理过期规则、旧日志、旧审计日志记录以及过期的审批请求：

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

当存在多台服务器时，`onOneServer()` 尤为重要；请参阅[多服务器部署](several-servers.md)。

## 创建首个面板账号

首个面板账号角色为 Owner，且只能通过 Artisan 创建（运行 `shieldon:install` 时也会提示创建）：

```bash
php artisan shieldon:admin create admin
```

随后访问 `/shieldon/login` 登录。关于其他账号、角色与权限、双因素认证，或允许应用自身用户登录面板的方式，请参阅[面板账号](panel-accounts.md)。

## 检查配置状态

```bash
php artisan shieldon:doctor
```

doctor 命令会检查数据表、配置项、检查阶段、计数器存储、验证码驱动、告警、边缘防火墙和面板状态，并对仅在单台服务器上有效的设计发出警告。传入 `--edge` 参数还会向各个边缘防火墙查询其当前封禁列表。管理面板的[系统页面](admin-panel.md)同样提供这些检查项。

## 更新 Shieldon（3.x）之后

在执行 `composer update` 之后：

1. 运行 `php artisan migrate` 应用新增的数据表和字段。
2. 重新发布面板构建后的静态资源文件（文件过期时面板也会给出提示）：

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   运行 `php artisan shieldon:install` 也能达到同样效果。
3. 如果开启了路由缓存或配置缓存，请重新生成缓存（`php artisan optimize`）。

如需从 2.x 站点迁移，请参阅 [UPGRADE.md](../../../UPGRADE.md)。

## 延伸阅读

- [工作原理](how-it-works.md)：中间件如何处理每一次请求。
- [配置](configuration.md)：`config/shieldon.php` 各配置段的详细说明。
- [管理面板](admin-panel.md)：管理面板提供的功能与页面。
