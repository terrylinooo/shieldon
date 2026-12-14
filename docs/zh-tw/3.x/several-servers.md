# 在多台伺服器上執行

[所有文件](README.md)

只要各台伺服器共用下方所列的狀態，Shieldon 在單台伺服器與負載平衡器後方的多台應用程式伺服器、虛擬機器或容器上的執行方式完全一致。本頁列出各項狀態的存放位置、哪些狀態必須共用、未共用時會發生什麼問題，以及如何在多台伺服器間執行佇列工作程式、排程器與受信任代理設定。

單台伺服器環境不需要進行任何額外設定：預設值即可正常運作，而 `php artisan shieldon:doctor` 僅會針對未來加入第二台伺服器時可能出錯的項目發出警告（絕不會回傳失敗）。

## 簡要說明

在負載平衡器後方，每台伺服器都必須共用同一個資料庫、同一個支援原子鎖（atomic locks）的快取儲存區（`redis`、`memcached`、`database` 或 `dynamodb`）來存放計數器、設定快取與邊緣同步鎖定，並使用相同的 `APP_KEY`。否則每台伺服器會各自獨立計數，用戶端只要將請求分散到不同伺服器就能輕鬆躲過頻率限制。執行排程指令時請務必加上 `->onOneServer()`。

透過管理面板編輯的設定、管線順序與元件會快取在 `settings.cache_store` 中，並在變更時更新：若使用所有伺服器共用的快取儲存區，下一個請求就會立即看到變更；若使用單機快取（`file`、`array`），或在滾動部署期間仍有部分伺服器執行舊程式碼時，伺服器最多可能會有一個 `settings.cache_ttl` 的延遲。

## 各項狀態的存放位置

| 狀態 | 存放位置（Laravel） | 共用方式 |
|---|---|---|
| 規則（封鎖、允許、暫時封鎖及其升級嘗試次數） | 資料庫，`shieldon_rules` | 共用資料庫 |
| 日誌 | 資料庫，`shieldon_logs`（由佇列工作寫入） | 共用資料庫 |
| 在面板編輯的設定、管線順序與開關 | 資料庫，`shieldon_settings`，快取於 `shieldon.settings.cache_store` | 資料庫；搭配共用快取儲存區即可讓變更立即生效於所有伺服器 |
| 在面板建立的元件 | 資料庫，`shieldon_components`，快取方式與設定相同 | 資料庫；共用快取儲存區 |
| 面板帳號、稽核日誌、API 金鑰、等待核准的請求 | 資料庫，`shieldon_users`、`shieldon_audit`、`shieldon_api_keys`、`shieldon_approvals` | 共用資料庫 |
| 面板標誌、重新整理後的邊緣網路範圍 | 資料庫，`shieldon_files`（網路範圍快取方式與設定相同） | 共用資料庫 |
| 邊緣同步狀態（上次執行、持有的項目） | 資料庫，`shieldon_edge_syncs`、`shieldon_edge_entries` | 共用資料庫 |
| 過濾器計數器（頻率、Cookie、Referer、多工作階段）、封鎖前累計的探測次數、工作階段上限配額池、已使用的驗證碼權杖、滑塊錯誤次數上限、受信任爬蟲查詢配額、警示頻率限制 | 快取儲存區 `shieldon.counters.cache_store`（`CounterStore`） | 共用快取儲存區 |
| 受信任爬蟲與 rDNS 規則的 DNS 查詢結果 | 快取儲存區 `shieldon.dns.cache_store` | 無需共用：單機快取頂多重新查詢一次 |
| 邊緣同步鎖定 | 快取儲存區 `shieldon.edge.lock_store` | 共用快取儲存區 |
| 管線變更與核准請求的鎖定 | 快取儲存區 `shieldon.settings.cache_store` | 共用快取儲存區 |
| 工作階段 ID（多工作階段與工作階段上限過濾器依此計數） | 訪客的工作階段 Cookie，以 `APP_KEY` 加密；計數資料則存於計數器儲存區 | 所有伺服器使用相同的 `APP_KEY`（可使用任何 Session 驅動程式） |
| 驗證碼權杖 | 訪客表單中的欄位，以 `APP_KEY`（或 `SHIELDON_CAPTCHA_SECRET`）簽章 | 所有伺服器使用相同的金鑰 |
| 滑塊背景圖片的縮放副本 | `shieldon.captcha.drivers.slider.cache_path`，位於各伺服器自己的磁碟 | 無需共用：每台伺服器各自解碼一次圖片即可 |
| 蜜罐陷阱設定檔 | `shieldon.honeypot.file`，隨應用程式一起提交版本庫；其路由置於路由快取中 | 部署流程：每台伺服器取得相同檔案並據此執行 `route:cache` |

管理面板的[系統頁面](admin-panel.md)會在「Where data is kept」下方顯示此表格前半部針對目前環境的實際狀況：計數器與設定所使用的快取儲存區及其驅動程式、規則／日誌與設定的資料庫連線與資料表（或取代 Shieldon 儲存區的自訂綁定類別），以及各項儲存區是否能跨伺服器共用（`file` 會標記為「one server only」，`array` 則標記為「counts nothing」）。[REST API](api.md) 也會在 `GET /system` 回應中的 `storage` 欄位提供相同資訊。

圖片驗證碼、工作量證明與滑塊驗證碼都不會在 Session 中保存任何資料：它們的權杖是針對訪客 IP 簽章，並在計數器儲存區中標記為已使用，因此只要每台伺服器都擁有相同的 `APP_KEY`（或 `shieldon.captcha.drivers` 下的各驅動程式 `secret`）以及同一個計數器儲存區，由 A 伺服器核發的權杖就能被 B 伺服器接受。滑塊的錯誤次數上限與其權杖也同樣存放在計數器儲存區中，因此只要共用儲存區就能跨伺服器正常運作。reCAPTCHA 與 Turnstile 則是向第三方服務供應商驗證。

每次產生驗證碼頁面都會消耗少許 CPU，在測試容器（PHP 8.4，無程式碼覆蓋率擴充套件）上實測：圖片驗證碼約 1.0 ms、滑塊驗證碼約 3.6 ms（兩張圖片，頁面大小約 30 KB），工作量證明則在伺服器端幾乎零消耗（運算成本在瀏覽器端）。網站自訂的滑塊背景圖在每台伺服器上僅需解碼一次（一張 1200 萬像素的 PNG 需 95 到 145 ms 與 83 MB 記憶體），之後就會從各伺服器本機磁碟的 `slider.cache_path`（`storage/framework/cache/shieldon`）讀取縮放副本。請參閱[驗證碼驅動程式](captcha.md)。

## 必須共用的項目

- **同一個資料庫**：所有伺服器必須連接到同一座資料庫（預設連線或 `SHIELDON_DB_CONNECTION`）。資料庫遷移（migrations）只需執行一次。
- **同一個支援原子鎖的快取儲存區**：用於計數器、設定快取與邊緣同步鎖定：`redis`、`memcached` 或 `database`（以及 `dynamodb`）。Laravel 的[原子鎖（atomic locks）](https://laravel.com/docs/12.x/cache#atomic-locks)與 `onOneServer()` 需要每台伺服器都連接到同一台中央快取伺服器。請將 `shieldon.counters.cache_store`、`shieldon.settings.cache_store` 與 `shieldon.edge.lock_store` 指向該儲存區，或保留為 `null` 並將其設為預設儲存區（`CACHE_STORE`）。
- **相同的 `APP_KEY`**（若有設定 `SHIELDON_CAPTCHA_SECRET` 亦須相同）：每台伺服器都必須一致。工作階段過濾器（`MultiSessionFilter`、`SessionLimitFilter`）是依據訪客 Cookie 中的 Session ID 來計數，從不依賴 Session 內存放的資料；只要該伺服器能解密 Cookie，即使該伺服器的 Session 驅動程式中沒有對應資料，Laravel 仍會保留原本有效的 Session ID。因此這兩個過濾器需要的是共用計數器儲存區與一致的 `APP_KEY`，而非共用 Session 驅動程式或黏性工作階段（sticky sessions）；不過您應用程式本身的其他資料可能仍需要共用的 Session 驅動程式。此外，管理面板中儲存的邊緣防火牆憑證也是使用同一把金鑰解密。

## 未共用時會發生什麼問題

- **計數器存放在 `file`（或 `array`）儲存區。** 每台伺服器各自獨立計數。攻擊者只要將請求分散到 N 台伺服器，就能發送高達 N 倍上限的請求而不觸發過濾器；在某台伺服器已使用過的驗證碼權杖，送到另一台伺服器又可以再次使用，且每台伺服器都會各自消耗受信任爬蟲查詢配額。`array` 的情況更糟：每個請求結束後資料就會消失，即使在單台伺服器上也無法觸發任何限制。
- **設定快取存放在 `file` 儲存區。** 在面板上修改設定只會寫入處理該請求的伺服器本機快取；其他伺服器會繼續使用舊設定直到快取過期（`shieldon.settings.cache_ttl`，預設一小時）。此時您可將 `cache_ttl` 設為 `0` 以改為每次請求都讀取資料庫，或改用共用快取儲存區。此外，管線變更與核准請求的鎖定也只會在單台伺服器上生效。
- **邊緣同步鎖定存放在 `file` 或 `array` 儲存區。** 兩台伺服器（或使用 `array` 時的兩個處理程序）可能會同時執行同步。雖然最終狀態仍會收斂，但部分供應商會拒絕並行修改（Cloudflare 同一時間僅允許一個批次操作；AWS WAF 與 Azure 則會檢查鎖定權杖）。
- **每台伺服器使用不同的 `APP_KEY`。** 無法解密 Session Cookie 的伺服器會開啟一個全新的工作階段，導致多工作階段過濾器將它算作另一個工作階段、工作階段上限將它算作另一個名額：正常訪客會因此不斷被要求驗證或被迫排隊。在某台伺服器簽章的驗證碼權杖，送到另一台伺服器也會被拒絕。

`php artisan shieldon:doctor` 會針對上述各項儲存區提出警告；但它無法偵測每台伺服器的 `APP_KEY` 是否一致。

## 佇列工作程式

寫入日誌、發送警示通知與封鎖後的邊緣同步都是佇列工作（queued jobs）。您可以在任意多台伺服器上啟動佇列工作程式，只要全部連接到同一個佇列連線（`redis`、`database`、`sqs` 等）：每個工作只會被其中一台工作程式領取並執行一次。`SendAlertSummaries` 與 `SyncEdgeFirewall` 會在共用的計數器與鎖定儲存區中宣告領取任務，因此絕不會有兩台工作程式同時發送重複彙總或同時執行同步。若使用 `sync` 連線，這些工作則會在接收請求的伺服器上於請求處理期間同步執行。

## 排程任務

您可以在每台伺服器或僅在其中一台伺服器上執行 Laravel 排程器（每分鐘執行 `php artisan schedule:run`）。若在多台伺服器上執行，請標記會操作共用資料庫或外部供應商的任務，使其在整個叢集中只執行一次。[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server) 需要預設快取儲存區為所有伺服器共用的 `database`、`memcached`、`dynamodb` 或 `redis`（或明確指定 `Schedule::useCache('redis')`）：

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` 本身也會取得邊緣鎖定，因此就算意外啟動第二次執行也會直接略過（結束代碼 0）；搭配 `onOneServer()` 則能避免它根本性的重複啟動。
- `shieldon:edge-ranges` 會將範圍存入資料庫（`shieldon_files` 資料表），所有伺服器都讀取這同一份資料，因此只需由一台伺服器執行更新即可。若設定快取儲存區為共用，每台伺服器會立即看到更新；否則會在各自的快取過期後（`cache_ttl`）生效；常駐執行程序（如 Octane）最多每分鐘重新讀取一次快取。只有將檔案寫給純 PHP 使用的 `--path` 參數是針對單機本機磁碟：該情況下請在每台伺服器執行，或將目標目錄設在共用的網路儲存空間。

## 負載平衡器與邊緣服務後方的受信任代理

必須確保用戶端的真實 IP 位址能正確穿透每一層網路節點：

- **僅位於負載平衡器後方。** 在 Laravel 的 `TrustProxies` 中設定負載平衡器的 IP 位址或子網路；Shieldon 會直接讀取 `Request::ip()`。
- **邊緣服務（Cloudflare、CloudFront、Google、Azure Front Door）位於負載平衡器前方。** 將 `SHIELDON_TRUSTED_PROXY_PRESET` 設為該邊緣服務，並在 `shieldon.trusted_proxies.proxies` 中列出負載平衡器的子網路：Shieldon 便會同時信任該邊緣服務的範圍與您的負載平衡器，並從右側依序越過這兩層解析 `X-Forwarded-For`。請參閱[邊緣防火牆](edge-firewalls.md)。
- 也請為應用程式的其餘部分設定好 `TrustProxies`，並限制應用程式伺服器只能透過負載平衡器連線，否則用戶端就能直接連上伺服器並在標頭中填入任意偽造位址。
- 將各台伺服器、負載平衡器與 NAT 閘道器的位址列入 `shieldon.edge.never_block` 與 IP 允許清單，確保它們絕不會被推送到邊緣防火牆或遭到封鎖。

## 不使用 Laravel 時

在純 PHP 網站上同樣適用相同原則：

- 透過 PDO 儲存庫（`PdoRuleRepository`、`PdoLogRepository`、`PdoSettingsRepository`、`PdoEdgeStateRepository`）將規則、日誌、設定與邊緣同步狀態保存在同一座資料庫中。
- 將計數器存放在所有伺服器共用的儲存區：使用同一座資料庫的 `PdoCounterStore`（具原子性），或搭配共用 PSR-16 快取（如 Redis）的 `SimpleCacheCounterStore`（採先讀後寫模式，高並發競爭下的請求可能會遺失計數）。若使用單機快取（APCu、檔案），每台伺服器就會如同前述各自獨立計數。
- 為 `ImageCaptcha`、`ProofOfWorkCaptcha` 或 `SliderCaptcha` 在每台伺服器上設定相同的金鑰（secret）。
- 僅在其中一台伺服器上透過 cron 執行 `EdgeSync` 與 `PruneExpired`，或自行加上外部鎖定保護。
- `EdgeRanges::load($edge, $directory)` 會讀取本機磁碟上的檔案：請在每台伺服器上執行更新（`EdgeRanges::write()`），或將該目錄放在共用儲存空間上。您也可以使用 `EdgeRanges::toArray()` 與 `fromArray()`，改將更新後的範圍存放在您自訂的儲存區中。

## 延伸閱讀

- [安裝指南](installation.md)。
- [不使用 Laravel](without-laravel.md)。
