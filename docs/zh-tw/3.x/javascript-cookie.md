# JavaScript Cookie

[所有文件](README.md)

`CookieFilter` 用於考驗不執行 JavaScript 的用戶端。本頁說明如何開啟此過濾器、設定 Cookie 的指令碼、哪些請求會夾帶它（AJAX、單頁應用程式、其他主機、API 用戶端），以及此過濾器無法攔截哪些對象。此功能預設為關閉。

## 開啟方式

1. 在 `config/shieldon.php` 的 `stages` 中取消註解 `Filters\CookieFilter::class`（或在管理面板的[規則元件](rule-components.md)頁面中將其開啟）。
2. 將元件放入每個受保護頁面所使用的版面配置 `<head>` 區塊中，並置於 `@vite` 與您自己的指令碼之前：

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   此元件會輸出一段內嵌指令碼，並設定一個有效期限為 30 天的 Cookie：

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

之後瀏覽器在向同一主機發出的每個請求（包括來自該頁面的 `fetch` 與 XHR 呼叫）都會夾帶這個 Cookie，因此能順利通過檢查。未夾帶該 Cookie 的請求會依用戶端個別計算次數：在 `filters.cookie.window` 秒（預設 1 小時）內允許 `filters.cookie.limit` 次（預設 5 次）請求通過，因為初次造訪時尚未取得 Cookie；下一次請求則會觸發驗證，且該用戶端會像其他被要求驗證的訪客一樣受到暫時封鎖。

## AJAX 與 API

真正重要的是用戶端是否有執行該指令碼，而非請求是否為 AJAX：

| 請求類型 | 是否夾帶 Cookie？ |
|---|---|
| 來自有輸出該指令碼之頁面的 `fetch` / XHR / Inertia / Livewire | 是，僅限同一主機。 |
| 在同一主機上、HTML 非由 Laravel 渲染的單頁應用程式 | 僅在該應用程式自行設定 Cookie 時才有（見下方說明）。 |
| 位於其他主機的前端（例如 `app.example.com` 呼叫 `api.example.com`） | 否：Cookie 僅針對頁面所在主機設定。 |
| curl、行動應用程式、Webhook、其他伺服器、API 用戶端 | 否。 |

未夾帶 Cookie 的用戶端在超過 `limit` 次請求後會觸發驗證；要求回傳 JSON 的用戶端會收到 403 `{"message", "action": "challenge"}`，而 API 用戶端無法完成這種驗證。因此請將這類用戶端使用的路由排除在 `shieldon` 中介層之外：將中介層附加到 `web` 群組時，`routes/api.php` 本來就不會經過它。由於各個階段會套用到所有執行該中介層的路由，因此無法僅針對部分路由關閉此過濾器。

## 非由 Blade 渲染的前端

並非由 Blade 渲染的前端可以在發出第一個請求之前，自行使用 `filters.cookie.name` 與 `.value` 的名稱和值來設定相同的 Cookie：

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## 無法攔截的對象

此 Cookie 不包含任何機密資訊，且因為由 JavaScript 寫入而無法設為 `HttpOnly`。手動設定該 Cookie 的機器人就能通過檢查：此過濾器僅用於篩除完全不執行指令碼的用戶端，而頻率過濾器仍會對所有請求進行計數。

在不使用 Laravel 的環境下，請改用 `$cookieFilter->script($nonce)` 來輸出指令碼，取代 Blade 元件。

## 延伸閱讀

- [運作原理](how-it-works.md)：其他過濾器說明。
- [驗證碼驅動程式](captcha.md)：被要求驗證的用戶端會看到的畫面。
