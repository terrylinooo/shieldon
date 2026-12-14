# REST API

[所有文件](README.md)

位於 `{panel.path}/api/v1`（`/shieldon/api/v1`）的 REST API 可讓腳本與代理程式讀取並修改面板中的設定與狀態。本頁介紹建立金鑰、呼叫 API、分頁與錯誤格式、限制、OpenAPI 文件，以及面板中的 API 文件頁面。AI 代理也可以透過 [MCP 伺服器](mcp.md)使用相同的金鑰。

## 涵蓋範圍

此 API 可讀取並操作總覽、規則、紀錄、邊緣防火牆（狀態、觸發同步、連線測試、封鎖清單）、目前生效的設定（唯讀）、稽核紀錄，以及[系統狀態頁面](admin-panel.md)的報告（`GET /system`，唯讀，不含網路檢查）。API 一律使用 API 金鑰驗證，不使用 Session：不需要 Cookie，也不需要 CSRF Token。

帳號、API 金鑰、設定與邊緣憑證只能在面板中修改。在面板中修改設定需要 `settings:update` 權限；管理帳號、建立金鑰、修改邊緣憑證以及放寬防護的管線變更，則會要求再次輸入密碼或驗證碼（[sudo 模式](panel-accounts.md)）。管線與規則元件目前尚未納入 API。

若要關閉 API，請設定 `SHIELDON_API_ENABLED=false`（`shieldon.api.enabled`）；若有快取路由，請重新執行 `php artisan route:cache`。`shieldon.api.middleware` 會在驗證金鑰前執行。金鑰屬於面板自有的帳號，因此在 gate 模式下不會提供 API 與 API 金鑰頁面。

## 金鑰

![API 金鑰頁面：包含連接 AI 代理或建立金鑰的按鈕、顯示金鑰所屬帳號、範圍與限制、有效期限及上次使用紀錄的表格，以及 MCP 伺服器端點卡片。](../../images/panel-api-keys.png)

您可以在面板的「API 金鑰」頁面建立金鑰（需具備 `api_keys:create` 權限；若距離上次確認密碼超過 15 分鐘，系統會要求再次輸入密碼）。設定金鑰名稱、有效期限（除非另外指定，預設為 90 天 `shieldon.api.key_days`，上限為 `shieldon.api.max_key_days`，即 365 天；僅擁有者可建立永不過期的金鑰）、選填允許使用此金鑰的 IP 位址或 CIDR 範圍、個別的每分鐘請求上限（最高不超過 `shieldon.api.max_rate_limit`，即 1,000 次），並勾選授權範圍（Scope）。您只能勾選自己持有的權限，且預設僅勾選檢視權限，因此除非您額外授權，否則金鑰預設僅能讀取。建立給 AI 代理使用的金鑰，也可設定寫入操作需經人工核准；請參閱 [AI 代理與 MCP](mcp.md)。

金鑰只會在建立當下顯示一次，並附有複製按鈕：格式為 `shd_` 加上金鑰 ID，接著是其密鑰。Shieldon 只保存密鑰的 SHA-256 雜湊值，因此遺失的金鑰無法取回；請重新建立一把並撤銷舊的金鑰。`shd_` 前綴可讓密鑰掃描工具偵測外洩的金鑰（`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`）。

金鑰的權限絕不會超過其所屬帳號：每次請求都會讀取該帳號的權限，因此一旦帳號失去某項權限，該金鑰也會立即失去對應的範圍。若建立永不過期金鑰的帳號不再是擁有者，該金鑰也會停止運作。刪除帳號時，其名下的所有金鑰會一併被撤銷。頁面會列出每把金鑰的建立帳號、授權範圍（以及帳號失去部分權限後實際剩餘可用的範圍）、到期時間與上次使用紀錄（時間與位址）；撤銷金鑰（`api_keys:delete`）會讓它立即失效。

建立、撤銷金鑰，以及透過金鑰進行的每項變更都會記錄在[稽核紀錄](admin-panel.md)中，並同時標示金鑰名稱與所屬帳號；被拒絕的金鑰請求（密鑰錯誤、已過期、來自未允許的位址，或永不過期金鑰的所屬帳號已非擁有者）同樣會寫入稽核紀錄。

## 呼叫 API

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## 分頁與錯誤

列表端點支援 `page` 與 `per_page`（最多 100 筆），並回傳 `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`。無論發生何種錯誤，回傳格式皆一致：

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | 狀態碼 | 說明 |
|---|---|---|
| `unauthenticated` | 401 | 未提供金鑰，或金鑰被拒絕。 |
| `forbidden` | 403 | 金鑰缺少回應中指出的 `permission` 權限。 |
| `not_found` | 404 | 找不到目標資源。 |
| `method_not_allowed` | 405 | 回應會附帶 `Allow` 標頭，列出該路徑支援的 HTTP 方法。 |
| `conflict` | 409 | 該位址已存在規則。 |
| `invalid` | 422 | 回應會附帶 `fields` 欄位驗證錯誤。 |
| `throttled` | 429 | 回應會附帶 `retry_after` 秒數。 |
| `server_error` | 500 | 絕不會對外顯示例外詳細內容。 |

## 限制

- 除非有個別設定，否則每把金鑰每分鐘最多可發送 `shieldon.api.rate_limit`（60）次請求；回應標頭會包含 `X-RateLimit-Limit` 與 `X-RateLimit-Remaining`。
- 若某個位址在一分鐘內送出 20 次被拒絕的金鑰請求，該分鐘剩餘時間內來自該位址的請求將一律被拒。
- 透過金鑰建立的封鎖會受到 MCP 伺服器的[硬性限制](mcp.md)約束：若違反規則會以 `invalid` 拒絕並附上說明原因的 `refusal`（`reserved`、`never_block`、`allowed`、`trusted_bot`、`unchecked`），或是在超過該金鑰的每小時封鎖上限（`shieldon.api.bans_per_hour`，預設 20，除非另有設定）時回傳 `throttled` 與 `refusal: "limit"`。
- 若金鑰設定為寫入需要人工核准，則該金鑰在此 API 上僅能讀取：任何寫入嘗試都會回傳 `forbidden` 與 `approval_required: true`（請改透過 MCP 伺服器提出請求，或使用不需核准的金鑰）。

## OpenAPI 文件

OpenAPI 3.1 規格文件可透過 `/shieldon/api/v1/openapi.json` 取得（需帶入金鑰），同時也保存在 [openapi.json](../../3.x/openapi.json)；每個操作皆在 `x-shieldon-permission` 欄位中標明所需的權限。

## 在面板中檢視

![API 文件頁面：REST API 分頁顯示目前網站的基本網址、OpenAPI 下載按鈕、驗證標頭與分頁參數說明。](../../images/panel-api-docs.png)

面板右上角的 **API 文件** 連結（具備 `api_keys:view` 權限的使用者可見）可在面板內直接閱讀同一份文件：其中的 **REST API** 分頁會顯示目前站台的基本網址與 API 是否已開啟、驗證方式、錯誤格式與分頁說明，接著依標籤分類列出每個端點所需的授權範圍、參數、請求主體、回應格式，以及以 `shd_YOUR_KEY` 作為範例金鑰的 curl 呼叫指令，並提供**下載 openapi.json** 按鈕。該頁面不會實際送出任何請求。頁面文字會依面板目前語言顯示；下載的規格文件則維持英文。面板透過目前 Session 從 `GET {panel.path}/api/docs/openapi.json` 讀取該文件，其內容與 API 端點及儲存庫中的版本一樣由 `OpenApi::document()` 產生，並將此安裝站台的網址設為伺服器位址。關於 **MCP** 分頁的說明，請參閱 [AI 代理與 MCP](mcp.md)。

## 延伸閱讀

- [AI 代理與 MCP](mcp.md)：將同一組金鑰用於 AI 代理。
- [面板帳號](panel-accounts.md)：金鑰授權範圍所對應的各項權限。
