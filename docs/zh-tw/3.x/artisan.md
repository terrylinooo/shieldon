# Artisan 指令與 Facade

[所有文件](README.md)

管理面板能執行的每一項操作，也都可以直接從伺服器端進行。本頁列出 Shieldon 的 Artisan 指令、供您自己程式碼呼叫的 `Shieldon` Facade，以及 Shieldon 派發的事件。

## 指令

| 指令 | 說明 |
|---|---|
| `shieldon:install [--force]` | 發布組態檔與面板建置檔案；並提供執行資料庫遷移與建立第一位擁有者的互動提示。`--force` 會覆寫先前已發布的組態檔。 |
| `shieldon:admin {task} [username]` | 管理面板帳號：`create`、`password`、`delete`、`list`、`reset-2fa`。請參閱[面板帳號](panel-accounts.md)。 |
| `shieldon:doctor [--edge]` | 檢查安裝與設定狀態；加上 `--edge` 會同時向各個邊緣供應商查詢其清單。面板的系統狀態頁面會執行相同的檢查。 |
| `shieldon:ban {ip} [--seconds=]` | 封鎖某個位址，可為永久封鎖或指定秒數的暫時封鎖。此封鎖無法透過驗證碼解除。 |
| `shieldon:unban {ip} [--keep-counters]` | 解除封鎖並重設該位址的計數（加上 `--keep-counters` 會保留計數，因此仍超出限制的用戶端會繼續面臨挑戰）。 |
| `shieldon:list [--type=] [--limit=] [--page=]` | 由新到舊列出已儲存的允許與封鎖規則（`--type` 可為 `allow`、`deny` 或 `temporary_deny`；每頁 50 筆）。 |
| `shieldon:prune [--log-days=] [--audit-days=]` | 刪除已過期的規則、舊紀錄、舊稽核紀錄與舊的待核准請求；建議設定為每日排程執行。 |
| `shieldon:migrate-config {path} [--dry-run]` | 將 2.x 版的 `config.json` 轉換為 3.x 設定。請參閱 [UPGRADE.md](../../../UPGRADE.md)。 |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | 產生誘捕陷阱檔案、列出陷阱路徑（`--json` 輸出路徑清單，供不使用 Vite 的建置流程使用），或檢查沒有任何既有路由回應這些陷阱路徑。請參閱[誘捕陷阱](honeypot.md)。 |
| `shieldon:pipeline [--reset] [--force]` | 印出目前生效的檢查順序與在規則元件頁面切換過的階段；加上 `--reset` 會在確認後將其恢復為 `shieldon.stages`（在無互動終端環境中可加 `--force`）。請參閱[規則元件](rule-components.md)。 |
| `shieldon:alert-test` | 向每個通知管道發送測試警示並回報各自結果。請參閱[警示通知](alerts.md)。 |
| `shieldon:edge-sync [--dry-run]` | 將永久封鎖清單推送至邊緣防火牆；建議排程執行。請參閱[邊緣防火牆](edge-firewalls.md)。 |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | 為信任代理預設組更新邊緣網路已發布的 IP 範圍，並寫入每台伺服器共同讀取的資料庫中；建議設定為每週排程執行。`--file` 可讀取從供應商下載的檔案（例如 Azure 的 service tags）；`--path` 則改為將檔案寫入指定目錄，供純 PHP 環境使用。 |

`shieldon:admin`、`shieldon:ban`、`shieldon:unban` 與 `shieldon:pipeline --reset` 的操作都會寫入[稽核紀錄](admin-panel.md)。

## Facade

從程式碼執行相同的操作：

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

此 Facade 亦提供 `unban($ip, resetCounters: false)`、可設定到期時間的 `allow($ip, seconds: ...)`、`revokeAllow($ip)`、`resetCounters($ip)`、`settings()`（取得目前生效的設定）、將設定鍵恢復為組態檔預設值的 `updateSettings($values, forget: [...])`，以及 `prune($logDays)`。

`updateSettings()` 會直接寫入設定，不會對 `pipeline.*` 設定鍵執行[順序檢查](rule-components.md)；請將管線順序的調整交由管理面板與 `shieldon:pipeline` 處理。

## 事件

每項操作都會透過 Laravel 的事件派發器派發對應事件（`Shieldon\Core\Events\IpBanned`、`VisitorBlocked`、`BanEscalated`、`CaptchaPassed` 等），讓您像監聽其他事件一樣進行訂閱。[fail2ban](fail2ban.md) 頁面上展示了監聽並記錄每次永久封鎖的範例。此外，當 AI 代理請求核准時，系統會派發 `Shieldon\Laravel\Events\ApprovalRequested`。

## 延伸閱讀

- [安裝](installation.md)：需要執行與排程的指令。
- [擴充功能](extending.md)。
