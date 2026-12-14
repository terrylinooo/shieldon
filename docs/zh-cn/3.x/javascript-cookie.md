# JavaScript Cookie

[全部文档](README.md)

`CookieFilter` 用于对不运行 JavaScript 的客户端发起质询。本页介绍如何启用该过滤器、设置 Cookie 的脚本、哪些请求会携带该 Cookie（AJAX、单页应用、其他主机、API 客户端）以及该过滤器无法阻止的情况。该过滤器默认处于关闭状态。

## 启用方式

1. 在 `config/shieldon.php` 的 `stages` 中取消 `Filters\CookieFilter::class` 的注释（或在控制面板的[规则组件](rule-components.md)页面将其开启）。
2. 将组件放入所有受保护页面使用的布局的 `<head>` 中，放在 `@vite` 和你自己的脚本之前：

   ```blade
   <x-shieldon::cookie-script />
   {{-- 带 Content-Security-Policy nonce 的写法： --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   它会输出一段内联脚本，用于设置有效期为 30 天的 Cookie：

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

随后浏览器在向同一主机发送的每个请求（包括页面发起的 `fetch` 和 XHR 调用）中都会携带该 Cookie，因此这些请求都能通过。未携带该 Cookie 的请求会按客户端进行计数：由于首次访问时还没有 Cookie，因此在 `filters.cookie.window` 秒（1 小时）内允许 `filters.cookie.limit` 次（5 次）无 Cookie 请求通过；再有下一次请求就会触发质询，且客户端会像其他被质询的访客一样被临时封禁。

## AJAX 与 API

关键在于客户端是否运行了脚本，而不在于请求是否为 AJAX：

| 请求 | 是否携带 Cookie？ |
|---|---|
| 来自已输出该脚本的页面的 `fetch` / XHR / Inertia / Livewire 请求 | 是，在同一主机下会携带。 |
| 同一主机下、HTML 并非由 Laravel 渲染的单页应用 | 仅当应用自行设置该 Cookie 时携带（见下文）。 |
| 位于另一主机上的前端（`app.example.com` 调用 `api.example.com`） | 否：该 Cookie 仅针对页面所在主机设置。 |
| curl、移动应用、Webhook、其他服务器、API 客户端 | 否。 |

未携带 Cookie 的客户端在超过 `limit` 次请求后会受到质询；如果请求要求返回 JSON，则会收到 403 `{"message", "action": "challenge"}`，而 API 客户端无法完成此类质询。因此请将面向这类客户端的路由排除在 `shieldon` 中间件之外：将该中间件仅追加到 `web` 路由组默认就会排除 `routes/api.php`。所有阶段会作用于该中间件运行的每一条路由，无法仅针对部分路由关闭该过滤器。

## 非 Blade 渲染的前端

对于非 Blade 渲染的前端，应在首次请求之前自行设置相同的 Cookie，名称和值分别对应 `filters.cookie.name` 和 `filters.cookie.value`：

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## 它无法阻止什么

由于该 Cookie 由 JavaScript 写入，因此不包含任何密钥，也无法设为 `HttpOnly`。手动设置该 Cookie 的机器人仍可通过检查：该过滤器只能筛选掉完全不运行脚本的客户端，而频率过滤器仍会对所有客户端进行计数。

如果不使用 Laravel，请直接输出 `$cookieFilter->script($nonce)` 来替代 Blade 组件。

## 另请参阅

- [工作原理](how-it-works.md)：其他过滤器。
- [验证码驱动](captcha.md)：被质询的客户端会看到什么。
