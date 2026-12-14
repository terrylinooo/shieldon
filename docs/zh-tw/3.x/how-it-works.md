# 運作原理

[所有文件](README.md)

本頁說明 Shieldon 如何處理請求：包括所使用的專有名詞、防禦層級、每筆請求都會經過的檢測管線（inspection pipeline）、管線可做出的判定結果（verdicts）、做出判定的規則與過濾器，以及隨之觸發的封鎖機制。此處連結的各個頁面將深入介紹每一項元件。

## 專有名詞

| 名詞 | 意義 |
|---|---|
| 階段（Stage） | 檢測管線中的一個步驟：可以是規則或過濾器。 |
| 規則（Rule） | 根據請求的外觀特徵（如 IP 位址、User-Agent、標頭、路徑）做出判定的階段。 |
| 過濾器（Filter） | 根據用戶端一段時間內的行為表現（如請求計數）做出判定的階段。 |
| 元件（Component） | 管理面板的[規則元件](rule-components.md)頁面所顯示的階段；也指在該頁面上無需撰寫程式碼即可建立的階段。 |
| 判定（Verdict） | 階段做出的決定：允許（allow）、拒絕（deny）、驗證挑戰（challenge）或排隊等候（queue）。 |
| 遭攔截（Blocked） | 獲得「允許」以外任何判定的請求。遭攔截的請求會被記錄至日誌。 |
| 受信任爬蟲（Trusted crawler） | 透過 DNS 驗證確認身分的搜尋引擎爬蟲（如 Google、Bing 等）。 |
| 暫時封鎖（Temporary ban） | 當某個階段（通常是過濾器）對訪客發出驗證挑戰時所啟動的封鎖；會在一段時間後自動解除，或於訪客通過驗證碼後解除。 |
| 永久封鎖（Permanent ban） | 不會自行結束、且無法透過驗證碼解除的封鎖：包括升級封鎖（escalated ban）、未設定到期時間的手動封鎖，或由階段請求且無到期時間的封鎖。此類封鎖以及設有到期時間的手動封鎖，皆會推送至[邊緣防火牆](edge-firewalls.md)。 |
| 手動封鎖（Manual ban） | 透過管理面板、Artisan、Facade、API 或 AI 代理建立的封鎖，可設定或不設定到期時間。無法透過驗證碼解除。 |
| 階段請求的封鎖（Stage-requested ban） | 階段在拒絕請求時同時要求施以的封鎖，例如誘捕陷阱（honeypot）的封鎖：預設為期一天，或設為無到期時間。 |

## 防禦層級

![Shieldon 的防禦層級：請求先經過邊緣封鎖清單（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）丟棄已被封鎖的用戶端，接著通過選用的伺服器層 fail2ban，然後進入 PHP 應用程式的防火牆中介層與檢測管線，回傳允許、拒絕 403、驗證挑戰 CAPTCHA 或排隊 503；會過期的封鎖保留在應用程式中，而永久封鎖（透過升級機制觸發，預設關閉）與手動封鎖則會推送至邊緣防火牆並寫入日誌供 fail2ban 讀取。](../../images/layers.svg)

Shieldon 採用多層式防禦。由外而內，一筆請求會依序經過：

- **邊緣層（Edge）。** 位於伺服器前方的 Cloudflare、AWS WAF、Google Cloud Armor 或 Azure WAF。永久封鎖會推送至此處，讓遭封鎖的用戶端在消耗任何伺服器資源前就被直接丟棄。位於邊緣層後方時，Shieldon 會從邊緣節點的標頭中讀取用戶端真實位址。詳見[邊緣防火牆](edge-firewalls.md)。
- **伺服器層（Server）**（選用）。位於邊緣層與應用程式之間的 fail2ban。Shieldon 絕不會直接修改伺服器本身的防火牆設定，但您可以透過幾行自訂程式碼，將每筆永久封鎖寫入供 fail2ban 讀取的日誌，讓伺服器防火牆在 PHP 執行之前就將該用戶端阻擋。此方式適合訪客直接連線的單一伺服器；若位於邊緣層後方，伺服器只會看到邊緣節點的位址。詳見 [fail2ban](fail2ban.md)。
- **應用程式層（Application）。** Shieldon 運作於您的應用程式程式碼前方。其規則根據請求外觀判斷，其過濾器根據用戶端行為判斷；可疑的用戶端會收到驗證碼與暫時封鎖，而持續異常者則可能遭到永久封鎖。

## 檢測管線

![請求在檢測管線中的流動方式：各階段依序執行，首先是 IP 規則與資料庫儲存規則，接著是受信任爬蟲、誘捕陷阱、掃描器探測與其他規則，最後是過濾器；第一個回傳判定的階段即決定最終結果；允許會放行至應用程式，拒絕會回應 403，驗證挑戰會顯示驗證碼並啟動暫時封鎖，排隊則會回應 503；若沒有任何階段做出判定，則予以允許。](../../images/pipeline.svg)

每一筆請求都會轉換為一個 `Visitor` 物件（包含 IP、User-Agent、標頭、Session、HTTP 方法、路徑）。`Firewall` 會依序讓它通過檢測管線中已開啟的階段（依照 `shieldon.stages`，或管理面板[規則元件](rule-components.md)頁面所儲存的順序）。第一個回傳判定的階段即決定結果；通過所有階段的訪客則予以放行。

`config/shieldon.php` 中的預設執行順序如下：

| 階段 | 預設開啟 | 判定依據 |
|---|---|---|
| `IpRule` | 是 | 設定檔與系統設定中的 IP 允許與拒絕清單。 |
| `RuleListRule` | 是 | 儲存於資料庫中的允許與封鎖名單。 |
| `TrustedBotRule` | 是 | 受信任爬蟲：經 DNS 驗證的搜尋引擎。 |
| `HoneypotRule` | 是（在陷阱檔案存在前不執行任何動作） | 對[誘餌 URL](honeypot.md) 的請求。 |
| `ProbeRule` | 是 | [弱點掃描器](scanner-probes.md)常嘗試的路徑。 |
| `UserAgentRule` | 是 | User-Agent 字串。 |
| `HeaderRule` | 是（清單預設為空） | 請求的標頭。 |
| `RdnsRule` | 否 | 用戶端的反向 DNS 名稱。 |
| `FrequencyFilter` | 是 | 用戶端發送的請求次數。 |
| `CookieFilter` | 否 | 用戶端是否執行了 [JavaScript Cookie](javascript-cookie.md) 指令碼。 |
| `RefererFilter` | 否 | 缺少 `Referer` 標頭的請求。 |
| `MultiSessionFilter` | 否 | 單一用戶端開啟的 Session 數量。 |
| `SessionLimitFilter` | 否 | 同時在線的訪客數。 |

請務必將規則置於過濾器之前：被允許的 IP 或受信任的爬蟲會略過其規則之後的所有階段。未開啟的階段不會被建構（instantiate），因此不會消耗任何效能。若沒有任何階段做出判定，該請求會取得 `Verdict::undecided()`（即允許）；在自行撰寫程式碼比對判定結果之前，請參閱[擴充功能](extending.md)。

## 判定結果

| 判定 | 訪客收到的回應 |
|---|---|
| allow | 進入您的應用程式。 |
| deny | 403 拒絕存取頁面。 |
| challenge | 帶有[驗證碼](captcha.md)的 403 頁面。通過驗證後將解除訪客的暫時封鎖、重置計數，並將其導回原本請求的頁面。 |
| queue | 回應網站忙碌中的 503 頁面（已達同時在線人數上限）。 |

預期接收 JSON 的用戶端則會收到 `{"message", "action"}` 格式的回應，並在封鎖有結束時間時附上 `retry_after` 欄位與 `Retry-After` 標頭，或在排隊時附上 `position` 欄位。403 頁面同樣會刻意帶上 `Retry-After` 標頭：因為暫時封鎖有明確期限，而這是用戶端早已用來辨識「稍後再試」的標準標頭。對於剛觸發過濾器的訪客而言，該數值代表的是暫時封鎖的時長，而非過濾器的計算時間窗。

內部原因代碼（例如 `minutely_limit`）預設絕不會顯示，除非您開啟 `pages.show_reason`：這對技術支援除錯很有幫助，但同時也會讓爬蟲知道自己觸發了哪一項限制。這些頁面本身皆為可發布修改的 Blade 檢視檔；詳見[設定](configuration.md)。

## 規則

**規則（Rules）** 依據請求的外觀特徵進行判斷：

- `IpRule`：IPv4 與 IPv6 位址及 CIDR 網段。允許清單優先；`deny_all` 則會拒絕所有不在允許清單內的來源。
- `RuleListRule`：資料庫中儲存的允許與封鎖名單（手動允許與封鎖、暫時封鎖，以及由階段請求建立的封鎖）。
- `TrustedBotRule`：Google、Bing、Yahoo、Yandex、Facebook 與 Twitter 以及您自行新增的爬蟲，透過反向與正向 DNS 查詢進行驗證。受信任的爬蟲會被放行；冒用其 User-Agent 的偽裝者則會遭到拒絕。每個驗證結果都會以位址為單位快取記憶，而新位址會在每個用戶端與整體的查詢預算內進行驗證（`rules.trusted_bots`），避免大量偽造爬蟲透過 DNS 查詢耗盡所有 worker 資源。
- `HoneypotRule`：封鎖請求誘餌 URL 的用戶端；詳見[誘捕陷阱](honeypot.md)。
- `ProbeRule`：拒絕弱點掃描器嘗試的路徑（例如 `/.env` 或 `/wp-login.php`），並封鎖持續嘗試的用戶端；詳見[掃描器探測](scanner-probes.md)。
- `UserAgentRule`：指定要拒絕的 User-Agent 片段（預設包含 SEO 爬蟲與網頁封存工具），並可選擇是否拒絕空白的 User-Agent。
- `HeaderRule`：指定要拒絕的標頭值，以及請求必須具備的所有瀏覽器標準標頭。
- `RdnsRule`：拒絕屬於您所列網域下的主機名稱，並可選擇拒絕沒有主機名稱或主機名稱無法反解對應的用戶端。它會在每次請求時執行 DNS 查詢（以位址為單位快取）且沒有查詢預算限制，因此請僅在前方已有速率限制（例如 CDN 或 Proxy 限流）時才開啟此規則。

`config/shieldon.php` 中的 `rules` 區塊詳細記載了每項規則的設定選項。

## 過濾器

**過濾器（Filters）** 會統計每個用戶端的行為，並在超過限制時對該用戶端發出驗證挑戰：

- `FrequencyFilter`：每秒、每分鐘、每小時與每天的請求次數限制（預設分別為 5、60、1,000 與 5,000；設為 `null` 可關閉該項限制）。
- `CookieFilter`：檢查由 JavaScript 設定的 Cookie；詳見 [JavaScript Cookie](javascript-cookie.md)。
- `RefererFilter`：過濾沒有 `Referer` 標頭的請求。
- `MultiSessionFilter`：限制單一用戶端的不同 Session 數量。此功能需要 session 中介層在 Shieldon 中介層之前執行。
- `SessionLimitFilter`：限制同時在線的訪客數量。超過上限的訪客不會收到驗證挑戰，而是會進入排隊（回應 503）。訪客是以 Session 計算，因此若機器人不保留 session cookie，每次請求都會佔用一個新的名額：請務必將頻率過濾器（`FrequencyFilter`）放在它前方。

一個用戶端係以單一 IPv4 位址或一個 IPv6 `/64` 網段（`shieldon.ipv6_prefix`）來識別。計數資料存放在計數器的快取儲存（`shieldon.counters.cache_store`）中，所有 worker 必須共用此快取。

## 封鎖機制

- **暫時封鎖。** 當某個階段（通常是過濾器）對訪客發出驗證挑戰時，該訪客會被封鎖 `bans.temporary_seconds`（預設為一小時），期間每次請求都會看到驗證碼，直到通過驗證或封鎖到期為止。設為 `null` 可關閉暫時封鎖：屆時驗證挑戰只會持續到觸發該限制的時間窗結束為止。
- **升級封鎖（Escalation）**（與 2.x 相同，預設關閉）。已遭封鎖的訪客若持續在短時間內連續發送請求，將會被永久封鎖：在 `bans.escalation.attempts`（預設 10）次請求中，每次與前一次間隔不超過 `within`（預設 5）秒即會計數；若暫停時間超過 `reset_after`（預設 1,800）秒則會重新計算。每筆來自已封鎖訪客的請求都會消耗一次資料庫寫入。請謹慎開啟此功能：永久封鎖不會過期，且正常使用者也可能誤觸（例如不斷重新整理驗證頁面的使用者、單頁應用程式（SPA）在單一畫面中同時發出多個請求、共用同一個 IP 的眾多使用者，或反覆抓取同一個連結的社群媒體爬蟲）。
- **手動封鎖**可透過管理面板的「規則（Rules）」頁面、[`shieldon:ban`](artisan.md) 指令、[Facade](artisan.md)、[REST API](api.md) 或 [AI 代理](mcp.md)建立。驗證碼無法解除手動封鎖。
- **階段請求的封鎖。** [誘捕陷阱](honeypot.md)與[掃描器探測](scanner-probes.md)會主動要求封鎖該用戶端，預設為期一天；您[自訂的階段](extending.md)也能提出相同的封鎖要求。

封鎖名單是由 `RuleListRule` 階段負責讀取。若未啟用 `RuleListRule`，系統仍會儲存暫時封鎖紀錄，但不會對其採取任何行動，因此在此情況下請同時將 `bans.temporary_seconds` 設為 `null`。永久封鎖可推送至[邊緣防火牆](edge-firewalls.md)與 [fail2ban](fail2ban.md)。

## 延伸閱讀

- [規則元件](rule-components.md)：在面板中重新排序與開關階段，並建立自訂元件。
- [設定](configuration.md)：規則、過濾器與封鎖的所有設定選項。
- [已知限制](known-limitations.md)。
