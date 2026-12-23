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
  <strong>繁體中文</strong> ·
  <a href="README.zh-cn.md">简体中文</a> ·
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

專為 PHP 打造的網頁應用程式防火牆，並提供一流的 Laravel 整合。

Shieldon 會在您的應用程式處理之前檢查每一筆請求。它能拒絕您不希望存取的 IP 位址與爬蟲、透過 DNS 驗證搜尋引擎身分、統計每位用戶端的瀏覽速度與異常行為，並對看似腳本程式的訪客顯示驗證碼。通過驗證的訪客可以繼續瀏覽；持續高頻攻擊的腳本則會被永久封鎖。內建的管理面板會顯示被攔截的紀錄，並讓您無需重新部署即可調整規則與限制。

核心判斷邏輯採用純 PHP 撰寫（`Shieldon\Core`），不依賴任何框架，因此也能在 WordPress 或任何 PHP 應用程式中執行。Laravel 整合套件（`Shieldon\Laravel`）則額外提供中介軟體、組態設定、資料庫遷移、Artisan 指令、事件、通知、佇列日誌記錄與管理面板。

![Shieldon 管理面板儀表板：過去 7 天內被拒絕、需要驗證及排隊的請求、每日攔截請求數、啟用中的規則與設定。](../docs/images/panel-dashboard.png)

## 防禦機制

![Shieldon 防禦層架構：請求先經過邊緣封鎖名單（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）丟棄已被封鎖的用戶端，接著可選配執行 fail2ban 的伺服器防禦層，再進入 PHP 應用程式的防火牆中介軟體與檢查管線，回傳允許、拒絕 403、驗證碼驗證或排隊 503；會過期的暫時封鎖留在應用程式內，而永久封鎖（透過升級機制，預設關閉）與手動封鎖則會推送至邊緣防護並寫入日誌供 fail2ban 讀取。](../docs/images/layers.svg)

每一筆請求都會在您的應用程式內依序通過由多個階段組成的檢查管線。規則依據請求外觀進行判斷，過濾器則依據用戶端行為進行判斷。可疑的用戶端會收到驗證碼與暫時封鎖；持續違規者將遭到永久封鎖，而永久封鎖名單會推送至您的邊緣防火牆，讓用戶端在抵達伺服器前即被攔截。若您在沒有前端邊緣防護的單台伺服器上執行，可改用 [fail2ban](https://terrylinooo.github.io/shieldon/zh-tw/3.x/fail2ban.html) 直接在伺服器自身的防火牆層進行阻擋。詳情請參閱[運作原理](https://terrylinooo.github.io/shieldon/zh-tw/3.x/how-it-works.html)。

## 功能特色

- **[規則](https://terrylinooo.github.io/shieldon/zh-tw/3.x/how-it-works.html)**：IP 允許與拒絕名單、已儲存的封鎖紀錄、User-Agent、標頭與反向 DNS。
- **[受信任的爬蟲](https://terrylinooo.github.io/shieldon/zh-tw/3.x/how-it-works.html)**：透過 DNS 驗證 Google、Bing 等搜尋引擎爬蟲；冒充者將一律拒絕。
- **[行為過濾器](https://terrylinooo.github.io/shieldon/zh-tw/3.x/how-it-works.html)**：請求頻率限制、JavaScript Cookie 驗證、Referer 檢查、單一用戶端工作階段數量與線上訪客人數管制。
- **[驗證碼](https://terrylinooo.github.io/shieldon/zh-tw/3.x/captcha.html)**：無需第三方服務的圖形驗證碼、工作量證明（Proof of Work）或滑塊拼圖，亦支援 reCAPTCHA 與 Turnstile。
- **[蜜罐陷阱](https://terrylinooo.github.io/shieldon/zh-tw/3.x/honeypot.html)**：隱藏於 JavaScript 中的誘餌網址，可自動封鎖前來請求的掃描器。
- **[掃描探測](https://terrylinooo.github.io/shieldon/zh-tw/3.x/scanner-probes.html)**：攔截對 `/.env`、`/wp-login.php` 等常見掃描路徑的請求，並封鎖持續嘗試探測的掃描器。
- **[規則元件](https://terrylinooo.github.io/shieldon/zh-tw/3.x/rule-components.html)**：可在管理面板中重新排序、開關各個防禦階段，並建立自訂規則。
- **[邊緣防火牆](https://terrylinooo.github.io/shieldon/zh-tw/3.x/edge-firewalls.html)**：將永久封鎖名單推送至 Cloudflare、AWS WAF、Google Cloud Armor 或 Azure WAF。
- **[警報通知](https://terrylinooo.github.io/shieldon/zh-tw/3.x/alerts.html)**：支援電子郵件、Slack、Discord 與 Telegram 通知，並具備防洗版保護機制。
- **[管理面板](https://terrylinooo.github.io/shieldon/zh-tw/3.x/admin-panel.html)**：包含儀表板、規則、日誌、設定、稽核日誌與系統健康檢查，並支援[帳號、角色權限與雙重驗證](https://terrylinooo.github.io/shieldon/zh-tw/3.x/panel-accounts.html)。
- **[REST API](https://terrylinooo.github.io/shieldon/zh-tw/3.x/api.html) 與 [MCP 伺服器](https://terrylinooo.github.io/shieldon/zh-tw/3.x/mcp.html)**：腳本與 AI 代理可透過 API 金鑰進行操作，並為代理提供審核機制與嚴格的操作限制。
- **[多伺服器部署](https://terrylinooo.github.io/shieldon/zh-tw/3.x/several-servers.html)**：共用儲存區與單一排程同步，不依賴單機狀態。
- **[不使用 Laravel](https://terrylinooo.github.io/shieldon/zh-tw/3.x/without-laravel.html)**：在純 PHP 或 WordPress 環境中使用相同的防火牆核心。

## 系統需求

- PHP 8.2 或更新版本。
- Laravel 整合需搭配 Laravel 12 或 13（Laravel 13 需要 PHP 8.3）。
- 資料庫（MySQL、MariaDB、PostgreSQL 或 SQLite）以及所有 Worker 共用的快取儲存區以記錄計數器（Redis、Memcached 或資料庫；單台伺服器亦可使用檔案快取）。
- 預設的圖形驗證碼需要 PHP GD 擴充套件。

詳細需求請參閱[安裝指南](https://terrylinooo.github.io/shieldon/zh-tw/3.x/installation.html)。

## 快速開始

安裝套件、發佈相關檔案並建立資料表：

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

請務必在啟用中介軟體前先執行資料庫遷移：防火牆在每筆請求時都會讀取資料表，若資料表不存在將會以安全失敗（fail-closed）模式運作。接著在 `bootstrap/app.php` 中將中介軟體附加到 `web` 群組以保護整個網站：

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

若您的網站位於 CDN 或負載平衡器後方，請先告知 Shieldon（針對 Cloudflare 等邊緣服務設定 `SHIELDON_TRUSTED_PROXY_PRESET`，針對負載平衡器則設定 Laravel 的 `TrustProxies`），否則所有訪客都會被視為代理伺服器的位址，進而導致代理伺服器本身遭到封鎖；請參閱[安裝指南](https://terrylinooo.github.io/shieldon/zh-tw/3.x/installation.html)。

由於被攔截的請求是透過佇列工作記錄的，請執行一個佇列 Worker：

```bash
php artisan queue:work
```

並在 `routes/console.php` 中排程定期清理任務：

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

建立第一個管理面板帳號、檢查系統設定，然後前往 `/shieldon/login` 登入：

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[安裝指南](https://terrylinooo.github.io/shieldon/zh-tw/3.x/installation.html)包含每個步驟的完整說明。

## 說明文件

[文件索引](https://terrylinooo.github.io/shieldon/zh-tw/3.x/)介紹了各份文件的內容，並為貢獻者列出設計文件清單。

- **快速開始：** [安裝指南](https://terrylinooo.github.io/shieldon/zh-tw/3.x/installation.html)、[運作原理](https://terrylinooo.github.io/shieldon/zh-tw/3.x/how-it-works.html)、[組態設定](https://terrylinooo.github.io/shieldon/zh-tw/3.x/configuration.html)。
- **防護機制：** [規則元件](https://terrylinooo.github.io/shieldon/zh-tw/3.x/rule-components.html)、[蜜罐陷阱](https://terrylinooo.github.io/shieldon/zh-tw/3.x/honeypot.html)、[掃描探測](https://terrylinooo.github.io/shieldon/zh-tw/3.x/scanner-probes.html)、[封鎖跨站請求](https://terrylinooo.github.io/shieldon/zh-tw/3.x/cross-site-bans.html)、[JavaScript Cookie](https://terrylinooo.github.io/shieldon/zh-tw/3.x/javascript-cookie.html)、[驗證碼驅動程式](https://terrylinooo.github.io/shieldon/zh-tw/3.x/captcha.html)。
- **維運管理：** [警報通知](https://terrylinooo.github.io/shieldon/zh-tw/3.x/alerts.html)、[邊緣防火牆](https://terrylinooo.github.io/shieldon/zh-tw/3.x/edge-firewalls.html)、[搭配 fail2ban 在伺服器層封鎖](https://terrylinooo.github.io/shieldon/zh-tw/3.x/fail2ban.html)、[多伺服器部署](https://terrylinooo.github.io/shieldon/zh-tw/3.x/several-servers.html)、[已知限制](https://terrylinooo.github.io/shieldon/zh-tw/3.x/known-limitations.html)。
- **管理面板與自動化：** [管理面板](https://terrylinooo.github.io/shieldon/zh-tw/3.x/admin-panel.html)、[面板帳號](https://terrylinooo.github.io/shieldon/zh-tw/3.x/panel-accounts.html)、[REST API](https://terrylinooo.github.io/shieldon/zh-tw/3.x/api.html)、[AI 代理與 MCP](https://terrylinooo.github.io/shieldon/zh-tw/3.x/mcp.html)、[Artisan 指令與 Facade](https://terrylinooo.github.io/shieldon/zh-tw/3.x/artisan.html)。
- **Laravel 以外的環境：** [擴充功能](https://terrylinooo.github.io/shieldon/zh-tw/3.x/extending.html)、[不使用 Laravel](https://terrylinooo.github.io/shieldon/zh-tw/3.x/without-laravel.html)。

## 從 2.x 升級

3.0 是全面重寫的版本。[UPGRADE.md](../UPGRADE.md) 列出了變更項目以及如何從 2.x 設定檔進行遷移，您可以從執行 `php artisan shieldon:migrate-config` 開始。[CHANGELOG.md](../CHANGELOG.md) 則記錄了每個版本的更新內容。

## 其他語言版本

Shieldon 的核心也移植到另外三種語言，各自有獨立的套件、通用的 middleware 與說明文件：

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [說明文件](https://terrylinooo.github.io/shieldon.py/zh-tw/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [說明文件](https://terrylinooo.github.io/shieldon.js/zh-tw/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [說明文件](https://terrylinooo.github.io/shieldon.go/zh-tw/) (net/http)

## 作者

由 **Terry Lin** 開發 — [terryl.in](https://terryl.in) · [Blog (繁體中文)](https://terryl.in/zh-tw/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com/zh-tw/)

## 授權條款

MIT
