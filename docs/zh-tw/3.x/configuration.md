# 設定

[所有文件](README.md)

Shieldon 的設定位於 `config/shieldon.php`，且其中許多選項也可於執行時期在管理面板中動態修改。本頁將設定檔的各個區塊對應至詳細說明頁面，說明哪些選項可由管理面板調整、已儲存的設定值如何快取，以及訪客端頁面與其多語系翻譯。

## config/shieldon.php

所有設定皆位於 `config/shieldon.php`，各區塊均附有註解說明（可透過 `php artisan shieldon:install` 發布此檔案）：

| 區塊 | 內容說明 |
|---|---|
| `enabled` | 在不移除中介層的情況下關閉防火牆（`SHIELDON_ENABLED`）。 |
| `stages` | 要依序執行的規則與過濾器，可加入您自訂的類別。詳見[運作原理](how-it-works.md)。 |
| `rules`、`filters`、`ipv6_prefix` | 各階段的清單與限制設定。 |
| `bans` | 暫時封鎖時間長度與升級封鎖設定。詳見[運作原理](how-it-works.md)。 |
| `honeypot`、`probes` | 誘捕陷阱的陷阱檔案與封鎖設定；掃描器探測的目錄清單、群組、匹配樣式、例外與封鎖設定。詳見[誘捕陷阱](honeypot.md)與[掃描器探測](scanner-probes.md)。 |
| `captcha` | 驗證碼驅動程式（`image`、`pow`、`slider`、`recaptcha`、`recaptcha_v3`、`turnstile`）、其金鑰與驗證路由。詳見[驗證碼驅動程式](captcha.md)。 |
| `pages` | 提供給誤封訪客的聯絡連結；決定頁面是否顯示攔截原因。詳見[頁面與翻譯](#頁面與翻譯)。 |
| `panel` | 管理面板的路徑、網域、中介層、登入模式、閒置逾時時間、儀表板統計天數與商標。詳見[管理面板](admin-panel.md)與[面板帳號](panel-accounts.md)。 |
| `api`、`mcp` | REST API 的金鑰與速率限制；MCP 伺服器的開關與核准設定。詳見 [REST API](api.md) 與 [AI 代理與 MCP](mcp.md)。 |
| `settings` | 執行時期設定的快取方式。詳見[執行時期設定](#執行時期設定)。 |
| `logs`、`audit` | 日誌保留時間與佇列設定；稽核日誌保留時間。 |
| `notifications` | 警示發送目的地（電子郵件、Slack、Discord、Telegram 或任何通知頻道）與發送頻率。詳見[警示通知](alerts.md)。 |
| `edge`、`trusted_proxies` | 邊緣防火牆與其憑證；設定如何在邊緣節點後方讀取用戶端位址。詳見[邊緣防火牆](edge-firewalls.md)。 |
| `database`、`counters`、`dns` | 資料庫連線與資料表名稱，以及計數器與 DNS 查詢結果使用的快取儲存。詳見[在多台伺服器上執行](several-servers.md)。 |

管理面板的[系統頁面](admin-panel.md)會列出該設定檔讀取的每一個環境變數，以及對應的設定鍵與目前生效中的值。

## 執行時期設定

許多選項也可以在執行時期透過管理面板或 `Shieldon::updateSettings()` 來變更，包含：規則清單、過濾器限制與時間窗、封鎖與升級封鎖、驗證碼驅動程式、頁面選項、日誌保留時間、通知事件、誘捕陷阱與掃描器探測選項、檢測管線的順序與開關，以及邊緣防火牆設定（`Shieldon\Core\Settings\SettingsSchema` 列出了所有可用的設定鍵）。儲存於資料庫的值會覆蓋設定檔中的值，直到重置為止（在面板中點選「Use config value」）。檢測階段類別清單、連線設定與路由僅從設定檔讀取；除了邊緣防火牆的憑證外，其餘所有憑證亦僅從設定檔讀取。

![設定頁面：可上傳自訂商標，以及針對驗證碼驅動程式、日誌保留時間、通知事件與訪客端頁面的執行時期設定，每一項皆會顯示其設定檔中的預設值。](../../images/panel-settings.png)

各階段的選項位於[規則元件](rule-components.md)頁面上各自的卡片中，而非設定頁面；邊緣防火牆的選項則位於[邊緣防火牆](edge-firewalls.md)頁面。

已儲存的設定會從設定資料表讀取一次，並快取於 `settings.cache_store`（若為 `null` 則使用預設快取儲存）中，存留時間為 `settings.cache_ttl` 秒（預設一小時；設為 `0` 則每次請求都讀取資料表）。變更設定時會立即將新設定寫入快取，因此共用同一快取儲存的伺服器在下一筆請求就會看到變更；若使用非共用的快取（例如 `file`），其他伺服器則會在快取過期後才看到變更。在 Octane 環境下，worker 會保留啟動時載入的設定，直到重新啟動為止。

不論啟用了哪些階段，每筆通過 `shieldon` 中介層的請求都需要讀取這些設定：在設定資料表尚未建立之前，或當快取過期且資料庫無法連線時，這些請求都會直接失敗而不會未經檢查就放行；若手動編輯資料庫中的儲存值導致格式不相符，亦同。將 `enabled` 設為 `false` 則會完全略過 Shieldon，不會讀取這些設定。

## 頁面與翻譯

驗證挑戰、拒絕存取與排隊頁面皆為 Blade 檢視檔，並內建英文、繁體中文、簡體中文與日文翻譯。如需自訂內容，請先將它們發布出來：

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

已發布的 `layout.blade.php` 必須在其 `<style>` 標籤內保留 `@stack('styles')`：驗證挑戰頁面會將驅動程式的樣式推送到該處（例如滑塊拼圖的樣式，或您自訂且實作了 `HasStyles` 介面的驅動程式樣式）。在滑塊驅動程式推出之前所發布的版面配置檔案會缺少這一行，導致拼圖顯示時沒有樣式；請重新發布該檔案，或手動補上這一行。當驗證碼驅動程式設為滑塊，且已發布的版面配置缺少該 stack，或已發布的驗證挑戰檢視檔缺少 `@push('styles')` 區塊時，`php artisan shieldon:doctor` 會發出警告。

`pages.contact_url`（`SHIELDON_CONTACT_URL`）會為誤遭封鎖的使用者加上聯絡連結：可填入 `http(s)` 或 `mailto` 網址，或站內路徑；任何其他格式都會被略過並記錄至日誌。`pages.show_reason` 會在頁面與 JSON 回應中加入原因代碼，例如 `minutely_limit`；詳見[運作原理](how-it-works.md)。

## 延伸閱讀

- [安裝](installation.md)。
- [Artisan 指令與 Facade](artisan.md)：`Shieldon::updateSettings()`。
- [擴充功能](extending.md)：建立自訂設定項目。
