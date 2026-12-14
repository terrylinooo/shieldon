# 管理面板

[所有文件](README.md)

管理面板可顯示 Shieldon 攔截了哪些請求，並讓您不需重新部署就能修改規則、限制與邊緣防火牆。本頁將導覽面板的各個頁面，接著介紹稽核紀錄、系統狀態頁面以及自訂標誌。關於登入、帳號、角色與雙重驗證，請參閱[面板帳號](panel-accounts.md)。

## 位置

面板位於 `/shieldon`（`shieldon.panel.path`、`SHIELDON_PANEL_PATH`），預設使用應用程式本身的網域，除非透過 `shieldon.panel.domain` 指定其他網域。在任何環境中，未登入都無法開啟面板中的任何內容。

- 其 JSON API 在 `shieldon.panel.middleware`（`web`）下執行，因此會使用您的 Session 並檢查 CSRF Token。該中介層必須像 `web` 一樣啟動 Session 並檢查 CSRF Token：若缺乏此檢查，其他網站就可能以您的名義封鎖位址。
- 每個面板回應皆禁止在頁框中顯示（`X-Frame-Options` 與 CSP `frame-ancestors`）。
- `shieldon.panel.path` 不可為空（否則面板會佔用應用程式的首頁）；若要關閉面板，請將 `shieldon.panel.enabled`（`SHIELDON_PANEL_ENABLED`）設為 false。若有快取路由，開啟或關閉後請重新執行 `php artisan route:cache`。
- 面板的建置檔案由 `shieldon:install` 發布；每次升級後都應重新發布（請參閱[安裝](installation.md)）。

面板僅提供淺色外觀；即使系統設定為深色模式，面板仍會保持淺色顯示。

## 各個頁面

| 頁面 | 權限 | 顯示內容 |
|---|---|---|
| 總覽 | `dashboard:view` | 過去 `panel.dashboard_days` 天（預設 7 天；1 至 90 天）內被拒絕、要求驗證與排隊的請求數、每日被攔截的請求數、生效中的規則、目前設定與各邊緣防火牆的最近一次同步狀態。 |
| 規則 | `rules:view` | 已儲存的允許與封鎖規則，以及每條封鎖在邊緣防火牆的狀態；可新增、修改與解除規則。 |
| 紀錄 | `logs:view` | 防火牆攔截的請求，可依 IP 位址、處置動作、原因與時間篩選。 |
| [規則元件](rule-components.md) | `components:view` | 依序執行的檢查階段、各階段的選項與開關、在面板中建立的元件，以及試跑模擬。 |
| [邊緣防火牆](edge-firewalls.md) | `edge:view` | 各供應商、其設定與最近一次同步狀態、各供應商持有的位址，以及邊緣網路的 IP 範圍。 |
| [設定](configuration.md) | `settings:view` | 執行期設定與您的自訂標誌。 |
| [系統狀態](#系統狀態頁面) | `system:view` | 安裝環境的設定方式以及是否運作正常。 |
| [使用者](panel-accounts.md) | `users:view` | 面板的帳號、角色與權限。 |
| [稽核紀錄](#稽核紀錄) | `audit:view` | 誰變更了什麼項目。 |
| [待核准](mcp.md) | `approvals:view` | AI 代理請求變更的項目。 |
| [API 金鑰](api.md) | `api_keys:view` | 用於 REST API 與 MCP 伺服器的金鑰。 |

![Shieldon 管理面板的總覽頁面：過去 7 天內被拒絕、要求驗證與排隊的請求、每日攔截請求數、生效中的規則與目前設定。](../../images/panel-dashboard.png)

![規則頁面：為 IP 位址新增允許或封鎖規則，以及已儲存的規則與各封鎖在邊緣防火牆的狀態。](../../images/panel-rules.png)

![紀錄頁面：依 IP 位址、處置動作、原因與時間篩選，以及防火牆攔截的請求列表。](../../images/panel-logs.png)

伺服器會在每次呼叫 API 時檢查權限；面板只是隱藏帳號無權使用的項目。

## 帳號選單

您目前登入的帳號位於選單底部：點擊該按鈕可開啟選單，包含您的**帳號**（密碼與雙重驗證）、**API 金鑰**（需具備 `api_keys:view` 權限）、語言切換（支援 English、繁體中文、简体中文、日本語、한국어、Français、Deutsch、Español、Português (Brasil)、Italiano、Русский、Türkçe、Tiếng Việt、Bahasa Indonesia，以及由右至左排版的 العربية；在您手動選擇前會沿用應用程式的語系，選擇後會由目前瀏覽器記住）以及**登出**。右上角的**API 文件**連結（需具備 `api_keys:view` 權限）可開啟 [REST API](api.md) 與 [MCP](mcp.md) 參考文件。

在 gate 模式下，選單會顯示應用程式的使用者，並僅提供語言切換；請參閱[改用應用程式的使用者](panel-accounts.md)。

## 稽核紀錄

在面板中所做的每一項變更都會寫入稽核紀錄（`shieldon_audit` 資料表）：包括規則、設定與邊緣憑證、規則元件與管線順序、邊緣封鎖清單與範圍、手動觸發的同步、標誌、帳號、角色與權限、雙重驗證強制要求，以及每位使用者自己的密碼與雙重驗證。此外，以下操作也會一併記錄：

- 每次登入與敏感變更的確認（包含所使用的第二驗證因素：驗證器 App 驗證碼，或是復原碼及剩餘組數）；
- 每次密碼或驗證碼錯誤（包含嘗試的使用者名稱，以及設定雙重驗證時輸入錯誤的驗證碼）與登出；
- `shieldon:admin`、`shieldon:ban`、`shieldon:unban` 與 `shieldon:pipeline --reset` 所做的變更，並以「artisan」與指令名稱標示操作者；
- 每把 API 金鑰的建立或撤銷、透過金鑰進行的每項變更與每次被拒絕的金鑰（請參閱 [REST API](api.md)），以及每筆核准請求與其決定結果（請參閱 [AI 代理與 MCP](mcp.md)）。

每筆紀錄皆包含操作者（面板帳號、API 金鑰及其所屬帳號，或在 gate 模式下為應用程式使用者的電子郵件、名稱或 ID）、操作內容、所針對的位址或帳號、變更前後的值，以及請求來源的位址與瀏覽器。無特定操作者觸發的變更（例如過濾器自動封鎖、應用程式程式碼呼叫 Facade、排程指令）不會被記錄。

機密資料絕不會寫入紀錄：不會記錄任何密碼、驗證碼、TOTP 金鑰或復原碼，邊緣憑證也只會記錄為依其鍵名設定、清除或恢復預設。帳號名稱會複製進紀錄中，因此即使帳號日後被刪除，紀錄仍可辨識。

![稽核紀錄頁面：依操作者、區塊、事件與時間篩選，並列出面板帳號與命令列 shieldon:ban 新增或變更規則與登入的紀錄，以及各自的來源位址與瀏覽器。](../../images/panel-audit.png)

稽核紀錄頁面（需具備 `audit:view` 權限，預設為擁有者與管理員）會依時間由新到舊列出紀錄，可依操作者、區塊、事件與時間篩選，點擊每一筆可展開查看詳細變更。稽核紀錄會顯示每個帳號的角色、權限與登入來源位址，其中包含「使用者」頁面可能會隱藏的帳號細節，因此授與 `audit:view` 權限時請留意此點。儲存帳號或雙重驗證強制要求時若未做任何修改，則不會新增紀錄。`shieldon:prune` 會刪除超過 `shieldon.audit.retention_days`（預設 365 天；設為 null 則保留全部）或 `--audit-days` 指定天數的紀錄。

## 系統狀態頁面

系統狀態頁面（`system:view`，預設為擁有者與管理員）可顯示安裝環境的設定方式以及是否運作正常，讓您不需打開 `.env` 或執行 Artisan 指令即可掌握狀況：

![系統狀態頁面：安裝資訊卡片顯示 Shieldon、PHP 與 Laravel 版本、正式環境、除錯模式關閉、應用程式金鑰狀態、面板路徑、登入模式與快取狀態，並標示每個可設定項目的環境變數與設定鍵。](../../images/panel-system.png)

- **安裝資訊：** Shieldon、PHP 與 Laravel 版本、`APP_ENV`、除錯模式、`APP_KEY` 是否已設定、面板路徑、網域與登入模式，以及設定與路由是否已快取。當已啟用快取時，修改 `.env` 必須在執行 `php artisan config:cache`（或 `config:clear`）後才會生效，而開關面板、REST API 或 MCP 伺服器則須在執行 `php artisan route:cache`（或 `optimize`）後才會生效；頁面上也會同步提示。
- **功能：** 每個開關的目前值與對應的環境變數：防火牆、紀錄與其保留天數、REST API、MCP 伺服器（是否透過 `SHIELDON_MCP_ENABLED=false` 關閉、`laravel/mcp` 是否已安裝、是否不在快取的路由中、其端點網址）、CAPTCHA 驅動、信任代理預設組、各個邊緣防火牆（未使用、就緒或缺少設定）及其試跑模式、各警示通知管道、雙重驗證要求、佇列與快取存放區。若某項值是在面板中儲存的，會特別標示並附上前往設定、邊緣防火牆或使用者頁面進行修改的連結。
- **資料存放位置：** 存放區與資料表，以及每台伺服器是否共用這些資料；請參閱[在多台伺服器上執行](several-servers.md)。
- **環境變數：** `config/shieldon.php` 讀取的每個變數，直接從檔案本身（您發布的副本或套件預設檔案）解析，並列出其設定鍵與目前生效的值。
- **健康檢查：** 每次開啟頁面時都會執行 `shieldon:doctor` 的檢查，顯示正常、警告、失敗或略過及詳細說明。這些檢查不會發出網路連線；點擊**執行網路檢查**（同時需要 `edge:test` 權限，每分鐘限制三次）則會像 `shieldon:doctor --edge` 一樣向各個邊緣防火牆查詢清單。頁面上也會列出目前生效的管線順序，以及在規則元件頁面切換過的階段。

此頁面為唯讀。憑證、`APP_KEY`、Token、Webhook 網址、警示通知位址或含有密碼的網址只會顯示為「已設定」或「未設定」；檢查項目引用外部訊息（例如例外訊息或供應商錯誤）時，會自動清除組態中的機密值以及從邊緣防火牆頁面儲存的憑證，因此若供應商錯誤訊息中帶有這類資料，只會顯示 `[hidden]`。doctor 本身的說明文字，以及 Shieldon 針對不符規定之設定的提示訊息（僅會寫出 `shieldon.*` 鍵名，絕不引用憑證），則會完整保留。 [REST API](api.md) 的 `GET /system` 端點也會提供相同的報告（不包含網路檢查）。

## 自訂標誌

在左上角顯示的 Shieldon 標誌可於設定頁面（`settings:update`）中替換：選擇大小不超過 256 KB 的 PNG、JPEG、WebP 或 SVG 檔案，檢查預覽後儲存即可。點擊「恢復預設 Logo」可還原為 `config/shieldon.php` 設定的標誌，若未設定則恢復為 Shieldon 標誌。

標誌會儲存在 `shieldon_files` 資料表中，因此每台伺服器都會顯示相同的圖片；標誌會置於左上角選單上方與頂部列同高的專屬區塊內，高度為 40 像素，依比例縮放且絕不拉伸；其替代文字（alt）為應用程式名稱（`app.name`）。Shieldon 的預設標誌為向量圖檔，隨面板的建置檔案一同提供，與盾牌和大象造型的 Favicon 相同。

如果您希望改在部署時指定標誌，可將 `shieldon.panel.logo`（或 `SHIELDON_PANEL_LOGO`）設為一個網址或 `public/` 底下的路徑；在面板中上傳的標誌會優先於此設定。

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

上傳的檔案一律依其實際內容判斷，而非檔名或瀏覽器傳送的類型，不符合規定者都會被拒絕。含有指令碼、事件處理器、宣告或內嵌文件的 SVG 也會被拒絕，且標誌只會透過 `<img>` 標籤顯示，使 SVG 無法執行任何指令碼。標誌透過面板自身的路徑（`/shieldon/logo`）提供，並附上對應的 Content-Type、`X-Content-Type-Options: nosniff` 與沙箱化的 Content-Security-Policy，因此如果您自己的 Content-Security-Policy 只需允許 `img-src 'self'` 即可正常顯示；儲存前的預覽則使用 `blob:` URL。

## 延伸閱讀

- [面板帳號](panel-accounts.md)：登入、角色、雙重驗證與 gate 模式。
- [REST API](api.md) 與 [AI 代理與 MCP](mcp.md)：供腳本與代理程式使用的面板操作介面。
