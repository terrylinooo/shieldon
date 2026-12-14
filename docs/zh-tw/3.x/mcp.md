# AI 代理與 MCP

[所有文件](README.md)

Shieldon 在 `{panel.path}/mcp`（`/shieldon/mcp`）提供了一個 [MCP](https://modelcontextprotocol.io)（Model Context Protocol）伺服器，讓 Claude Code 等 AI 代理或其他 MCP 用戶端能夠查看防火牆攔截了哪些請求與原因，並在您允許的情況下封鎖、解除封鎖位址，或將封鎖清單推送到邊緣防火牆。它使用與 [REST API](api.md) 相同的 API 金鑰登入，且能執行的操作絕不會超過該金鑰的授權範圍。本頁介紹如何開啟此伺服器、為代理建立金鑰、可用工具、人工核准機制、硬性限制，以及如何連接用戶端。

## 開啟伺服器

此伺服器建置於官方的 [laravel/mcp](https://github.com/laravel/mcp) 套件（`^1.4`）之上，Shieldon 將其列為建議安裝套件但非強制依賴：

```bash
composer require laravel/mcp
```

安裝該套件後端點即會啟用；若未安裝套件，或設定了 `SHIELDON_MCP_ENABLED=false`（`shieldon.mcp.enabled`），則不會註冊 `/mcp` 路由。升級 Shieldon 後請記得執行 `php artisan migrate`：待核准的請求會儲存在 `shieldon_approvals` 資料表，且金鑰資料表會新增兩個欄位。

路由是否註冊是在路由載入階段決定的。如果您的應用程式有快取路由（大多數正式環境都會執行 `php artisan route:cache` 或 `optimize`），請在安裝 `laravel/mcp` 或修改 `SHIELDON_MCP_ENABLED` 後重新執行該指令；若設定也有快取，修改 `.env` 後請先執行 `php artisan config:clear`（或 `config:cache`）。如此一來，面板的「API 金鑰」頁面與「系統狀態」頁面才能從快取路由中正確偵測端點，不會誤判或顯示「快取的路由裡沒有」。

與 REST API 相同，此端點是無狀態的：不使用 Session、Cookie 或 CSRF Token，每次請求皆須帶入金鑰（`Authorization: Bearer shd_...`），適用該金鑰的每分鐘請求上限，且在沒有面板金鑰的 gate 模式下不提供此功能。`shieldon.mcp.middleware` 會在驗證金鑰前執行。

## 在面板中檢視

面板的 **API 金鑰** 頁面包含一張 **連接 AI 代理（MCP）** 卡片（可點擊頁面頂端的按鈕快速跳轉），其中顯示：

- 目前安裝站台的端點網址，依據存取面板的網址及 `shieldon.panel.path`（和 `shieldon.panel.domain`）組成；
- 伺服器目前的狀態：可以使用、已由 `SHIELDON_MCP_ENABLED=false` 關閉、等待安裝 `laravel/mcp`（附帶可執行的 `composer require` 指令），或不在快取的路由中；
- 建議的金鑰設定方式（見下文）、各項工具及其所需的授權範圍，以及可直接複製的 Claude Code 指令與 `mcpServers` 設定區塊（金鑰位置以 `shd_YOUR_KEY` 佔位）。

建立新金鑰後，系統會立即顯示已填入該把新金鑰的相同指令與設定區塊。這也是唯一一次看到完整金鑰的機會：Shieldon 只保留金鑰的雜湊值，關閉卡片後即無法再次查看。

面板右上角的 **API 文件** 連結（具備 `api_keys:view` 權限者可見）中的 **MCP** 分頁是完整參考文件：內容包含端點位址與啟用狀態、傳輸方式（Streamable HTTP）與金鑰標頭、用戶端設定、防護措施與硬性限制、伺服器提供給代理的操作指示，以及每個工具的標題、說明、參數（名稱、型別、是否必填、說明）、所需授權範圍、是否為寫入操作、`dry_run` 與核准機制。這些內容直接由伺服器本身的定義（`Shieldon\Laravel\Enums\McpTool`，即伺服器註冊的工具清單）動態產生，因此即使尚未安裝 `laravel/mcp` 也能瀏覽工具與參數列表，並會提示缺少哪個套件。參數的完整中繼資料需要 Laravel 12.41 或更新版本；若使用較舊版本的 Laravel，該分頁也會顯示提示。分頁介面會依面板語言顯示，提供給代理讀取的內容則維持英文。

## 為代理建立金鑰

在面板的 [API 金鑰](api.md)頁面建立金鑰，步驟與腳本用金鑰相同：

1. 以代理名稱及其執行環境命名（例如「Ada 筆電上的 Claude Code」），讓稽核紀錄與「待核准」頁面能清楚辨識是誰提出的要求。
2. 僅勾選您希望代理使用之工具所需的權限範圍（見下文）。預設只會勾選檢視權限，因此未額外勾選的新金鑰只能讀取。
3. 保持勾選**寫入需要人工核准**（預設值）。如此一來，代理發出的封鎖、解除封鎖與同步操作都會先停留在「待核准」頁面，等待人員核准後才會執行。
4. 將有效期限設短一點；若來源位址固定，請填入允許的位址；也可視需要將**每小時封鎖數**設得比預設值更低。

建議的配置方式是建立一把具備讀取權限，並加上 `rules:create`（視需要加上 `rules:delete` 或 `edge:sync`）且開啟人工核准的金鑰：代理可以自行調查狀況並提出建議變更，最後由人員做決定。只有當您完全信任代理能獨立執行時才取消勾選人工核准，即使取消勾選，下方的硬性限制依然生效。

寫入需要人工核准的金鑰在 REST API 上僅能讀取：待核准佇列專屬於 MCP 伺服器，因此同一把金鑰無法改用 `curl` 繞過核准機制進行寫入。嘗試透過 REST API 寫入時，伺服器會回傳 403、`error.approval_required: true` 及說明訊息拒絕該請求。

## 工具列表

| 工具 | 功能說明 | 所需範圍 |
|---|---|---|
| `get_dashboard` | 取得最近一天與指定天數內防火牆攔截的統計、目前的規則數與設定摘要 | `dashboard:view` |
| `search_logs` | 依時間由新到舊分頁查詢防火牆紀錄，可依位址、處置動作、原因與時間篩選 | `logs:view` |
| `list_rules` | 列出已儲存的允許與封鎖規則，包含到期時間與在邊緣防火牆的狀態 | `rules:view` |
| `check_ip` | 查詢某個位址目前的狀態，以及金鑰是否允許封鎖該位址 | `rules:view` |
| `explain_ip` | 說明某個位址為何被攔截：對應的規則（由誰或哪個過濾器建立、生效與到期時間）及最新幾筆紀錄，並整理為一句摘要 | `rules:view`、`logs:view` |
| `get_edge_status` | 查看各邊緣防火牆的狀態、設定問題與最近一次同步紀錄（絕不回傳憑證） | `edge:view` |
| `ban_ip` | 封鎖目前尚未有規則的位址，可指定 `seconds` 秒數或永久封鎖 | `rules:create` |
| `unban_ip` | 解除封鎖，除非將 `reset_counters` 設為 false，否則會一併重設過濾器計數 | `rules:delete` |
| `sync_edge` | 立即將永久封鎖的同步作業排入佇列推送至邊緣防火牆 | `edge:sync` |

伺服器只會向代理列出該金鑰有權使用的工具，並在每次呼叫時重新檢查權限範圍，因此當所屬帳號的權限縮減時會立即同步生效。這些工具底層直接呼叫面板的控制器與 Core Actions，確保代理看到的資料與面板一致，變更操作也經過完全相同的檢查。

### 寫入工具

每個寫入工具皆接受以下參數：

- `dry_run`：設為 `true` 時只會回報該呼叫將執行什麼操作（`would`）、是否需要等待核准，以及若是封鎖操作則顯示該金鑰本小時還剩餘多少封鎖額度，不會做任何實際修改。試跑不會留下任何紀錄。
- `note`：代理說明原因的文字（最多 500 字元），會顯示給負責核准的人員查看。

執行結果會回傳 `status: "done"` 與已完成的操作內容；若金鑰設定為寫入需要人工核准，則會回傳 `status: "pending"`、請求 ID 與失效時間：此時尚未對系統做出任何變更，代理也不應重複提出相同請求。

若操作遭拒（例如觸及硬性限制、該位址已有規則、無封鎖可解除、未開啟任何邊緣防火牆），工具會回傳錯誤並附上明確原因，讓代理能據此調整後續處理。

## 待核准

![待核准頁面：列出 AI 代理透過 API 金鑰提出的待處理請求，包含建議變更內容、代理說明的理由、金鑰名稱、請求時間與來源位址、失效時間，以及核准或拒絕按鈕。](../../images/panel-approvals.png)

面板的「待核准」頁面（`approvals:view`）會列出所有代理提出的請求：包含以文字描述的變更內容、代理說明的理由、使用的金鑰、請求的時間與來源位址，以及請求失效時間。核准請求（需具備 `approvals:update` 以及該變更本身對應的權限，確保沒有人能核准自己無權執行的操作）會立即執行變更，並以核准人員的名義寫入紀錄；拒絕請求則不會執行任何動作。每筆請求只能做出一次決定。操作員與管理員的預設權限可核准請求；檢視者僅能查看列表。

您不需要一直盯著這個頁面看：每當有新的請求進入時，系統都會透過[警示通知管道](alerts.md)發送通知，內含金鑰名稱、變更內容、目標位址、代理說明的理由，以及前往「待核准」頁面的連結。此通知對應 `approval_requested` 事件，預設為開啟；若要停止發送，請在設定檔或面板設定頁面的 `notifications.events` 中將其移除。這類通知不受節流限制，因為每一筆都在等待人工決定。通知中的連結是依據 `app.url` 產生的，若應用程式部署於子目錄下，請確保 `app.url` 包含該子目錄路徑。此外，每次收到請求也會派發 `Shieldon\Laravel\Events\ApprovalRequested` 事件，方便您掛載自訂監聽器。如果沒有設定任何通知管道，系統不會寄出任何通知，請求可能會在無人察覺的情況下過期失效，因此發放需要人工核准的金鑰前請務必先設定好通知管道。

同一把金鑰同時最多只能有 50 筆等待中的請求（經核准、拒絕或失效後即釋出名額），系統會透過鎖（Lock）計算數量，避免併發送出的請求繞過此限制。該鎖儲存在設定用的快取存放區（cache store），在多台伺服器環境中必須是所有伺服器共用的存放區，例如 Redis 或資料庫（file 僅適用於單台主機；絕不可使用 array）。

已核准的請求在實際執行前會再次進行檢查：該金鑰必須依然存在、未過期且仍持有對應範圍，同時變更本身仍必須有效（包含硬性限制檢查）。若不符合條件，該請求會被標記為執行失敗、不會對系統做任何變更，並在頁面上顯示失敗原因。若請求在 `shieldon.mcp.approval_minutes`（預設 1440 分鐘，即一天）內未決定，將會自動失效。`shieldon:prune` 會刪除已決定或失效超過 `shieldon.mcp.approval_retention_days`（預設 30 天）的請求；稽核紀錄仍會保留所有決定歷程。

## 硬性限制

無論是在 MCP 伺服器還是 REST API，任何金鑰、授權範圍或人工核准都無法突破以下硬性限制。任何金鑰皆絕不可封鎖：

- 私有或保留 IP 範圍（RFC 1918、迴路位址、連結本地位址、文件範例用位址及其他特殊用途範圍，涵蓋 IPv4 與 IPv6）；
- `shieldon.edge.never_block` 中列出的位址：例如伺服器自身位址、負載平衡器或辦公室位址；
- 已允許的位址，包含設定中的允許清單或已建立的允許規則；
- 經 DNS 驗證的可信賴爬蟲，包含搜尋引擎或社群網路爬蟲（`TrustedBotRule`），無論 `edge.skip_trusted_bots` 如何設定皆然。

若上述清單無法讀取，所有透過金鑰發出的封鎖請求都會被拒絕，直到恢復正常讀取為止。此外，每把金鑰每小時最多只能執行 `shieldon.api.bans_per_hour`（預設 20）次封鎖，或是該金鑰個別設定的次數（0 到 1000；設為 0 表示完全不能封鎖）；超過上限後，在該小時結束前的封鎖請求皆會被拒絕（在 REST API 會回傳 429 與 `Retry-After`）。試跑（`dry_run`）不計入次數。當開啟人工核准時，每次提出封鎖請求的當下就會計入一次額度，無論該請求稍後是被核准、拒絕還是過期失效：此限制同時也限制了代理每小時能提出多少次封鎖建議。人員直接在面板中手動封鎖不受這些硬性限制約束：人員可以清楚看見自己正在封鎖什麼對象。

`check_ip` 可讓代理事先確認某個位址是否受到保護（`never_banned_by_keys`），避免無謂的嘗試。

## 稽核紀錄

透過 MCP 伺服器執行的每一項變更都會以該金鑰的名義（包含公開 ID、金鑰名稱與所屬帳號）寫入[稽核紀錄](admin-panel.md)：包括封鎖、解除封鎖或同步本身、每次請求核准（`approvals.request`），以及每次因硬性限制遭拒的封鎖（`rules.ban_refused`）。核准或拒絕的決定會記錄在做出決定的人員名下（`approvals.approve`、`approvals.reject`、`approvals.approve_failed`），而核准後執行的變更也會註明其來源請求。

## 連接用戶端

此端點採用 MCP 的 Streamable HTTP 傳輸協定。在本機以外的環境使用時請務必使用 HTTPS，因為金鑰是透過 HTTP 標頭傳送的。

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

或是將設定寫入專案的 `.mcp.json`，並從環境變數讀取金鑰，避免將金鑰提交進版本控制庫：

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**其他用戶端。** 任何支援 Streamable HTTP 且可傳送自訂標頭的 MCP 用戶端都能以相同方式連線：使用上述網址與 `Authorization: Bearer shd_...`。若用戶端僅支援 stdio，則可透過如 `mcp-remote` 等橋接工具連線（請透過環境變數傳遞標頭，且冒號後方不要留空白，因為部分用戶端會依空白切割參數）：

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

設定完成後，您就可以直接向代理提問，例如：「Why was 203.0.113.7 blocked yesterday?」或「Look at what was blocked in the last hour and propose bans for the worst offenders.」。在開啟人工核准的情況下，這些建議封鎖會出現在「待核准」頁面等待您核准。

## 妥善保管金鑰

- 請將金鑰視為密碼妥善保管：存放在環境變數或密鑰管理服務中，絕不要放入會提交到版本控制的檔案。`shd_` 前綴可協助密鑰掃描工具偵測外洩的金鑰；一旦發現外洩，請立即在「API 金鑰」頁面將其撤銷使其失效。
- 為每個代理與每台機器分別建立專屬金鑰，如此一來撤銷其中一把時只會影響該代理，稽核紀錄也能明確區分彼此。
- 代理會讀取不受信任的外部文字（例如紀錄中的路徑、User-Agent）；開啟人工核准後，即使紀錄中被注入了惡意提示詞（Prompt Injection），最壞情況也只會提出一個仍須經過人工審閱的變更請求。

## 延伸閱讀

- [REST API](api.md)：透過 HTTP 使用相同金鑰與操作。
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog)：給貢獻者參考的工具目錄與 API 文件建構架構。
