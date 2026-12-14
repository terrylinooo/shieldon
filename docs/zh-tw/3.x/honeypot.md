# 誘捕陷阱（Honeypot）

[所有文件](README.md)

弱點掃描器會從網站的指令碼中擷取 API 端點並逐一嘗試呼叫。誘捕陷阱刻意在裡面放置一些讓它們找到的目標：隱藏在您建置後的 JavaScript 中、外觀酷似付款、訂單與帳號管理端點的誘餌 URL，而正常使用者永遠不會去請求這些網址。本頁說明當誘餌遭到請求時會發生什麼事、哪些請求只會被拒絕而不至於觸發封鎖、如何透過 Vite 外掛程式設定陷阱，以及如何確保它們持續運作。若是不使用 Laravel 的環境，請參閱[不使用 Laravel](without-laravel.md)。

![誘捕陷阱運作流程：shieldon:honeypot generate 會將誘餌路徑寫入 shieldon-honeypot.json；Vite 外掛程式會將誘餌程式碼散布至建置後的 JavaScript chunk 中；掃描器一旦請求誘餌就會遭到拒絕並封鎖，而跨站的瀏覽器請求預設只會被拒絕並記錄日誌，不會觸發封鎖。](../../images/honeypot.svg)

## 陷阱的作用

任何對陷阱發出的請求，不論使用何種 HTTP 方法，一律會遭到拒絕，且該來源位址會被封鎖 `honeypot.ban_seconds` 秒（預設一天；設為 `0` 或 `null` 則為永久封鎖，並同步推送至[邊緣防火牆](edge-firewalls.md)；會過期的封鎖則僅保留在應用程式中）。該事件會以原因代碼 `honeypot` 記錄至日誌，並作為 `honeypot_ban` 發出[警示通知](alerts.md)。封鎖時長可於執行時期在[規則元件](rule-components.md)頁面上該階段的卡片中修改。

## 不會觸發封鎖的命中

某些請求雖然會遭到拒絕，但不會觸發封鎖，以防止他人惡意利用誘捕陷阱來陷害您的正常訪客：

- 非網站自身指令碼發起的瀏覽器請求：只有同時滿足 `Sec-Fetch-Site` 為 `same-origin`（或 `none`）、`Sec-Fetch-Dest` 為 `empty`、`Sec-Fetch-Mode` 為 `cors`（或 `same-origin`），且不含 `Sec-Purpose` 標頭的請求才會遭到封鎖。其他網站上指向陷阱的 `<img>` 標籤、連往陷阱的連結，或是您網站的使用者在內容中張貼的 `<a ping>` 或 `<link rel=prefetch>`，都不會讓任何人遭到封鎖。至於完全沒有這些標頭的請求（例如掃描器、指令碼、命令列工具），除非它送出了 `Sec-Purpose`（代表預先擷取或預先算繪），否則一律予以封鎖。

  標頭畢竟是由用戶端自行宣告的：若掃描器在每次請求都刻意帶上 `Sec-Fetch-Site: cross-site`，便能逃過封鎖。它對陷阱的每一次請求依然會被拒絕並記錄，但其位址不會在網站的其他頁面遭到封鎖。若無論如何都要封鎖此類請求，請開啟 `honeypot.ban_cross_site`（管理面板中的「*Ban requests made for other sites*」，預設關閉）：開啟後，只要請求宣告為 `Sec-Fetch-Site: cross-site` 或 `same-site`，不論其他標頭為何皆一律封鎖。這項設定的代價正是預設機制原本要防範的攻擊手法：訪客打開的任何外部網頁都能透過 `<img>` 放入陷阱網址，進而讓您的訪客遭到封鎖。由於陷阱隱藏在您的指令碼中，外部網頁必須先讀取您的 bundle 才能取得陷阱網址；詳見[封鎖跨站請求](cross-site-bans.md)。
- 內部網路位址（loopback、私有網段、CGNAT）。在未列入 `TrustProxies` 信任清單的代理伺服器後方，所有用戶端看起來都會是該代理伺服器的位址；封鎖它等同於封鎖所有人。請務必先設定好信任的代理伺服器；若設定為信任所有位址，`shieldon:doctor` 會發出警告，因為在未經代理伺服器即可直接連線的伺服器上，攻擊者便能透過偽造 `X-Forwarded-For` 標頭來讓任何位址遭到封鎖。

## 設定步驟

1. 產生陷阱檔案並將其與應用程式一同提交至版控：

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   此指令會建立 `shieldon-honeypot.json`（對應 `shieldon.honeypot.file`、`SHIELDON_HONEYPOT_FILE`），內容包含諸如 `/api/v2/payments/paypal/capture/8f3a1c` 或 `/billing/invoices/2210984/pdf` 的路徑。系統絕不會產生與您應用程式既有路由、管理面板或驗證表單重疊的路徑。預設的數量與關鍵字分別設定於 `shieldon.honeypot.count` 與 `shieldon.honeypot.keywords`。

2. 加入 Vite 外掛程式，於建置時讀取該檔案：

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   此外掛會在程式碼壓縮（minification）完成後，於第一個、中間及最後一個 JavaScript chunk 的開頭、中段與結尾插入包含陷阱路徑的程式碼（例如端點對照表、路由表、請求輔助函式）。這些程式碼永遠不會被呼叫：它們不會執行任何動作，也不會發出任何請求。Source map 仍會維持正確；CSS 與其他檔案不會被更動，伺服器端算繪（SSR）的 bundle 亦不受影響。請將它排列在計算檔案雜湊或產出清單的外掛（例如 Subresource Integrity、PWA 的 precache manifest）之前，好讓後續外掛能取得最終的程式碼。在 `vite dev` 開發模式下它不會做任何事，也不需額外安裝 npm 套件。

   | 選項 | 功用 |
   |---|---|
   | `file` | 陷阱檔案路徑，相對於 Vite 設定檔所在目錄（預設 `shieldon-honeypot.json`）。 |
   | `base` | 當應用程式部署於子目錄（例如 `'/shop'`）時，加在每個陷阱路徑前方的基礎路徑。 |
   | `positions` | 程式碼插入於 chunk 中的位置（預設 `['start', 'middle', 'end']`）。 |
   | `chunks` | 用於篩選要插入程式碼的 chunk 過濾器。 |
   | `missing` | 當找不到陷阱檔案時的處理方式：`'warn'`（預設）、`'error'` 或 `'ignore'`。 |
   | `enabled` | 設為 `false` 可關閉此外掛程式。 |

3. 連同陷阱檔案一起部署。Service provider 會自動將每個陷阱路由導向防火牆，因此即使 `shieldon` 中介層僅套用於 `web` 群組，陷阱依然能正常攔截請求。正式環境請務必執行 `php artisan route:cache`：若未快取路由，每次請求都必須讀取陷阱檔案並註冊路由（`doctor` 指令對此會發出警告）。每次更換陷阱檔案後請重新執行路由快取；在 Octane 環境下，請重啟所有 worker。在[多台伺服器](several-servers.md)架構下，此檔案應比照程式碼隨每次部署一同發布。

### 不使用 Vite 時

執行 `php artisan shieldon:honeypot list --json` 會以 JSON 陣列格式印出所有陷阱路徑，讓您自行在建置流程中將它們放入指令碼：以任何掃描器讀取指令碼時會誤以為是真實端點的字串形式呈現即可。由於該檔案只是純 JSON，您也可以手動編輯其中的路徑（若格式毀損無法讀取，`shieldon:doctor` 會提示）。

### Ziggy 與 Wayfinder

陷阱路由沒有命名（route name），因此 Ziggy 的 `@routes` 與 Wayfinder 的具名路由絕不會將它們列在頁面上；取而代之的是它們會標記上 `_shieldon_trap` 這個路由預設值。若您有自行開發列舉所有路由路徑的工具，請排除帶有該預設值的路由。Wayfinder 還會為每個控制器產生一個 action 檔案，而 `HoneypotController` 的檔案中會以直白的名稱包含陷阱路徑：請勿匯入該檔案（也不要使用針對 `Shieldon` 命名空間的 barrel 匯出），或是在執行 `php artisan wayfinder:generate` 後刪除 `resources/js/actions/Shieldon`。

## 管理陷阱

`shieldon:honeypot list` 可檢視所有陷阱；若應用程式後來新增了與陷阱重疊的路由，`shieldon:honeypot check` 會回報失敗；`shieldon:doctor` 會顯示目前的陷阱數量，或提示誘捕陷阱尚未設定。若要輪替更換陷阱，請執行 `generate --force`，重新建置前端資源並將兩者一同部署。當陷阱檔案被新建或修改時，檢測階段在下一筆請求就會讀取新內容，但若啟用了路由快取，在您重新執行 `php artisan route:cache`（並重啟 Octane worker）之前，實際註冊的陷阱路由仍會是快取中的舊版本。

Laravel 比對路由時會區分大小寫，因此針對 `/api/v2/...` 陷阱發出的 `/API/V2/...` 請求，只有在 `shieldon` 中介層套用於所有請求的情況下才會進入防火牆；其餘情況則會如同任何未知路徑一樣直接回應 404。即使此階段處於關閉狀態，陷阱路由仍會註冊並回應 404。

## 在管線中的順序

`HoneypotRule` 位於 `shieldon.stages` 且預設為開啟；若沒有陷阱檔案，它每次請求只會執行一次 `stat()` 檢查，不做其他動作。請依照預設配置將它置於 IP 規則、資料庫儲存規則與受信任爬蟲的下方（否則[順序檢查](rule-components.md)會發出警告）：如此一來，允許清單中的位址以及會算繪指令碼並跟隨其中 URL 的受信任爬蟲，便能直接略過誘捕陷阱。

若某個用戶端宣稱擁有爬蟲的 User-Agent，但受信任爬蟲階段無法驗證其身分（例如查詢預算已耗盡或 DNS 查詢失敗），該用戶端最多只會被封鎖 10 分鐘；若受信任爬蟲階段處於關閉、排在誘捕陷阱下方，或 `deny_impostors` 設為 `false`，系統就不會檢查其宣稱的身分，並會視同一般用戶端予以封鎖。已經處於暫時封鎖中的訪客若請求陷阱，會如同造訪其他頁面一樣收到驗證挑戰頁面：必須等該次暫時封鎖結束後才會進入陷阱的封鎖邏輯。在將您自己的監控服務或弱點掃描器指向網站之前，請先將它們加入允許清單。

## 延伸閱讀

- [掃描器探測](scanner-probes.md)：另一個針對正常訪客絕不會請求的 URL 進行封鎖的階段。
- [封鎖跨站請求](cross-site-bans.md)。
- [Artisan 指令](artisan.md)：`shieldon:honeypot`。
