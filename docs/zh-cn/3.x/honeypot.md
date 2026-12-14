# 蜜罐

[全部文档](README.md)

漏洞扫描器通常会从网站脚本中提取 API 接口并逐一试探。蜜罐功能正是为它们准备的“陷阱”：在构建生成的 JavaScript 中埋入看似支付、订单或账号操作接口的诱饵 URL，正常用户绝不会访问这些地址。本页介绍诱饵被请求时的处理流程、哪些命中不会触发封禁、如何借助 Vite 插件部署陷阱，以及如何确保持续生效。如在 Laravel 之外使用，请参阅[非 Laravel 环境](without-laravel.md)。

![蜜罐工作原理：shieldon:honeypot generate 将诱饵路径写入 shieldon-honeypot.json；Vite 插件将诱饵代码分散注入构建后的 JavaScript 分块中；请求诱饵的扫描器会被拒绝并封禁，而默认情况下浏览器发起的跨站请求会被拒绝并记录日志，但不会封禁。](../../images/honeypot.svg)

## 诱饵触发后的处理

任何对诱饵路径的请求（无论使用何种 HTTP 方法）都会被拒绝，且请求源地址会被封禁 `honeypot.ban_seconds` 秒（默认为一天；设为 `0` 或 `null` 表示永久封禁，同时会推送至[边缘防火墙](edge-firewalls.md)；带过期时间的封禁则保留在应用层）。该拦截会以 `honeypot` 为原因记入日志，并触发名为 `honeypot_ban` 的[告警通知](alerts.md)。封禁时长可在[规则组件](rule-components.md)页面的对应阶段卡片中实时修改。

## 不触发封禁的命中

部分命中只会拒绝请求而不会封禁地址，以防止他人恶意利用蜜罐陷害你的正常访客：

- 非本站脚本发起的浏览器请求：仅当请求头同时满足 `Sec-Fetch-Site` 为 `same-origin`（或 `none`）、`Sec-Fetch-Dest` 为 `empty`、`Sec-Fetch-Mode` 为 `cors`（或 `same-origin`）且不包含 `Sec-Purpose` 时，才会执行封禁。其他站点页面中指向诱饵的 `<img>` 标签、指向诱饵的普通链接，以及用户发布内容中的 `<a ping>` 或 `<link rel=prefetch>` 都不会导致任何人被封禁。对于完全不发送这些请求头的客户端（扫描器、脚本、命令行工具），除非其携带了 `Sec-Purpose`（预取或预渲染），否则一律封禁。

  请求头由客户端自行声明：如果扫描器在每次请求中都带上 `Sec-Fetch-Site: cross-site`，便可以避开封禁。它的每次诱饵请求依然会被拒绝并记入日志，但该地址不会在全站范围内被封禁。如果仍希望封禁此类请求，可开启 `honeypot.ban_cross_site`（即面板中的 *Ban requests made for other sites*，默认关闭）：开启后，只要请求包含 `Sec-Fetch-Site: cross-site` 或 `same-site`，无论其他请求头如何都会直接封禁。这样做的代价正是默认设置所防范的攻击：访客打开的任意第三方网页只要在 `<img>` 中嵌入一个诱饵路径，就能让该访客遭到封禁。诱饵路径隐藏在你的脚本中，攻击网页必须先解析你的前端资源包才能找到；请参阅[封禁跨站发起的请求](cross-site-bans.md)。
- 内网地址（回环地址、私有网段、CGNAT）。在未加入 `TrustProxies` 信任列表的代理之后，所有客户端看起来都像是代理服务器自身；若封禁它，会导致所有用户被封。请先正确配置可信代理；如果配置了信任所有地址，`shieldon:doctor` 会发出警告，因为一旦服务器可绕过代理直接访问，伪造 `X-Forwarded-For` 就可能导致任意地址被封禁。

## 配置步骤

1. 生成诱饵文件并随应用代码一同提交：

   ```bash
   php artisan shieldon:honeypot generate            # 生成 12 个诱饵，使用 shieldon.honeypot 中的关键词
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   该命令会生成 `shieldon-honeypot.json`（由 `shieldon.honeypot.file`、`SHIELDON_HONEYPOT_FILE` 指定），内容包含类似 `/api/v2/payments/paypal/capture/8f3a1c` 或 `/billing/invoices/2210984/pdf` 的路径。已有应用路由、管理面板或验证码表单所使用的路径绝不会被生成。默认数量与关键词由 `shieldon.honeypot.count` 和 `shieldon.honeypot.keywords` 控制。

2. 添加 Vite 插件，使其在打包构建时自动读取该文件：

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   插件会在代码压缩完成之后，将包含这些诱饵路径的代码片段（如接口映射表、路由表、请求辅助函数等）插入到第一个、中间一个以及最后一个 JavaScript 分块的开头、中间和末尾。这些代码永远不会被调用：既不会执行任何逻辑，也不会发起任何请求。Source map 依然保持准确；CSS 及其他非 JS 文件不会被修改，服务端渲染（SSR）产物也不受影响。请将该插件排在用于计算文件哈希或生成资源清单的插件（如子资源完整性 SRI、PWA 预缓存清单）之前，以确保它们处理的是最终代码。该插件在 `vite dev` 下不生效，且无需安装额外的 npm 包。

   | 选项 | 说明 |
   |---|---|
   | `file` | 诱饵文件路径，相对于 Vite 配置文件所在目录（默认 `shieldon-honeypot.json`）。 |
   | `base` | 当应用部署在子目录时（如 `'/shop'`），自动拼接在每个诱饵路径之前。 |
   | `positions` | 代码插入到分块中的位置（`['start', 'middle', 'end']`）。 |
   | `chunks` | 用于筛选要注入的目标分块。 |
   | `missing` | 找不到诱饵文件时的处理方式：`'warn'`（默认）、`'error'` 或 `'ignore'`。 |
   | `enabled` | 设为 `false` 可关闭插件。 |

3. 连同诱饵文件一起部署上线。服务提供者会将每个诱饵路径接入防火墙，因此即使 `shieldon` 中间件仅运行在 `web` 路由组中，诱饵依然能够被捕获。生产环境请运行 `php artisan route:cache`：若未开启路由缓存，每次请求都需要读取诱饵文件并注册其路由（doctor 命令会对此发出警告）。更新诱饵文件后请重新缓存路由；在 Octane 环境下请重启工作进程。在[多服务器部署](several-servers.md)中，诱饵文件应像业务代码一样随每次发布一起部署。

### 不使用 Vite 时

`php artisan shieldon:honeypot list --json` 会以 JSON 数组形式输出所有诱饵路径，便于你的构建脚本自行将其嵌入前端代码中——只要看起来像是供脚本使用的接口字符串，扫描器解析时就会信以为真。诱饵文件本身是纯 JSON 格式，你也可以手动编辑路径（如果文件无法正常解析，`shieldon:doctor` 会提示）。

### Ziggy 与 Wayfinder

诱饵路由没有命名，因此 Ziggy 的 `@routes` 和 Wayfinder 的命名路由清单绝不会在页面中暴露它们；它们使用路由默认值 `_shieldon_trap` 进行标记。如果你使用了自定义工具列出所有路由路径，请排除带有该默认值的路由。Wayfinder 还会为每个控制器生成 action 文件，其中 `HoneypotController` 对应的文件会以极具暗示性的名称列出诱饵路径：切勿导入该文件（也不要导入整个 `Shieldon` 命名空间的 barrel 导出文件），或在运行 `php artisan wayfinder:generate` 后删除 `resources/js/actions/Shieldon` 目录。

## 管理诱饵

`shieldon:honeypot list` 可查看当前所有诱饵；`shieldon:honeypot check` 会在应用后续新增路由占用了某个诱饵路径时报错；`shieldon:doctor` 会显示当前诱饵数量，或提示蜜罐尚未配置。如需轮换诱饵，请运行 `generate --force`，重新构建前端并同时部署后端与前端产物。该阶段会在下一次请求时自动读取新建或修改后的诱饵文件，但如果启用了路由缓存，诱饵路由仍会沿用缓存内容，直到你重新运行 `php artisan route:cache`（Octane 下同样需要重启工作进程）。

Laravel 路由匹配区分大小写，因此当诱饵路径为 `/api/v2/...` 时，访问 `/API/V2/...` 只有在 `shieldon` 中间件作用于所有请求的情况下才能到达防火墙；否则会像其他未知路径一样返回 404。即使该阶段处于关闭状态，诱饵路由依然会注册，并直接返回 404。

## 在检查顺序中的位置

`HoneypotRule` 位于 `shieldon.stages` 中且默认开启；如果没有诱饵文件，它每次请求除了执行一次 `stat()` 检查外不会做任何事。请务必遵循默认配置，将其放在 IP 规则、已存储规则和可信爬虫之后（否则[顺序检查](rule-components.md)会发出警告）：这样可以确保白名单地址以及会渲染脚本并可能抓取其中 URL 的可信爬虫跳过蜜罐检查。

如果某客户端声称自己是可信爬虫，但可信爬虫阶段未能完成验证（例如查询预算耗尽或 DNS 故障），其最多只会被封禁 10 分钟；若可信爬虫阶段被关闭、排在蜜罐之后，或 `deny_impostors` 设为 `false`，则不会校验其爬虫身份，而是按普通客户端一样封禁。已经被临时封禁的访客在访问诱饵时同样会像访问其他页面一样收到验证码页面：因为封禁规则的判断位于临时封禁校验之后。在对站点运行监控或安全扫描之前，请先将你自己的监控与扫描器地址加入允许列表。

## 延伸阅读

- [扫描器探测](scanner-probes.md)：另一个针对正常访客绝不会访问的路径执行封禁的阶段。
- [封禁跨站发起的请求](cross-site-bans.md)。
- [Artisan 命令与 Facade](artisan.md)：`shieldon:honeypot`。
