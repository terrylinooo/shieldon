<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => '防火牆的規則、紀錄、邊緣防火牆與稽核紀錄，供程式與 AI agent 使用。',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => '每個請求都要帶上在後台「API 金鑰」頁建立的金鑰：`Authorization: Bearer shd_...`。金鑰的權限（"resource:action"）不會超過所屬帳號本身的權限，而且每個請求都會重新檢查：金鑰被撤銷、過期、從允許清單以外的位址使用，或所屬帳號被刪除時就會失效；帳號失去某項權限時，金鑰也會立刻失去。

錯誤一律是同一個格式：`{"error": {"code", "message"}}`，422 會附 `fields`，403 會附 `permission`，429 會附 `retry_after`。每把金鑰每分鐘有請求上限（`X-RateLimit-Limit`、`X-RateLimit-Remaining`），超過時回應 429 並附 `Retry-After`。

用金鑰封鎖以下位址會被拒絕（422，`refusal` 說明原因）：私有或保留位址、伺服器自己的位址（邊緣防火牆的 `never_block`）、已允許的位址、經驗證的搜尋引擎爬蟲；超過金鑰每小時的封鎖上限也會被拒絕（429，`refusal`: `limit`）。寫入需要人工核准的金鑰在這裡只能讀取，寫入要透過 MCP 伺服器，由它保留到核准為止。

用金鑰做的每項變更，都會以金鑰名稱記在稽核紀錄裡。時間一律是 UTC 的 ISO 8601。範例使用保留給文件用的位址（RFC 5737、RFC 3849）；實際用金鑰封鎖這些位址時，會因保留位址而被拒絕。',
    'The key in use.' => '目前使用的金鑰。',
    'What the firewall stopped lately.' => '防火牆最近擋下了什麼。',
    'Stored allows and bans.' => '已儲存的允許與封鎖。',
    'Blocked and challenged requests.' => '被封鎖與被要求驗證的請求。',
    'The edge firewalls: status, sync and blocklists.' => '邊緣防火牆：狀態、同步與封鎖清單。',
    'The settings in force (read only; credentials never shown).' => '目前生效的設定（唯讀；不顯示任何憑證）。',
    'Who changed what.' => '誰改了什麼。',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => '安裝的設定方式與是否正常（唯讀；機密只顯示 "set" 或 "not set"）。',
    'The key in use: its name, scopes and limits.' => '目前使用的金鑰：名稱、權限與限制。',
    'OK.' => '成功。',
    'This document.' => '這份文件。',
    'The dashboard\'s figures and how the firewall is set up.' => '總覽的數據，以及防火牆的設定方式。',
    'The stored rules, newest first; ?ip= for one address.' => '已儲存的規則，新的在前；用 ?ip= 查單一位址。',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => '允許或封鎖一個位址，可以是永久或指定秒數。位址已有規則時回應 409。',
    'An IPv4 or IPv6 address.' => 'IPv4 或 IPv6 位址。',
    'For how long; null or left out for good.' => '持續多久；null 或省略代表永久。',
    'The rule of one address.' => '單一位址的規則。',
    'Store a rule for the address, replacing any it has.' => '為這個位址儲存規則，取代它原有的規則。',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => '解除封鎖或收回允許。解除封鎖時，該位址的過濾器計數會歸零，除非 reset_counters 為 0。',
    'Removed.' => '已移除。',
    'The log of blocked and challenged requests, newest first.' => '被封鎖與被要求驗證的請求紀錄，新的在前。',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => '邊緣防火牆的設定方式，以及各自上次同步的結果。不會顯示任何憑證。',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => '立即排入一次邊緣防火牆同步。沒有任何一個啟用時回應 422。',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => '用已儲存的設定讀取供應商的清單，不做任何變更。失敗時回傳 "ok": false 與一段安全的訊息。',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => '供應商在上次同步後持有的清單，或是待推送、被排除的封鎖。',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => '永久封鎖一個位址，下次同步時推送到每個供應商。位址已有規則時回應 409。',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => '把位址從邊緣防火牆移除：解除封鎖，或保留封鎖並把位址列入 never_block。',
    'The settings in force, each with its value, default and whether it is stored.' => '目前生效的設定，各自附上值、預設值，以及是否為後台儲存的值。',
    'The audit log, newest first.' => '稽核紀錄，新的在前。',
    'Part of the name an entry was recorded under, in any case.' => '紀錄的操作者名稱的一部分，不分大小寫。',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => '安裝的設定方式（版本、執行環境、config/shieldon.php 的各項開關與設定它的環境變數、設定與路由快取），以及不含網路連線的 shieldon:doctor 檢查。憑證、APP_KEY、權杖與 webhook 網址只會是 true（已設定）或 false（未設定）。',
    'An API key: "shd_" followed by its id and secret.' => 'API 金鑰："shd_" 後面接著它的 id 與密鑰。',
    'ISO 8601, inclusive.' => 'ISO 8601，包含此時間。',
    'ISO 8601, exclusive.' => 'ISO 8601，不包含此時間。',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => '沒有金鑰，或金鑰不存在、已撤銷、已過期、從不允許的位址使用，或所屬帳號已不存在。',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => '金鑰沒有這項權限（error.permission），或所屬帳號沒有。寫入需要人工核准的金鑰在這裡只能讀取：它的寫入會回應 error.approval_required 為 true；請改用 MCP 伺服器，或使用不需核准的金鑰。',
    'Not found.' => '找不到。',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => '這個位址已有規則。在 /edge/blocklist 上，訊息結尾則是 "; change it on the Rules page."。',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => '輸入被拒絕；error.fields 依欄位列出訊息，error.refusal 說明為什麼不能用金鑰做這次封鎖。',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => '超過金鑰的請求上限或每小時封鎖上限（error.refusal 為 "limit"），或這個位址送來太多被拒絕的金鑰；請參考 Retry-After。',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => '金鑰有這項權限，但它的寫入需要人工核准：在 REST API 上只能讀取。',
    'Why a hard limit refused a ban.' => '硬性限制拒絕封鎖的原因。',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => '這一列是什麼（mcp、rest_api、debug...），在 "variables" 裡則是環境變數的名稱。',
    'For kind "secret", only whether it is set.' => '類型為 "secret" 時，只顯示是否已設定。',
    'The config key, such as shieldon.mcp.enabled.' => '設定鍵，例如 shieldon.mcp.enabled。',
    'The environment variable config/shieldon.php reads it from.' => 'config/shieldon.php 讀取它的環境變數。',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => '可以修改它的後台頁面；階段的選項在「規則元件」頁該階段的卡片上修改。',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => '這個選項所屬的檢查階段（ip、frequency……），顯示在「規則元件」頁該階段的卡片上；其他設定為 null。',
    'A value stored from the panel is in force over the configuration.' => '後台儲存的值優先於設定檔。',
    'The command that changes it.' => '修改它的指令。',
    'Empty: it continues the check before it.' => '空白：接續上一項檢查。',
    'The configuration file the variables were read from.' => '讀取這些變數的設定檔。',
    'The public id, after "shd_".' => '公開的 id，即 "shd_" 後面的部分。',
    'What the key was given.' => '建立金鑰時給予的權限。',
    'What it may do now: its scopes its account still holds.' => '它現在能做的事：所屬帳號仍然擁有的權限。',
    'Requests a minute.' => '每分鐘請求數。',
    'Its writes need a person\'s approval: it only reads on this API.' => '它的寫入需要人工核准：在這個 API 上只能讀取。',
    'The most bans it may make in an hour.' => '每小時最多可以封鎖幾個位址。',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon 是這個網站的網頁應用程式防火牆。用這些工具查看它擋下了什麼、為什麼擋，
以及在金鑰允許時，封鎖或解除封鎖位址，或把封鎖推送到邊緣防火牆。

- 先讀取：get_dashboard、search_logs、list_rules、check_ip、explain_ip、get_edge_status。
- 每個寫入工具（ban_ip、unban_ip、sync_edge）都接受 "dry_run": true，只顯示會做什麼而不真的執行。
  正式呼叫前先用它試跑，並附上 "note" 說明原因。
- 有些金鑰的每次寫入都需要人工核准：這時回應會是 "pending"，在有人於後台核准之前
  什麼都不會發生。不要重複送出。
- 有些位址永遠不能用金鑰封鎖：私有與保留範圍、伺服器自己的位址、已允許的位址，
  以及經驗證的搜尋引擎爬蟲。每把金鑰也有每小時的封鎖上限。被拒絕時會說明原因；不要試圖繞過。',
    'Get the dashboard' => '取得總覽',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => '防火牆在最近一天與最近幾天擋下了多少、持有哪些規則，以及它的設定方式（總開關、檢查階段、CAPTCHA、封鎖時長）。需要 dashboard:view。',
    'Search the firewall log' => '搜尋防火牆紀錄',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => '防火牆對訪客做了什麼，新的在前：位址、動作（deny、challenge、queue）、原因、請求與時間，可篩選與分頁。需要 logs:view。',
    'Only this IP address.' => '只看這個 IP 位址。',
    'Only this action.' => '只看這個動作。',
    'Only this reason.' => '只看這個原因。',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => '從這個 ISO 8601 時間開始，例如 2026-12-01T00:00:00Z。',
    'Before this ISO 8601 time.' => '在這個 ISO 8601 時間之前。',
    'The page, from 1.' => '頁碼，從 1 開始。',
    'Entries a page, 25 by default.' => '每頁筆數，預設 25。',
    'List the rules' => '列出規則',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => '已儲存的規則，新的在前：允許、封鎖與防火牆的暫時封鎖，各自附上原因、到期時間，以及在邊緣防火牆的狀態。需要 rules:view。',
    'Only the rule of this IP address.' => '只看這個 IP 位址的規則。',
    'Only rules of this type.' => '只看這個類型的規則。',
    'Rules a page, 25 by default.' => '每頁規則數，預設 25。',
    'Check an IP address' => '檢查 IP 位址',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'IP 位址目前的狀態：已允許、已封鎖、被防火牆暫時封鎖，或沒有規則；以及金鑰能不能封鎖它（私有與保留範圍、伺服器自己的位址、已允許的位址與經驗證的爬蟲一律不行）。需要 rules:view。',
    'The IPv4 or IPv6 address.' => 'IPv4 或 IPv6 位址。',
    'Explain why an IP address is blocked' => '說明 IP 位址被封鎖的原因',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'IP 位址被封鎖的原因：它的規則（由人封鎖，或防火牆自己的暫時封鎖與觸發它的過濾器）、從何時到何時，以及它最近的紀錄，並用一句話總結。需要 rules:view 與 logs:view。',
    'Get the edge firewalls\' status' => '取得邊緣防火牆狀態',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => '接收永久封鎖的邊緣防火牆（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）：哪些已啟用、是否只在試跑（dry run）、設定上的問題，以及各自上次同步新增、移除與排除了什麼。不會顯示任何憑證。需要 edge:view。',
    'Ban an IP address' => '封鎖 IP 位址',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => '封鎖一個 IP 位址：拒絕它的每個請求，期限為 "seconds" 秒或永久，並把封鎖推送到邊緣防火牆。只限還沒有規則的位址。絕不封鎖私有或保留範圍、伺服器自己的位址、已允許的位址或經驗證的爬蟲，每把金鑰每小時也只能封鎖一定數量。請先用 dry_run 試跑。若金鑰的寫入需要核准，會等到有人核准才執行。需要 rules:create。',
    'How long the ban lasts; leave it out for good.' => '封鎖持續多久；省略代表永久。',
    'Why: shown to the person who approves it.' => '原因：會顯示給核准的人看。',
    'Only say what would happen.' => '只說明會發生什麼。',
    'Lift the ban of an IP address' => '解除 IP 位址的封鎖',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => '解除一個 IP 位址的封鎖，不論是人設的還是防火牆自己的，並讓它的過濾器計數歸零，除非 reset_counters 為 false。請先用 dry_run 試跑。若金鑰的寫入需要核准，會等到有人核准才執行。需要 rules:delete。',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => '讓過濾器對它的計數歸零（預設），以免它馬上又被要求驗證。',
    'Sync the edge firewalls' => '同步邊緣防火牆',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => '立即排入一次把永久封鎖同步到邊緣防火牆的工作，效果同後台的「同步」按鈕；已經有一次在排隊時則不重複排入。請先用 dry_run 試跑。若金鑰的寫入需要核准，會等到有人核准才執行。需要 edge:sync。',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => '各類資料存放的位置（計數器、規則、紀錄、設定）：所在的 store 或連線、driver 與資料表，或 app 自行綁定取代它的類別，以及每台伺服器是否看到同一份資料。',
    'The firewall is switched on (shieldon.enabled).' => '防火牆已開啟（shieldon.enabled）。',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => '已開啟的檢查階段，依執行順序列出：階段用類別名稱，在後台建立的元件用 component:<id>。',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => '被要求驗證的訪客會被封鎖多久；為 null 時，驗證只持續到觸發它的時間窗結束。',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => '封鎖期間持續送出請求，會讓暫時封鎖變成永久封鎖。',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => '被封鎖與被要求驗證的請求會記錄下來（shieldon.logs.enabled）。',
    'The providers switched on (edge.drivers).' => '已開啟的供應商（edge.drivers）。',
    'A sync only logs what it would change.' => '同步時只記錄會做哪些變更，不真的修改。',
    'The most bans pushed, the most recent first.' => '最多推送幾筆封鎖，最新的優先。',
    'Why a provider cannot be used, by its name.' => '供應商無法使用的原因，依名稱列出。',
    'The last sync of each provider; null when they cannot be read.' => '各供應商最近一次同步；無法讀取時為 null。',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => '信任的代理伺服器預設（shieldon.trusted_proxies.preset）。',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => '已持有的項目、待推送與被排除的封鎖，以及下次同步會移除的已持有項目。',
    'Bans past max_entries, which are not pushed.' => '超過 max_entries 而不會推送的封鎖。',
    'A sync is queued and has not started.' => '已有一次同步在排隊，尚未開始。',
    'Bans left out, by why.' => '被略過的封鎖，依原因列出。',
    'Entries the provider holds after the sync; null when its list could not be read.' => '同步後供應商持有的項目數；無法讀取清單時為 null。',
    'Why the sync failed; null when it succeeded.' => '同步失敗的原因；成功時為 null。',
    'The provider\'s last sync; null before the first.' => '這個供應商最近一次同步；第一次同步前為 null。',
    'With keep_ban false: the addresses whose bans were lifted.' => 'keep_ban 為 false 時：已解除封鎖的位址。',
    'With keep_ban false: the addresses that had no ban.' => 'keep_ban 為 false 時：原本就沒有封鎖的位址。',
    'With keep_ban true: the addresses added to never_block.' => 'keep_ban 為 true 時：加入 never_block 的位址。',
    'With keep_ban true: never_block as it is now.' => 'keep_ban 為 true 時：目前的 never_block。',
    'Active rules by type.' => '生效中的規則，依類型計數。',
    'Logged requests of the last 24 hours by action.' => '最近 24 小時記錄的請求，依處置計數。',
    'Logged requests of the last "days" days by action.' => '最近 "days" 天記錄的請求，依處置計數。',
    'Until it expires; null when it never does.' => '距離到期的秒數；永不到期時為 null。',
    'Requests the address kept sending while banned.' => '這個位址在封鎖期間持續送出的請求數。',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => '這條規則在邊緣防火牆的狀態；從未推送過的規則為 null。只在列表中提供。',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => '所有供應商都已持有、部分持有、全部排除，或尚未推送。',
    'Why it is kept off a provider.' => '不推送到供應商的原因。',
    'Where it stands with each provider, by its name.' => '在各供應商的狀態，依名稱列出。',
    'The entry as the provider holds it.' => '供應商持有的項目原樣。',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => '已持有且下次同步保留、已持有但下次同步移除、下次同步新增，或被排除。',
    'Why it is kept off or taken off.' => '被排除或被移除的原因。',
    'The ban it stands for; null when there is none.' => '它所對應的封鎖；沒有時為 null。',
    'The values it takes, when it takes only some.' => '只接受特定值時，可用的值。',
    'Values it is likely to take; others are accepted.' => '常用的值；其他值也接受。',
    'The value in force.' => '目前生效的值。',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'config/shieldon.php 給的值；清除儲存的值後會恢復成它。',
    'The provider\'s list was read.' => '已讀取供應商的清單。',
    'It could not be read.' => '無法讀取。',
    'With keep_ban false: the bans lifted.' => 'keep_ban 為 false 時：解除封鎖。',
    'With keep_ban true: the addresses kept off the edge.' => 'keep_ban 為 true 時：讓位址不推送到邊緣防火牆。',
    'For a credential, whose value and default are always null: whether one is in force.' => '憑證的 value 與 default 一律為 null；這裡表示目前是否有生效的憑證。',
    'For a credential: whether config/shieldon.php gives one.' => '憑證：config/shieldon.php 是否有提供。',
];
