<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <strong>简体中文</strong> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

适用于 PHP 的 Web 应用防火墙，提供一流的 Laravel 集成。

Shieldon 会在您的应用程序处理之前检查每一个请求。它会拦截您不希望访问的 IP 地址和爬虫，通过 DNS 验证搜索引擎身份，统计每个客户端的访问速率与异常浏览行为，并向疑似脚本的访问者展示验证码。通过验证的正常访客可继续浏览；持续高频攻击的脚本则可被永久封禁。内置管理面板会直观展示拦截记录，并支持您在不重新部署代码的情况下动态调整规则与阈值。

核心决策逻辑采用纯 PHP 编写（`Shieldon\Core`），无任何框架依赖，因此同样适用于 WordPress 或任意 PHP 应用。针对 Laravel（`Shieldon\Laravel`），则提供中间件、配置文件、数据库迁移、Artisan 命令、事件、通知、队列日志以及管理面板等开箱即用的支持。

![Shieldon 管理面板仪表盘：展示过去 7 天被拒绝、质询和排队的请求数量、每日拦截请求趋势、当前启用的规则以及系统配置情况。](../docs/images/panel-dashboard.png)

## 防御机制

![Shieldon 防御层级：请求首先经过边缘封禁列表（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）以丢弃已被封禁的客户端，随后经过可选的服务器层 fail2ban，再进入 PHP 应用的防火墙中间件与检测管道，返回放行、拒绝 403、验证码质询或排队 503；会过期的临时封禁保留在应用内部，而永久封禁（通过升级触发，默认关闭）和手动封禁则会推送至边缘防火墙并写入日志供 fail2ban 读取。](../docs/images/layers.svg)

每个请求都会在您的应用中依次经过多阶段检测管道。规则依据请求本身的特征作出判断，而过滤器则根据客户端的行为模式进行评估。可疑客户端会收到验证码质询与临时封禁；持续触发规则的客户端将被永久封禁，且永久封禁记录会被推送到您的边缘防火墙，从而在流量到达服务器之前将其直接丢弃。若在前端没有部署边缘防护的单台服务器上运行，也可以改用 [fail2ban](https://terrylinooo.github.io/shieldon/zh-cn/3.x/fail2ban.html) 在服务器自身的防火墙层将其拦截。详见[工作原理](https://terrylinooo.github.io/shieldon/zh-cn/3.x/how-it-works.html)。

## 核心特性

- **[规则](https://terrylinooo.github.io/shieldon/zh-cn/3.x/how-it-works.html)**：IP 白名单与黑名单、持久化封禁记录、User-Agent、请求头以及反向 DNS 检查。
- **[可信爬虫](https://terrylinooo.github.io/shieldon/zh-cn/3.x/how-it-works.html)**：通过 DNS 验证 Google、Bing 等搜索引擎爬虫，直接拒绝伪造爬虫。
- **[行为过滤器](https://terrylinooo.github.io/shieldon/zh-cn/3.x/how-it-works.html)**：请求频率、JavaScript Cookie、Referer 来源、单客户端会话数及在线访客数控制。
- **[验证码](https://terrylinooo.github.io/shieldon/zh-cn/3.x/captcha.html)**：无需第三方服务的图片验证码、工作量证明（PoW）或滑块拼图，亦支持 reCAPTCHA 与 Turnstile。
- **[蜜罐](https://terrylinooo.github.io/shieldon/zh-cn/3.x/honeypot.html)**：在 JavaScript 中嵌入诱饵 URL，自动封禁访问这些地址的扫描器。
- **[扫描器探测](https://terrylinooo.github.io/shieldon/zh-cn/3.x/scanner-probes.html)**：拦截扫描器常试探的 `/.env`、`/wp-login.php` 等敏感路径，持续尝试的扫描器将被封禁。
- **[规则组件](https://terrylinooo.github.io/shieldon/zh-cn/3.x/rule-components.html)**：可在管理面板中调整各检测阶段的顺序、开关状态，并自定义规则。
- **[边缘防火墙](https://terrylinooo.github.io/shieldon/zh-cn/3.x/edge-firewalls.html)**：将永久封禁推送至 Cloudflare、AWS WAF、Google Cloud Armor 或 Azure WAF。
- **[告警通知](https://terrylinooo.github.io/shieldon/zh-cn/3.x/alerts.html)**：支持邮件、Slack、Discord 与 Telegram 通知，并内置防洪泛保护。
- **[管理面板](https://terrylinooo.github.io/shieldon/zh-cn/3.x/admin-panel.html)**：包含仪表盘、规则管理、日志、系统设置、审计日志与健康检查，并支持[账号、角色与双因素认证](https://terrylinooo.github.io/shieldon/zh-cn/3.x/panel-accounts.html)。
- **[REST API](https://terrylinooo.github.io/shieldon/zh-cn/3.x/api.html)** 与 **[MCP 服务器](https://terrylinooo.github.io/shieldon/zh-cn/3.x/mcp.html)**：脚本与 AI 智能体可通过 API 密钥协同操作，并针对智能体提供审批机制与硬性限制。
- **[多服务器部署](https://terrylinooo.github.io/shieldon/zh-cn/3.x/several-servers.html)**：共享存储后端，单节点定时同步，无单机局部状态。
- **[脱离 Laravel 使用](https://terrylinooo.github.io/shieldon/zh-cn/3.x/without-laravel.html)**：可在纯 PHP 或 WordPress 中使用相同的防火墙能力。

## 环境要求

- PHP 8.2 或更高版本。
- 如使用 Laravel 集成，需 Laravel 12 或 13（Laravel 13 需要 PHP 8.3）。
- 一个数据库（MySQL、MariaDB、PostgreSQL 或 SQLite）以及供所有工作进程共享计数器的缓存存储（Redis、Memcached 或数据库；单台服务器可使用文件存储）。
- 使用默认图片验证码需要安装 GD 扩展。

详细信息请参阅[安装文档](https://terrylinooo.github.io/shieldon/zh-cn/3.x/installation.html)。

## 快速开始

安装扩展包、发布文件并创建数据表：

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

请务必在启用中间件之前执行数据库迁移：防火墙会在每次请求时读取其数据表，若表不存在将采用故障关闭（fail-closed）策略。随后，在 `bootstrap/app.php` 中将中间件追加到 `web` 中间件组，即可保护全站路由：

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

若应用部署在 CDN 或负载均衡器之后，请先告知 Shieldon（针对 Cloudflare 等边缘节点配置 `SHIELDON_TRUSTED_PROXY_PRESET`，针对负载均衡器配置 Laravel 的 `TrustProxies`），否则所有访客都会显示为代理服务器地址，导致代理本身被误封；详见[安装文档](https://terrylinooo.github.io/shieldon/zh-cn/3.x/installation.html)。

启动队列工作进程，因为被拦截的请求会通过队列任务异步记录日志：

```bash
php artisan queue:work
```

并在 `routes/console.php` 中配置定时清理任务：

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

创建首个管理面板账号、检查环境配置，然后访问 `/shieldon/login` 登录：

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

每一步的完整说明请参阅[安装文档](https://terrylinooo.github.io/shieldon/zh-cn/3.x/installation.html)。

## 文档

[文档索引](https://terrylinooo.github.io/shieldon/zh-cn/3.x/)介绍了各篇文档的内容，并列出了供贡献者参考的设计文档。

- **快速开始：** [安装](https://terrylinooo.github.io/shieldon/zh-cn/3.x/installation.html)、[工作原理](https://terrylinooo.github.io/shieldon/zh-cn/3.x/how-it-works.html)、[配置](https://terrylinooo.github.io/shieldon/zh-cn/3.x/configuration.html)。
- **防护功能：** [规则组件](https://terrylinooo.github.io/shieldon/zh-cn/3.x/rule-components.html)、[蜜罐](https://terrylinooo.github.io/shieldon/zh-cn/3.x/honeypot.html)、[扫描器探测](https://terrylinooo.github.io/shieldon/zh-cn/3.x/scanner-probes.html)、[封禁面向其他站点的请求](https://terrylinooo.github.io/shieldon/zh-cn/3.x/cross-site-bans.html)、[JavaScript Cookie](https://terrylinooo.github.io/shieldon/zh-cn/3.x/javascript-cookie.html)、[验证码驱动](https://terrylinooo.github.io/shieldon/zh-cn/3.x/captcha.html)。
- **运维部署：** [告警通知](https://terrylinooo.github.io/shieldon/zh-cn/3.x/alerts.html)、[边缘防火墙](https://terrylinooo.github.io/shieldon/zh-cn/3.x/edge-firewalls.html)、[使用 fail2ban 在服务器端封禁](https://terrylinooo.github.io/shieldon/zh-cn/3.x/fail2ban.html)、[在多台服务器上运行](https://terrylinooo.github.io/shieldon/zh-cn/3.x/several-servers.html)、[已知限制](https://terrylinooo.github.io/shieldon/zh-cn/3.x/known-limitations.html)。
- **管理面板与自动化：** [管理面板](https://terrylinooo.github.io/shieldon/zh-cn/3.x/admin-panel.html)、[面板账号](https://terrylinooo.github.io/shieldon/zh-cn/3.x/panel-accounts.html)、[REST API](https://terrylinooo.github.io/shieldon/zh-cn/3.x/api.html)、[AI 智能体与 MCP](https://terrylinooo.github.io/shieldon/zh-cn/3.x/mcp.html)、[Artisan 命令与门面](https://terrylinooo.github.io/shieldon/zh-cn/3.x/artisan.html)。
- **Laravel 之外：** [扩展开发](https://terrylinooo.github.io/shieldon/zh-cn/3.x/extending.html)、[脱离 Laravel 使用](https://terrylinooo.github.io/shieldon/zh-cn/3.x/without-laravel.html)。

## 从 2.x 升级

3.0 为全新重写版本。[UPGRADE.md](../UPGRADE.md) 列出了具体变更及迁移 2.x 配置的方法（可从运行 `php artisan shieldon:migrate-config` 开始）。[CHANGELOG.md](../CHANGELOG.md) 记录了各版本的详细变更。

## 其他语言版本

Shieldon 的核心也移植到了另外三种语言，各自有独立的包、通用的 middleware 和文档：

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [文档](https://terrylinooo.github.io/shieldon.py/zh-cn/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [文档](https://terrylinooo.github.io/shieldon.js/zh-cn/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [文档](https://terrylinooo.github.io/shieldon.go/zh-cn/) (net/http)

## 作者

由 **Terry Lin** 创建 — [terryl.in](https://terryl.in) · [Blog (简体中文)](https://terryl.in/zh-cn/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## 许可证

MIT
