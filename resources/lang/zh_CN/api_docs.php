<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => '供脚本和智能体使用的防火墙规则、日志、边缘防火墙与审计日志接口。',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => '每个请求都要携带在面板的 API 密钥页面创建的 API 密钥：`Authorization: Bearer shd_...`。密钥持有其账号本身拥有的作用域（"resource:action"），并在每次请求时重新校验：被吊销、过期、从允许列表之外的地址使用，或其账号被删除时即失效；账号一旦失去某个作用域，密钥也随之失去。

错误使用统一格式：`{"error": {"code", "message"}}`，422 时附带 `fields`，403 时附带 `permission`，429 时附带 `retry_after`。每个密钥有每分钟的速率限制（`X-RateLimit-Limit`、`X-RateLimit-Remaining`）；超出后返回 429 并附带 `Retry-After`。

用密钥封禁私有或保留地址、服务器自身的地址（边缘的 `never_block`）、已允许的地址或经验证的搜索引擎爬虫时会被拒绝（422，`refusal` 说明原因）；超过密钥每小时的封禁上限时也会被拒绝（429，`refusal`: `limit`）。写操作需要人工审批的密钥在此只能读取；其写操作须通过 MCP 服务器进行，由其挂起等待审批。

用密钥做出的每项更改都会以密钥名称记录在审计日志中。时间均为 UTC 的 ISO 8601 格式。示例使用保留给文档的地址（RFC 5737、RFC 3849）；实际用密钥封禁这些地址时，会因属于保留地址而被拒绝。',
    'The key in use.' => '当前使用的密钥。',
    'What the firewall stopped lately.' => '防火墙最近拦截了什么。',
    'Stored allows and bans.' => '已保存的允许与封禁。',
    'Blocked and challenged requests.' => '被拦截和被质询的请求。',
    'The edge firewalls: status, sync and blocklists.' => '边缘防火墙：状态、同步与封禁列表。',
    'The settings in force (read only; credentials never shown).' => '当前生效的设置（只读；从不显示凭据）。',
    'Who changed what.' => '谁更改了什么。',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => '安装的配置方式及其是否健康（只读；密钥类信息只显示 "set" 或 "not set"）。',
    'The key in use: its name, scopes and limits.' => '当前使用的密钥：名称、作用域与限制。',
    'OK.' => 'OK。',
    'This document.' => '本文档。',
    'The dashboard\'s figures and how the firewall is set up.' => '仪表盘的数据及防火墙的配置。',
    'The stored rules, newest first; ?ip= for one address.' => '已保存的规则，按时间倒序；用 ?ip= 查询单个地址。',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => '允许或封禁一个地址，永久或持续指定秒数。该地址已有规则时返回 409。',
    'An IPv4 or IPv6 address.' => 'IPv4 或 IPv6 地址。',
    'For how long; null or left out for good.' => '持续时间；为 null 或省略则为永久。',
    'The rule of one address.' => '单个地址的规则。',
    'Store a rule for the address, replacing any it has.' => '为该地址保存规则，替换其已有的规则。',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => '解除封禁或撤销允许。解除封禁时会将该地址的过滤器计数清零，除非 reset_counters 为 0。',
    'Removed.' => '已删除。',
    'The log of blocked and challenged requests, newest first.' => '被拦截和被质询请求的日志，按时间倒序。',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => '边缘防火墙的配置，以及各自最近一次同步的结果。从不返回凭据。',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => '立即将边缘防火墙的同步加入队列。没有启用任何边缘防火墙时返回 422。',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => '用已保存的设置读取服务商的列表，不做任何更改。失败时返回 "ok": false 及安全的错误信息。',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => '服务商在最近一次同步后持有的内容，或待推送、被排除在外的封禁。',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => '永久封禁一个地址；下一次同步会将其推送到所有服务商。该地址已有规则时返回 409。',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => '将地址从边缘防火墙移除：解除其封禁，或保留封禁并将地址列入 never_block。',
    'The settings in force, each with its value, default and whether it is stored.' => '当前生效的设置，每项包含其值、默认值以及是否已保存。',
    'The audit log, newest first.' => '审计日志，按时间倒序。',
    'Part of the name an entry was recorded under, in any case.' => '记录条目时所用名称的一部分，不区分大小写。',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => '安装的配置方式（版本、环境、config/shieldon.php 的各个开关及设置它们的环境变量、已缓存的配置和路由），以及不发起网络请求的 shieldon:doctor 检查结果。凭据、APP_KEY、令牌和 Webhook URL 只显示 true（set）或 false（not set）。',
    'An API key: "shd_" followed by its id and secret.' => 'API 密钥："shd_" 后接其 ID 和密文。',
    'ISO 8601, inclusive.' => 'ISO 8601，包含该时间。',
    'ISO 8601, exclusive.' => 'ISO 8601，不包含该时间。',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => '未提供密钥，或密钥未知、已吊销、已过期、从其不允许的地址使用，或其账号已不存在。',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => '密钥缺少该权限（error.permission），或其账号缺少该权限。写操作需要人工审批的密钥在此只能读取：其写操作会返回 error.approval_required true；请通过 MCP 服务器操作，或使用无需审批的密钥。',
    'Not found.' => '未找到。',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => '该地址已有规则。在 /edge/blocklist 上，消息结尾则是 "; change it on the Rules page."。',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => '输入被拒绝；error.fields 按输入项给出错误信息，error.refusal 说明为何不能用密钥进行该封禁。',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => '超过密钥的速率限制或每小时封禁上限（error.refusal "limit"），或来自该地址的被拒密钥过多；请参阅 Retry-After。',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => '密钥拥有该权限，但其写操作需要人工审批：在 REST API 上只能读取。',
    'Why a hard limit refused a ban.' => '硬性限制拒绝封禁的原因。',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => '该行的类别（mcp、rest_api、debug...），在 "variables" 中则为环境变量的名称。',
    'For kind "secret", only whether it is set.' => 'kind 为 "secret" 时，只显示是否已设置。',
    'The config key, such as shieldon.mcp.enabled.' => '配置键，例如 shieldon.mcp.enabled。',
    'The environment variable config/shieldon.php reads it from.' => 'config/shieldon.php 读取该值所用的环境变量。',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => '可以修改该值的面板页面；阶段的选项在「规则组件」页面该阶段的卡片上修改。',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => '该选项所属的检查阶段（ip、frequency……），显示在「规则组件」页面该阶段的卡片上；其他设置为 null。',
    'A value stored from the panel is in force over the configuration.' => '从面板保存的值优先于配置文件生效。',
    'The command that changes it.' => '修改该值的命令。',
    'Empty: it continues the check before it.' => '为空：表示接续上一项检查。',
    'The configuration file the variables were read from.' => '读取变量所用的配置文件。',
    'The public id, after "shd_".' => '公开 ID，位于 "shd_" 之后。',
    'What the key was given.' => '授予该密钥的内容。',
    'What it may do now: its scopes its account still holds.' => '它现在可以执行的操作：其作用域中账号仍拥有的部分。',
    'Requests a minute.' => '每分钟请求数。',
    'Its writes need a person\'s approval: it only reads on this API.' => '其写操作需要人工审批：在此接口上只能读取。',
    'The most bans it may make in an hour.' => '每小时最多可进行的封禁次数。',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon 是本站的 Web 应用防火墙。使用这些工具可以查看它拦截了什么以及原因；
在密钥允许时，还可以封禁或解封地址，或将封禁推送到边缘防火墙。

- 先读取：get_dashboard、search_logs、list_rules、check_ip、explain_ip、get_edge_status。
- 每个写工具（ban_ip、unban_ip、sync_edge）都接受 "dry_run": true，只显示将会做什么而不实际执行。
  请在真正调用前先用它，并提供 "note" 说明原因。
- 有些密钥的每次写操作都需要人工审批：此时返回 "pending"，
  在有人于面板中审批之前不会发生任何事。不要重复请求。
- 有些地址永远无法用密钥封禁：私有和保留地址段、服务器自身的地址、
  已允许的地址以及经验证的搜索引擎爬虫。每个密钥还有每小时的封禁上限。
  被拒绝时会说明原因；不要尝试绕过。',
    'Get the dashboard' => '获取仪表盘',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => '防火墙在最近一天和最近几天拦截了多少、持有的规则，以及它的配置（开关、阶段、CAPTCHA、封禁时长）。需要 dashboard:view。',
    'Search the firewall log' => '搜索防火墙日志',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => '防火墙对访客做了什么，按时间倒序：地址、动作（deny、challenge、queue）、原因、请求和时间，支持筛选和分页。需要 logs:view。',
    'Only this IP address.' => '仅限该 IP 地址。',
    'Only this action.' => '仅限该动作。',
    'Only this reason.' => '仅限该原因。',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => '从该 ISO 8601 时间起，例如 2026-12-01T00:00:00Z。',
    'Before this ISO 8601 time.' => '早于该 ISO 8601 时间。',
    'The page, from 1.' => '页码，从 1 开始。',
    'Entries a page, 25 by default.' => '每页条目数，默认 25。',
    'List the rules' => '列出规则',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => '已保存的规则，按时间倒序：允许、封禁以及防火墙的临时封禁，每条包含原因、到期时间及其在边缘防火墙上的状态。需要 rules:view。',
    'Only the rule of this IP address.' => '仅限该 IP 地址的规则。',
    'Only rules of this type.' => '仅限该类型的规则。',
    'Rules a page, 25 by default.' => '每页规则数，默认 25。',
    'Check an IP address' => '检查 IP 地址',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'IP 地址的状态：已允许、已封禁、被防火墙临时封禁，或没有规则；以及密钥能否封禁它（私有和保留地址段、服务器自身的地址、已允许的地址和经验证的爬虫永远不能）。需要 rules:view。',
    'The IPv4 or IPv6 address.' => 'IPv4 或 IPv6 地址。',
    'Explain why an IP address is blocked' => '解释 IP 地址被拦截的原因',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'IP 地址被拦截的原因：其规则（人工封禁，或防火墙自身的临时封禁及触发它的过滤器）、起止时间，以及该地址最近的日志条目，并用一句话总结。需要 rules:view 和 logs:view。',
    'Get the edge firewalls\' status' => '获取边缘防火墙状态',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => '永久封禁所推送到的边缘防火墙（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）：哪些已启用、是否仅试运行（dry run）、配置上的问题，以及各自最近一次同步新增、移除和排除了什么。从不返回凭据。需要 edge:view。',
    'Ban an IP address' => '封禁 IP 地址',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => '封禁 IP 地址：来自该地址的所有请求都会被拒绝，持续 "seconds" 秒或永久，并将封禁推送到边缘防火墙。仅限尚无规则的地址。不能是私有或保留地址段、服务器自身的地址、已允许的地址或经验证的爬虫，且每个密钥每小时的封禁次数有限。请先用 dry_run 试运行。对于写操作需要审批的密钥，会等待人工审批。需要 rules:create。',
    'How long the ban lasts; leave it out for good.' => '封禁持续时间；省略则为永久。',
    'Why: shown to the person who approves it.' => '原因：会显示给审批人。',
    'Only say what would happen.' => '只说明将会发生什么。',
    'Lift the ban of an IP address' => '解除 IP 地址的封禁',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => '解除 IP 地址的封禁（无论是人工封禁还是防火墙自身的封禁），并将其过滤器计数清零，除非 reset_counters 为 false。请先用 dry_run 试运行。对于写操作需要审批的密钥，会等待人工审批。需要 rules:delete。',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => '将该地址的过滤器计数清零（默认），以免它立刻再次被质询。',
    'Sync the edge firewalls' => '同步边缘防火墙',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => '立即将永久封禁同步到边缘防火墙的任务加入队列，与面板的 Sync 按钮作用相同；若已有排队中的同步则不再加入。请先用 dry_run 试运行。对于写操作需要审批的密钥，会等待人工审批。需要 edge:sync。',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => '各类数据的存放位置（计数器、规则、日志、设置）：所在的 store 或连接、driver 与数据表，或应用自行绑定替代它的类，以及每台服务器是否看到同一份数据。',
    'The firewall is switched on (shieldon.enabled).' => '防火墙已开启（shieldon.enabled）。',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => '已开启的检查阶段，按执行顺序列出：阶段用类名，在面板建立的组件用 component:<id>。',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => '被要求验证的访客会被封禁多久；为 null 时，验证只持续到触发它的时间窗口结束。',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => '封禁期间持续发送请求，会使临时封禁变为永久封禁。',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => '被封禁与被要求验证的请求会被记录（shieldon.logs.enabled）。',
    'The providers switched on (edge.drivers).' => '已开启的服务商（edge.drivers）。',
    'A sync only logs what it would change.' => '同步时只记录会做哪些更改，不实际修改。',
    'The most bans pushed, the most recent first.' => '最多推送多少条封禁，最新的优先。',
    'Why a provider cannot be used, by its name.' => '服务商无法使用的原因，按名称列出。',
    'The last sync of each provider; null when they cannot be read.' => '各服务商最近一次同步；无法读取时为 null。',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => '受信任的代理预设（shieldon.trusted_proxies.preset）。',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => '已持有的条目、待推送与被排除的封禁，以及下次同步会移除的已持有条目。',
    'Bans past max_entries, which are not pushed.' => '超过 max_entries 而不会推送的封禁。',
    'A sync is queued and has not started.' => '已有一次同步在排队，尚未开始。',
    'Bans left out, by why.' => '被略过的封禁，按原因列出。',
    'Entries the provider holds after the sync; null when its list could not be read.' => '同步后服务商持有的条目数；无法读取列表时为 null。',
    'Why the sync failed; null when it succeeded.' => '同步失败的原因；成功时为 null。',
    'The provider\'s last sync; null before the first.' => '该服务商最近一次同步；首次同步前为 null。',
    'With keep_ban false: the addresses whose bans were lifted.' => 'keep_ban 为 false 时：已解除封禁的地址。',
    'With keep_ban false: the addresses that had no ban.' => 'keep_ban 为 false 时：原本就没有封禁的地址。',
    'With keep_ban true: the addresses added to never_block.' => 'keep_ban 为 true 时：加入 never_block 的地址。',
    'With keep_ban true: never_block as it is now.' => 'keep_ban 为 true 时：当前的 never_block。',
    'Active rules by type.' => '生效中的规则，按类型计数。',
    'Logged requests of the last 24 hours by action.' => '最近 24 小时记录的请求，按处置计数。',
    'Logged requests of the last "days" days by action.' => '最近 "days" 天记录的请求，按处置计数。',
    'Until it expires; null when it never does.' => '距离到期的秒数；永不过期时为 null。',
    'Requests the address kept sending while banned.' => '该地址在封禁期间持续发送的请求数。',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => '该规则在边缘防火墙上的状态；从未推送的规则为 null。仅在列表中提供。',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => '所有服务商都已持有、部分持有、全部排除，或尚未推送。',
    'Why it is kept off a provider.' => '不推送到服务商的原因。',
    'Where it stands with each provider, by its name.' => '在各服务商的状态，按名称列出。',
    'The entry as the provider holds it.' => '服务商持有的条目原样。',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => '已持有且下次同步保留、已持有但下次同步移除、下次同步新增，或被排除。',
    'Why it is kept off or taken off.' => '被排除或被移除的原因。',
    'The ban it stands for; null when there is none.' => '它所对应的封禁；没有时为 null。',
    'The values it takes, when it takes only some.' => '只接受特定值时，可用的值。',
    'Values it is likely to take; others are accepted.' => '常用的值；也接受其他值。',
    'The value in force.' => '当前生效的值。',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'config/shieldon.php 给出的值；清除存储的值后会恢复为它。',
    'The provider\'s list was read.' => '已读取服务商的列表。',
    'It could not be read.' => '无法读取。',
    'With keep_ban false: the bans lifted.' => 'keep_ban 为 false 时：解除封禁。',
    'With keep_ban true: the addresses kept off the edge.' => 'keep_ban 为 true 时：使地址不推送到边缘防火墙。',
    'For a credential, whose value and default are always null: whether one is in force.' => '凭证的 value 与 default 始终为 null；这里表示当前是否有生效的凭证。',
    'For a credential: whether config/shieldon.php gives one.' => '凭证：config/shieldon.php 是否提供。',
];
