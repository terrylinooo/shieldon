# 安裝

[所有文件](README.md)

本指南說明如何在 Laravel 應用程式中安裝 Shieldon：包含套件安裝、資料表、中介層（middleware）、Proxy 後方的用戶端位址設定、佇列背景處理程式（queue worker）、排程清理，以及第一個管理面板帳號。最後並提供檢查項目與更新 Shieldon 後的處理步驟。若是不使用 Laravel 的網站，請參閱[不使用 Laravel](without-laravel.md)。

## 系統需求

- PHP 8.2 或更新版本。
- Laravel 12 或 13（Laravel 13 需要 PHP 8.3）。
- 用於儲存規則、日誌與設定的資料庫：MySQL、MariaDB、PostgreSQL 或 SQLite。
- 所有 worker 共用的快取儲存（Redis、Memcached、資料庫；單一伺服器可使用檔案快取）以存放計數器。`array` 驅動程式會在每次請求結束後清除所有資料，導致任何規則都無法觸發。
- GD 擴充套件：預設的圖片驗證碼與滑塊拼圖驗證需要此套件；工作量證明（proof-of-work）驗證碼不需要任何擴充；Google reCAPTCHA 與 Cloudflare Turnstile 則需要各自的金鑰。詳見[驗證碼驅動程式](captcha.md)。

選用項目：

- [laravel/mcp](https://github.com/laravel/mcp)（`^1.4`）：供 AI 代理使用的 [MCP 伺服器](mcp.md)需要此套件。
- OpenSSL 擴充套件：Google Cloud Armor [邊緣防火牆](edge-firewalls.md)需要此套件，以使用服務帳號金鑰進行簽章驗證。

## 安裝套件

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` 會發布 `config/shieldon.php` 以及管理面板已建置的前端檔案。除非傳入 `--force`，否則它會保留先前已發布的設定檔；管理面板的靜態檔案則一律會更新至最新版本。在終端機中執行時，它會詢問是否要執行資料庫遷移並建立第一個管理面板帳號。

## 資料庫遷移（Migrations）

資料庫遷移檔預設不會被發布：`php artisan migrate` 會直接從套件中執行它們，因此在升級 Shieldon 之後，只需執行 `php artisan migrate` 即可套用新增的資料表與欄位。

若需要修改遷移檔，請在首次執行 `migrate` 之前先將它們發布出來：

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

每一份發布出來的遷移檔都會取代套件內建的版本來執行。如果在首次 `migrate` 之後才發布，檔案會帶有新的時間戳記，導致嘗試重複建立相同的資料表。若應用程式自行管理資料表，可將 `shieldon.database.migrations` 設為 `false`，完全略過套件的遷移程序。

資料表名稱設定於 `shieldon.database.tables`，而 `shieldon.database.connection`（`SHIELDON_DB_CONNECTION`）則可指定非預設的資料庫連線。遷移會依執行當時設定的名稱建立資料表：若之後更改了資料表名稱，請手動重新命名資料表，或回滾（rollback）遷移後再重新執行一次。

> **請在啟用中介層之前先執行資料庫遷移。** 預設的檢測階段在每次請求時都會讀取 Shieldon 的規則資料表，且每次請求都需要其設定資料。在資料表尚未建立之前，或資料庫無法連線時，通過該中介層的請求會直接回傳錯誤，而不會未經檢查就放行：防火牆採用「失效安全封閉（fail closed）」原則。`php artisan shieldon:doctor` 會檢查資料表、設定、各檢測階段、計數器儲存、驗證碼驅動程式與管理面板；面板中的[系統頁面](admin-panel.md)也會執行相同的檢查。

## 保護您的路由

使用 `shieldon` 中介層來保護路由。若要套用至整個網站，請在 `bootstrap/app.php` 中將其附加至 `web` 群組，並確保位於 session 中介層之後（session 過濾器需要它）：

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

或是僅套用於特定路由：

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

將其附加至 `web` 群組可排除 `routes/api.php`，當您開啟 [JavaScript Cookie](javascript-cookie.md) 時，API 用戶端正需要這樣的配置。Shieldon 有兩個部分會獨立於此中介層之外運作：[誘捕陷阱（honeypot）](honeypot.md)的陷阱路由，以及全域的 `CatchProbes` 中介層——該中介層讓[掃描器探測](scanner-probes.md)階段能夠攔截沒有任何路由回應的路徑。

將 `SHIELDON_ENABLED=false`（`shieldon.enabled`）即可在不移除中介層的情況下關閉防火牆。

## 位於 CDN 或負載平衡器後方

在 CDN 或負載平衡器後方時，連線來源是代理伺服器（proxy），而非訪客本身。在告知 Shieldon 之前，每位訪客在系統眼中都會擁有代理伺服器的 IP 位址：所有人會共用同一組計數器，短短幾分鐘的正常流量就會觸發全面驗證，一旦觸發封鎖更會波及代理伺服器，進而讓所有訪客遭到封鎖。請在啟用中介層前完成此設定：

- **位於邊緣節點後方**（Cloudflare、Amazon CloudFront、Google 負載平衡器、Azure Front Door），請在 `.env` 中指定預設集（preset）：

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  接著 Shieldon 便會從邊緣節點的標頭中讀取用戶端真實位址，而且僅當連線確實來自該邊緣服務公開的 IP 網段時才會採信。此預設集僅供 Shieldon 自身使用：若應用程式其他地方也要透過 `Request::ip()` 取得真實位址，請一併設定 Laravel 的 `TrustProxies`。請參閱[邊緣防火牆](edge-firewalls.md)。
- **位於自建的負載平衡器或反向代理伺服器後方**，請將其位址設定於 Laravel 的 `TrustProxies` 中；Shieldon 會讀取 `Request::ip()`。若前方同時還有邊緣節點，請參閱[在多台伺服器上執行](several-servers.md)。

`php artisan shieldon:doctor` 會檢查所選的預設集以及其 IP 網段清單的更新時間。

## 執行佇列背景處理程式

遭攔截的請求會透過佇列任務（queued jobs）記錄日誌與發送通知，絕不會讓訪客在請求過程中等待，因此請務必執行 queue worker：

```bash
php artisan queue:work
```

若使用 `sync` 佇列連線，這些工作仍會在請求期間同步執行。`shieldon.logs.queue` 與 `shieldon.notifications.queue` 可指定連線與佇列名稱（`SHIELDON_QUEUE_CONNECTION`、`SHIELDON_QUEUE`）。在遭遇攻擊期間，每筆遭攔截的請求都會產生一個任務：若不希望應用程式的其他任務排在後面等待，建議為它指定專屬的佇列。

## 設定排程清理

請在 `routes/console.php` 中排程執行 `shieldon:prune`。它會刪除過期的規則、舊的日誌、舊的稽核日誌紀錄，以及過期的核准請求：

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

當有多台伺服器同時運作時，`onOneServer()` 至關重要；請參閱[在多台伺服器上執行](several-servers.md)。

## 建立第一個面板帳號

第一個管理面板帳號的角色為 Owner，且只能透過 Artisan 建立（`shieldon:install` 會詢問是否要一併建立）：

```bash
php artisan shieldon:admin create admin
```

建立完成後即可至 `/shieldon/login` 登入。關於其他帳號、角色與權限、雙重驗證，或是改為讓應用程式自身的使用者登入，請參閱[面板帳號](panel-accounts.md)。

## 檢查設定

```bash
php artisan shieldon:doctor
```

`doctor` 指令會檢查資料表、設定值、檢測階段、計數器儲存、驗證碼驅動程式、警示通知、邊緣防火牆與管理面板，並針對任何僅適用於單一伺服器的設定發出警告。加上 `--edge` 參數還會向各個邊緣防火牆查詢其封鎖清單。管理面板中的[系統頁面](admin-panel.md)也會執行相同的檢查。

## 更新 Shieldon (3.x) 後的步驟

執行 `composer update` 之後：

1. 執行 `php artisan migrate` 以套用新增的資料表與欄位。
2. 重新發布管理面板的建置檔案（當檔案過期時，面板也會提示）：

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` 也會執行相同的動作。
3. 若有啟用路由快取或設定快取，請重新建立快取（`php artisan optimize`）。

若要從 2.x 網站遷移，請參閱 [UPGRADE.md](../../../UPGRADE.md)。

## 延伸閱讀

- [運作原理](how-it-works.md)：中介層如何處理每一筆請求。
- [設定](configuration.md)：`config/shieldon.php` 的每一個區塊說明。
- [管理面板](admin-panel.md)：管理面板呈現的各項功能。
