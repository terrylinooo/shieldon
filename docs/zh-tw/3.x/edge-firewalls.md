# 邊緣防火牆

[所有文件](README.md)

Shieldon 負責決定誰該被封鎖；邊緣防火牆（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）則能在這些用戶端抵達伺服器前就將其攔截。本頁說明哪些項目會被推送、哪些絕不會被推送、如何在 Laravel 與管理面板的「邊緣防火牆」頁面進行設定、各家供應商的設定步驟與限制，以及如何在邊緣服務後方讀取用戶端的真實 IP 位址。若不在 Laravel 環境中使用，請參閱[不使用 Laravel](without-laravel.md)；關於同步設計細節，請參閱 [EDGE.md](../../3.x/design/EDGE.md)。

- [會推送哪些項目](#會推送哪些項目)
- [不會推送哪些項目](#不會推送哪些項目)
- [同步的運作方式](#同步的運作方式)
- [設定方式](#設定方式)
- [邊緣防火牆頁面](#邊緣防火牆頁面)
- [供應商](#供應商)
- [邊緣防火牆後方的真實用戶端 IP](#邊緣防火牆後方的真實用戶端-ip)

## 會推送哪些項目

- **永久封鎖與手動封鎖**：所有手動封鎖（無論是否設有到期時間）、由暫時封鎖升級而成的永久封鎖，以及階段所要求的無期限封鎖（例如[蜜罐](honeypot.md)與[掃描器探測](scanner-probes.md)所觸發的封鎖）。階段所要求但帶有到期時間的封鎖不會被推送：這類規則會造成邊緣清單頻繁變動，並可能將手動封鎖擠出上限之外。
- **暫時封鎖留在應用程式內。** 防火牆會對這些訪客要求驗證，只要解開驗證碼就能解除封鎖；如果在邊緣層就直接丟棄連線，訪客將永遠無法完成驗證。
- **手動封鎖優先，其次為最新封鎖，最多推送至上限為止**（`SHIELDON_EDGE_MAX_ENTRIES`，預設 1,000 筆），確保自動封鎖絕不會取代手動封鎖的位置。超過上限的較舊封鎖仍會保留在應用程式防火牆中，繼續拒絕該用戶端。請將此上限控制在供應商允許的限制內（參閱各[供應商](#供應商)說明）。

## 不會推送哪些項目

當項目與以下任何位址重疊時，絕不會被推送：

- 特殊用途網段：私有網路（private）、迴環位址（loopback）、鏈路本地（link-local）、CGNAT、文件範例、基準測試、多播（multicast）及保留位址空間；
- `shieldon.edge.never_block`：您列出的位址與網段，例如伺服器本身的位址、負載平衡器與辦公室網路；
- 目前生效的 IP 允許清單（設定值與設定檔皆包含）；
- 經 `TrustedBotRule` 驗證通過的爬蟲（`edge.skip_trusted_bots`，預設開啟）。

## 同步的運作方式

每次執行都會讀取供應商的現有清單，與應存在的封鎖項目比對後套用差異，因此解除封鎖與過期的項目會從清單移除，而先前失敗的執行、供應商異常或人工修改都會在下一次執行時自動修正。Shieldon 會移除任何非由它寫入的項目，因此**請為 Shieldon 建立專用的獨立清單**，並由單一 WAF 規則套用封鎖。即使供應商發生斷線，也絕不會拖慢請求速度：這些同步工作完全不會在請求處理路徑上執行，也不需要安裝任何雲端 SDK。

## 設定方式

您可以在管理面板的[邊緣防火牆頁面](#邊緣防火牆頁面)中設定供應商（開啟供應商、填入欄位、「Test connection」、「Sync now」），或在 `.env` 中指定供應商與其憑證：

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

其他供應商的環境變數名稱遵循相同規則（`SHIELDON_EDGE_AWS_*`、`SHIELDON_EDGE_GOOGLE_*`、`SHIELDON_EDGE_AZURE_*`），並與[供應商](#供應商)章節中的欄位一對一對應：例如 `shieldon.edge.providers.aws.region` 對應 `SHIELDON_EDGE_AWS_REGION`。`config/shieldon.php` 列出了所有設定鍵。若某個供應商無法建立實例，錯誤訊息會指明出錯的設定鍵（如 `shieldon.edge.providers.cloudflare.list_id`），而其他供應商仍會正常同步。`never_block` 可填入單一 IP 位址與 CIDR 網段。

檢查設定狀態，並預覽同步會進行哪些變更：

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` 會在不改動任何資料的前提下驗證憑證與權限；`doctor` 同時還會檢查清單中的每個供應商是否能正常建立、排除清單、筆數上限、模擬執行模式、佇列狀態與上次執行紀錄。

接著設定排程任務，所有伺服器共用一次排程即可：

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` 需要所有伺服器共用同一個預設快取儲存區；請參閱[在多台伺服器上執行](several-servers.md)。

### 同步指令與佇列同步

- `php artisan shieldon:edge-sync [--dry-run]` 會協調並同步所有已列出的供應商，為每個供應商輸出一行摘要（`+added -removed`、保留數、排除數、超出上限數；加上 `-v` 可列出詳細變更），若有任一供應商失敗則以結束代碼 1 退出。
- 啟用 `edge.sync_on_change`（預設開啟）時，每當發生永久封鎖、解除永久封鎖、新增允許清單、變更設定中的允許清單（`rules.ip.allow`）、封鎖升級，或清除過期規則且移除了規則時，系統會在 `edge.delay` 秒（預設 10 秒）後將同步工作排入佇列；短時間內的大量封鎖只會排入一個工作。該工作不會重試，因為排程會自動收斂狀態。若佇列服務中斷，錯誤會回報給例外處理常式，絕不會讓觸發封鎖的請求失敗。請務必執行佇列工作程式：在 `sync` 連線上，觸發封鎖的請求會直接等待供應商回應。
- 指令與佇列工作會共用同一個快取鎖定（`edge.lock_store`，鎖定 30 分鐘），確保兩者絕不會同時執行（在多台伺服器上，僅當 `lock_store` 為各伺服器共用的儲存區如 redis、memcached、database 或 dynamodb 時有效；`shieldon:doctor` 會對 file 與 array 提出警告）。若鎖定忙碌中，指令會跳過本次執行（結束代碼 0），而佇列工作則會在 30 秒後排入一個新工作（除非期間已有封鎖排入了新工作）。
- 啟用 `edge.dry_run` 會讓每次同步都像 `--dry-run` 一樣僅回報將發生的變更。
- 對供應商的 API 呼叫會透過 Laravel 的 HTTP 用戶端進行（因此測試中可使用 `Http::fake()`），不跟隨重新導向，逾時時間為 `edge.timeout` 秒（預設 10 秒）。
- 每次執行都會紀錄於資料庫（`shieldon_edge_syncs`、`shieldon_edge_entries`；模擬執行則不紀錄）。管理面板的儀表板會顯示每個供應商的最後一次執行狀態，規則頁面上的每筆永久封鎖也會顯示它是否已同步至邊緣（已套用、部分套用、等待下次同步，或被排除在外及原因，例如被排除條件擋下或供應商不支援，如沒有設定 AWS IPv6 集合的 IPv6 封鎖）。`GET {panel.path}/api/edge` 會回傳相同資訊。

## 邊緣防火牆頁面

![邊緣防火牆頁面：總覽與各供應商的分頁、顯示 Cloudflare 與 AWS 已同步並附有其持有位址連結的同步狀態資料表，以及邊緣網路範圍資料表。](../../images/panel-edge.png)

管理面板的 **Edge firewalls** 頁面（檢視需 `edge:view` 權限，儲存需 `settings:update` 權限）無需重新部署即可設定相同項目：各供應商的開關（`edge.drivers`）、`dry_run`、`sync_on_change`、`skip_trusted_bots`、`max_entries`、`never_block`，以及各供應商的所有欄位（`edge.providers.<provider>.<field>`）。`delay`、`timeout`、`lock_store` 與 `queue` 僅從設定檔讀取。其規則與設定頁面相同：

- 在此儲存的值會從下次同步起覆蓋 `config/shieldon.php` 與 `.env` 中的設定，無需重新部署；「Use config value」會清除該筆覆蓋值並恢復讀取設定檔。每個欄位都會顯示目前數值的來源。若啟用了 `sync_on_change`，儲存變更本身就會排入一次同步。
- 當供應商因缺少欄位或格式錯誤而無法建立實例時，將拒絕開啟該供應商，並在欄位旁顯示錯誤訊息。
- 憑證欄位（`cloudflare.api_token`、`aws.secret_access_key`、`aws.session_token`、`google.credentials`、`azure.client_secret`）為唯寫（write-only）：僅以 `APP_KEY` 加密儲存，絕不會回傳給瀏覽器、寫入日誌或出現在任何訊息中。檢視憑證是否已設定及來源需要 `edge_credentials:view` 權限；修改憑證需要 `edge_credentials:update` 權限及近期的[密碼確認](panel-accounts.md)。介面提供「Enter / Replace」、「Clear」（清除憑證，即使 `.env` 中有值也不使用）與「Use config value」選項。Google 金鑰必須是 JSON 內容本身（貼上或從檔案載入）；金鑰檔案路徑僅能從 `config/shieldon.php` 讀取，以免管理面板使伺服器去讀取任意本機檔案。
- 輪替 `APP_KEY` 後，除非將舊金鑰列入 `APP_PREVIOUS_KEYS`，否則已儲存的憑證將無法解密：這些供應商會回報「stored encrypted with another key」，而 `shieldon:doctor` 會列出需要重新輸入的設定項目。
- **Test connection**（`edge:test` 權限，每分鐘 10 次）會依據已儲存的設定建立供應商實例（不論該供應商是否開啟）並讀取其清單，回傳目前已持有的項目數量或安全的錯誤訊息。**Sync now**（`edge:sync` 權限，每分鐘 6 次）會立即排入同步，與封鎖觸發的同步相同，因此同樣套用 `dry_run` 與鎖定機制；在 `sync` 連線上則會在頁面收到回應前同步執行完畢。
- 受信任代理預設集（`shieldon.trusted_proxies.preset`）在此僅供唯讀檢視：此設定在每個處理程序生命週期內只讀取一次，若設定了錯誤的邊緣服務，會導致所有訪客都變成邊緣節點本身的 IP。

此頁面上的所有變更皆會記錄在[稽核日誌](admin-panel.md)中。

### 各供應商持有的項目

![Cloudflare 封鎖的位址：清單所反映的同步時間、用來封鎖並推送位址的表單、標記為下次同步時移除並附有規則頁面連結的持有項目，以及等待中與排除項目的分頁。](../../images/panel-edge-blocklist.png)

同步狀態中的「View addresses」會為每個已開啟的供應商列出其在最後一次同步後持有的項目。資料是從系統紀錄的同步結果中讀取，並在伺服器端進行搜尋與分頁，絕不會直接向供應商查詢，因此即使供應商持有數萬筆項目也不會一次全部傳送。項目依位址字串順序排列（固定順序以確保分頁穩定，但 IPv4 與 IPv6 會交錯）；搜尋支援部分位址比對，完整位址則會先轉為標準格式（搜尋 `2001:0DB8::1` 可找到 `2001:db8::1/128`）。共有三個分頁：

- **Held**：供應商在頁面顯示之同步時間點後所持有的項目，每筆均顯示對應的永久封鎖資訊（原因、開始時間、前往規則頁面的連結）以及下次同步的處置方式：保留，或「Removed at next sync」並附上原因（已無永久封鎖、觸及排除條件如 `never_block`，或超出上限）。
- **Waiting**：供應商尚未持有的永久封鎖。
- **Kept off**：下次同步將會排除的永久封鎖，並附上排除原因。

您的永久封鎖清單始終是推送內容的唯一資料來源，因此在此處做的變更都會直接修改永久封鎖規則：

- **Add address**（`edge:create` 權限）會像在規則頁面一樣永久封鎖一個位址。由於規則只保存單一 IP 位址，因此會拒絕網段（若要將網段排除在邊緣之外，請使用 `never_block`）；若該位址已存在規則，則會回傳 409，請前往規則頁面修改。
- **Remove**（`edge:delete` 權限）可針對單筆或最多 100 筆選取項目操作，執行前會先詢問處理方式：解除封鎖（並重置過濾器計數，與規則頁面相同），或在網站上保留封鎖並將這些位址加入 `never_block`。選擇後者時，執行階段設定會保存包含設定檔在內的完整生效清單，因此之後若修改 `config/shieldon.php` 中的 `never_block`，必須先點擊「Use config value」才會生效；對話框中也會對此做出說明。

上述兩種操作都會寫入資料庫、觸發常規事件（`IpBanned`、`IpUnbanned`、`SettingsUpdated`）、寫入稽核日誌，並在啟用 `sync_on_change` 時排入一次同步；在同步完成前，項目會顯示為等待中或「Removed at next sync」。這些變更操作每分鐘限制為 30 次。

### 邊緣網路範圍

**Edge network ranges** 卡片會顯示每組[受信任代理預設集](#邊緣防火牆後方的真實用戶端-ip)實際信任的 IP 範圍（以各伺服器讀取的為準：資料庫中的副本，或 Shieldon 內建的範圍）：包含是否為目前使用中的預設集、來源資訊（內建、於某日更新，或由管理員於某日編輯，附帶來源網址）、IPv4 與 IPv6 範圍各有多少筆，以及當儲存的副本無法使用時的具體原因。每個邊緣服務的清單皆可進行搜尋與分頁、檢查某個位址是否在範圍內，並編輯該資料庫副本：

- **Add ranges**（`edge:create` 權限）：除了需符合供應商清單的遮罩寬度限制（不可為 `0.0.0.0/0`，也不可寬於該邊緣服務本身擁有的範圍）外，私有、迴環、文件範例或其他特殊用途網段也會被拒絕，因為沒有任何邊緣服務會從這類網段連線，信任它們會讓任何人都能偽造自己的用戶端 IP。您自己的負載平衡器應填入 `shieldon.trusted_proxies.proxies`。
- **Remove**（`edge:delete` 權限）會先進行確認，且至少必須保留一個範圍。
- **Refresh**（`edge:update` 權限，每分鐘 6 次）會從網路擷取 Cloudflare 或 AWS 公佈的清單（Azure 的檔案每週都會變換網址：請改用 `shieldon:edge-ranges azure --file`；Google 則沒有公開機器可讀清單）。
- **Reset**（`edge:update` 權限）會刪除資料庫中的副本，恢復使用內建範圍；只要資料庫中存有副本（包含無法讀取的損毀副本）就會提供此按鈕，方便管理員從面板直接清除壞掉的副本。

編輯操作是基於目前生效的範圍進行修改並整份儲存，並標記編輯日期。重新整理（Refresh）則會以供應商的最新清單取代整份列表，包含先前的人工編輯也會被覆蓋，頁面上對此亦有說明。每次變更都會寫入資料庫與設定快取儲存區，因此所有伺服器在一分鐘內就能取得最新範圍，無需重新部署。新增、移除與重設操作每分鐘限制為 30 次。

## 供應商

支援的供應商名稱為 `cloudflare`、`aws`、`google`（或 `gcp`）與 `azure`。以下各節說明所需的最小權限設定、設定欄位，以及 `max_entries` 應遵守的配額上限。關於各驅動程式與供應商 API 的互動細節，請參閱 [EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider)。

### Cloudflare

使用一個帳戶層級的 **IP 清單（IP list）**，並於每個需要攔截用戶端的網域（Zone）中建立一條 **WAF 自訂規則**。

1. 在帳戶中建立一個 IP 類型的自訂清單（Manage Account > Configurations > Lists），例如命名為 `shieldon_bans`。請勿將它用於其他用途：同步會移除所有非 Shieldon 寫入的項目。
2. 在網域中新增一條 WAF 自訂規則，運算式為 `ip.src in $shieldon_bans`，動作設為 Block（[在運算式中使用清單](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)）。
3. 建立一個僅具備該帳戶 **Account Filter Lists Edit** 權限的 API Token（[items 端點權限說明](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)）。
4. 設定 `cloudflare_api_token`、`cloudflare_account_id` 與 `cloudflare_list_id`（`SHIELDON_EDGE_CLOUDFLARE_*`；兩個 ID 皆為 32 位十六進位字元；List ID 可在儀表板清單頁面的網址中找到，或透過 `GET /accounts/{account_id}/rules/lists` 取得）。

限制（[自訂清單](https://developers.cloudflare.com/waf/tools/lists/custom-lists/)、[方案可用額度](https://developers.cloudflare.com/waf/tools/lists/#availability)、[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)）：

- IP 清單接受 /8 到 /32 的 IPv4 位址與網段，以及 /12 到 /128 的 IPv6 位址與網段；範圍更寬的網段會被拒絕。
- 所有自訂清單合計的項目上限：Free、Pro 與 Business 方案為 10,000 筆，Enterprise 為 500,000 筆；Free 方案僅限 1 個自訂清單。請將 `max_entries` 設為低於「方案上限減去其他清單已使用數量」。
- 每 12 小時最多 1,000,000 次項目變更，以及最多 30,000 次修改項目的 API 請求。每個批次只發送一個請求，因此請保持較大的批次大小：使用預設的 1000 並每五分鐘執行一次時，遠低於上述兩項限制，但若將批次大小設為 1 則可能觸及請求次數上限。
- Cloudflare 文件並未明訂每次請求的項目數量上限；預設批次大小（預設 1000，最大 10,000）為本驅動程式自訂的設定。

### AWS WAF

使用兩個 **IP 集合（IP sets）**，一個為 `IPV4`，一個為 `IPV6`（每個 IP 集合只能存放單一種位址版本），並由 Web ACL 封鎖規則中的 IP set reference statement 參照。單一驅動程式會同時管理這兩個集合，避免任何封鎖回報為不支援；若只提供其中一個集合，另一種 IP 版本的封鎖將被略過並標記為 `unsupported`。

1. 在 Web ACL 所屬的 Region 中建立這兩個空的 IP 集合（若用於 CloudFront，請選擇 `us-east-1` 並使用範圍 `CLOUDFRONT`），例如 `shieldon-v4`（IPv4）與 `shieldon-v6`（IPv6）。請勿將它們用於其他用途。
2. 在 Web ACL 中新增一條規則：針對每個集合設定「IP set」比對條件，動作設為 Block（或使用一條包含兩者 OR 條件的規則）。
3. 為同步作業建立一個僅具備以下政策（Policy）的 IAM 身分（兩個 ARN 可在各自 IP 集合的頁面找到）：

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   當 `aws_scope` 為 `CLOUDFRONT` 時，集合屬於全域範圍，因此 ARN 格式為 `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`（[AWS WAF V2 的動作、資源與條件索引鍵](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)）。
4. 設定 `aws_access_key_id`、`aws_secret_access_key`、`aws_region`、`aws_ipv4_set_name` 與 `aws_ipv4_set_id`、`aws_ipv6_set_name` 與 `aws_ipv6_set_id`，以及 `aws_scope`（`REGIONAL` 為預設值，或 `CLOUDFRONT`）（`SHIELDON_EDGE_AWS_*`）。若使用暫時性憑證，請一併設定 `aws_session_token`；由於暫時憑證會過期，執行同步的環境必須負責更新它們。

支援商業區域與 GovCloud（`us-gov-*`）區域（[AWS WAF 端點](https://docs.aws.amazon.com/general/latest/gr/waf.html)）；中國區域（`cn-*`）與隔離區域（`*-iso*-*`）會被視為 `aws_region` 設定錯誤而遭拒絕。位址會以 CIDR 表示法（`192.0.2.44/32`）送出；除了 `/0` 以外的所有網段皆可接受。

限制（[AWS WAF 配額](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)）：每個 IP 集合固定最多容納 10,000 個 CIDR 表示法位址（驅動程式會拒絕寫入超過此數量的項目，因此請將 `max_entries` 保持在每種 IP 版本 10,000 筆以內）；每個帳戶與 Region 預設最多 100 個 IP 集合；每個帳戶與 Region 對 Update 操作限制每秒 1 次呼叫、對 Get 操作限制每秒 5 次呼叫，而批次大小設為 10,000（預設值亦為最大值）可確保同步遠低於此速率限制。

### Google Cloud Armor

Cloud Armor 安全性政策規則單條僅能容納 10 個網段（[配額說明](https://docs.cloud.google.com/armor/quotas)），因此封鎖項目會推送到由一條拒絕規則參照的 Network Security **位址群組（address groups）**。每個群組在建立時即固定為 IPv4 或 IPv6 及固定容量（[概觀](https://docs.cloud.google.com/armor/docs/address-groups-overview)），因此驅動程式可管理兩個群組，每種版本一個（也可省略其中一個）。位址群組需要 **Cloud Armor Enterprise**，且僅適用於全域後端安全性政策（global backend security policies）。驅動程式使用服務帳戶金鑰進行簽章驗證，這需要 PHP 的 openssl 擴充套件。

設定步驟（[設定位址群組](https://docs.cloud.google.com/armor/docs/address-groups-using)）：

1. 啟用 Network Security API（`networksecurity.googleapis.com`）。
2. 建立位址群組，例如：

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. 在後端安全性政策中新增一條拒絕規則，運算式為 `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`。
4. 建立一個服務帳戶與其 JSON 金鑰，並在專案層級授予一個自訂角色，僅包含 `networksecurity.addressGroups.get`、`networksecurity.addressGroups.update` 與 `networksecurity.operations.get` 權限（即 [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get)、[addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems) 與 [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems) 文件所列的權限，以及讀取其啟動的非同步作業狀態）。預定義的 Compute Network Admin 角色雖也可運作，但授予的權限過多。
5. 設定 `google_credentials`（JSON 金鑰內容本身，或存放該金鑰且僅供同步程序讀取的檔案路徑）、`google_ipv4_group` 及／或 `google_ipv6_group`，以及選填的 `google_project_id`（預設為金鑰內的 `project_id`）和 `google_location`（`global`）（`SHIELDON_EDGE_GOOGLE_*`）。

限制（[配額說明](https://docs.cloud.google.com/armor/quotas)）：單一群組最多可容納建立時設定的容量，上限為 150,000 個 IPv4 網段或 50,000 個 IPv6 網段；單次 API 呼叫最多變更 50,000 個 IPv4 或 20,000 個 IPv6 網段，因此批次大小（預設 1000）上限為 20,000。所有專案範圍群組的總容量也會計入每個專案與每個組織的總配額，其中每個 IPv6 網段會佔用 3 倍配額。請將 `max_entries` 控制在群組容量之內；若超過容量，Google 會拒絕變更並在結果中回報錯誤。

### Azure WAF

在 **Front Door** 或 **Application Gateway** WAF 原則中使用帶有 `IPMatch` 條件的自訂規則。驅動程式會接管名為 `{prefix}1`、`{prefix}2`、...（預設為 `ShieldonBans1`、...）的規則，優先順序從 `azure_first_priority` 往上遞增（預設為 90 到 99），並原封不動保留該原則中的所有其他規則與設定。每條規則最多容納 600 個網段，因此封鎖清單會依需要拆分為多條規則，最多至 `azure_max_rules` 條（預設 10 條）。

1. 建立（或選取）與 Front Door 端點或 Application Gateway 關聯的 WAF 原則。請保留 `azure_first_priority` 到 `azure_first_priority + azure_max_rules - 1` 的優先順序區間為空：若有其他規則佔用了其中任何一個優先順序，同步將會拒絕執行。
2. 在 Entra ID 中註冊一個應用程式並為其建立用戶端密碼（client secret），然後僅在該 WAF 原則資源上為其服務主體（service principal）指派一個自訂角色，包含以下權限：
   - Front Door：`Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` 與 `/write`；
   - Application Gateway：`Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read` 與 `/write`
   （[網路權限清單](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)）。
3. 設定 `azure_tenant_id`、`azure_client_id`、`azure_client_secret`、`azure_subscription_id`、`azure_resource_group`、`azure_policy_name`、`azure_policy_type`（`front_door` 為預設值，或 `application_gateway`），以及選填的 `azure_rule_prefix`、`azure_first_priority`、`azure_max_rules`、`azure_values_per_rule`、`azure_match_variable` 與 `azure_ipv6`（見下方說明）（`SHIELDON_EDGE_AZURE_*`；`config/shieldon.php` 列出了從 `.env` 讀取的項目）。

規則比對的位址：

- Front Door 提供 `SocketAddr`（直接連線至 Front Door 的位址）與 `RemoteAddr`（原始用戶端位址，通常取自用戶端可自行改寫的 `X-Forwarded-For`，參閱 [IP 限制規則](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)）。`SocketAddr` 即 TCP 對等端位址，Front Door 會以 `X-Azure-SocketIP` 傳遞它，並附加為 `X-Forwarded-For` 最右側的項目；`RemoteAddr` 則對應 `X-Azure-ClientIP`，而 Microsoft 文件指出該標頭「可由使用者任意覆寫」（[Front Door HTTP 標頭](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)）。驅動程式預設使用 `SocketAddr`，這是遭封鎖用戶端無法自行竄改的位址。`azure_match_variable` 必須與 Shieldon 用來讀取用戶端 IP 的標頭一致：使用 `SocketAddr` 時，請讀取 `X-Azure-SocketIP`（或 `X-Forwarded-For` 最右側項目），切勿讀取 `X-Azure-ClientIP`，否則 Shieldon 會封鎖用戶端偽造的位址，而邊緣規則卻比對另一個位址（偽造的 `X-Forwarded-For` 甚至可能導致他人的位址被封鎖）。`azure` 受信任代理預設集會讀取 `X-Azure-SocketIP`。僅當 Front Door 前方還有受信任代理且 Shieldon 讀取由該代理轉送的位址時，才應設為 `RemoteAddr`。
- Application Gateway 規則只會比對 `RemoteAddr`（連線位址），且其 `IPMatch` 僅支援 IPv4（[自訂規則](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview)）；IPv6 封鎖會被略過並標記為 `unsupported`。
- Front Door 的參考文件未明確說明 `IPMatch` 是否支援 IPv6，因此除非設定了 `azure_ipv6`，否則該處也會略過 IPv6 封鎖；開啟此設定前請先在您的原則上實測，因為寫入被拒絕會連帶導致 IPv4 封鎖也無法同步。

限制（[Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits)、[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)）：兩者每個原則最多皆為 100 條自訂規則，並與您自己的規則共用額度；Front Door 傳統版每條自訂規則（或標準版與進階版每個比對條件）最多 600 個 IP 網段；Application Gateway 每個比對條件最多 540 個 IP 網段（使用 CRS 3.2 或 DRS 時為 600 個）。`azure_values_per_rule` 在 Front Door 預設為 600，在 Application Gateway 預設為 540（最高 600），而 Application Gateway 的優先順序範圍為 1 到 100。驅動程式會拒絕寫入超過 `azure_max_rules × azure_values_per_rule` 筆的項目（預設為 6,000 或 5,400）；請將 `max_entries` 保持在該範圍之內。

## 邊緣防火牆後方的真實用戶端 IP

在邊緣服務後方，所有連線都來自邊緣節點：若未正確設定，所有封鎖都會落在邊緣節點的 IP 上。請將 `SHIELDON_TRUSTED_PROXY_PRESET`（`shieldon.trusted_proxies.preset`）設為對應的邊緣服務，Shieldon 就會從邊緣服務的專屬標頭讀取用戶端位址——但僅在連線確實來自該邊緣服務公佈的 IP 範圍（或 `shieldon.trusted_proxies.proxies` 中列出的代理伺服器）時才會採信，並從右側開始逐層解析 `X-Forwarded-For`。同一時間只能使用一個預設集，因為各邊緣服務傳送的標頭不同。

| 預設集 | 標頭 | 信任的範圍 | 來源 |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Cloudflare 的 IP 範圍 | [HTTP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFront 面向源站的伺服器（`CLOUDFRONT_ORIGIN_FACING`） | [Custom origin behaviour](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json syntax](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google`（或 `gcp`） | `X-Forwarded-For`，扣除負載平衡器本身的位址 | `130.211.0.0/22`、`35.191.0.0/16`、`2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | `AzureFrontDoor.Backend` 服務標籤 | [Front Door headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [origin security](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [service tags download](https://www.microsoft.com/download/details.aspx?id=56519) |

- Google 的負載平衡器會在 `X-Forwarded-For` 尾端附加 `client, load-balancer`，因此預設集只會在遇到來自 Google 範圍的跳點時多略過一個項目；PHP 前方若有您自己的反向代理，並不會讓用戶端位址發生偏移。
- `X-Azure-SocketIP` 是 Front Door 的 `SocketAddr` 規則所比對的位址；用戶端可自行改寫的 `X-Azure-ClientIP` 絕不會被讀取。
- AWS Application Load Balancer 沒有公開的固定 IP 範圍：請將其子網路加入 `proxies`。當同時位於 CloudFront 與 ALB 後方時，預設集會同時信任兩者。
- 各邊緣服務的 IP 範圍會隨 Shieldon 內建發佈，並附有其發佈日期。`php artisan shieldon:edge-ranges [preset]` 會從網路擷取 Cloudflare 與 AWS 的最新清單（或搭配 `--file` 讀取 Azure 的服務標籤檔案，因為 Microsoft 將該檔案置於下載頁面後方），並將其存入資料庫（`shieldon_files` 資料表的一筆資料列），資料庫中的資料會優先於內建資料。所有伺服器都讀取這份資料，因此只需在其中一台伺服器每週執行一次即可。處理請求時會從設定快取儲存區讀取副本（快取未命中時才查表，之後每 `cache_ttl` 讀取一次），而重新整理後會立即寫入快取；常駐執行程序（long-running worker）會在記憶體中保留一分鐘。處理請求期間絕不會發出網路擷取。Google 僅在說明文件中以文字記載其範圍，因此會隨 Shieldon 版本更新而變動。
- 當使用中的範圍已超過 90 天，或資料庫儲存的副本無法讀取／使用時，`shieldon:doctor` 會發出警告。管理面板會顯示並可編輯同一份副本（[邊緣網路範圍](#邊緣網路範圍)）；但之後執行重新整理會覆蓋這些人工編輯。

此設定僅涵蓋 Shieldon 自己的 `Visitor`。Laravel 本身的 `TrustProxies` 與 `Request::ip()` 不會受到影響，因此也請為應用程式的其餘部分進行相應設定（例如在 Cloudflare 後方時信任其範圍並讀取 `CF-Connecting-IP`，或使用對應套件）。若邊緣服務與 PHP 之間還有負載平衡器，請參閱[在多台伺服器上執行](several-servers.md)。

## 延伸閱讀

- [fail2ban](fail2ban.md)：在沒有邊緣服務、由訪客直接連線的單台伺服器上進行封鎖。
- [EDGE.md](../../3.x/design/EDGE.md)：給貢獻者參考的同步架構設計。
- [Artisan 指令](artisan.md)：`shieldon:edge-sync`、`shieldon:edge-ranges`、`shieldon:doctor --edge`。
