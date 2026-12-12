<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'ファイアウォールのルール、ログ、エッジファイアウォール、監査ログを、スクリプトやエージェントから扱うための API。',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'すべてのリクエストには、パネルの API キー画面で作成した API キーを付ける：`Authorization: Bearer shd_...`。キーはそのアカウント自身が持つスコープ（"resource:action"）を保持し、リクエストのたびに再検証される。失効した場合、有効期限が切れた場合、許可リスト外のアドレスから使われた場合、アカウントが削除された場合は使えなくなり、アカウントがスコープを失うと同時にキーもそのスコープを失う。

エラーは共通の形式 `{"error": {"code", "message"}}` で返り、422 では `fields`、403 では `permission`、429 では `retry_after` が付く。キーごとに 1 分あたりのレート制限がある（`X-RateLimit-Limit`、`X-RateLimit-Remaining`）。超えると `Retry-After` 付きの 429 が返る。

キーによるブロックは、プライベートまたは予約済みのアドレス、サーバー自身のアドレス（エッジの `never_block`）、許可済みのアドレス、検証済みの検索エンジンクローラーに対しては拒否され（422、理由は `refusal`）、キーの 1 時間あたりのブロック上限を超えた場合も拒否される（429、`refusal`: `limit`）。書き込みに人の承認が必要なキーは、ここでは読み取りのみ可能。その書き込みは MCP サーバーを経由し、承認されるまで保留される。

キーによる変更はすべて、キーの名前で監査ログに記録される。時刻は UTC の ISO 8601。例ではドキュメント用に予約されたアドレス（RFC 5737、RFC 3849）を使っている。実際にキーでこれらをブロックしようとすると、予約済みアドレスとして拒否される。',
    'The key in use.' => '使用中のキー。',
    'What the firewall stopped lately.' => 'ファイアウォールが最近遮断したもの。',
    'Stored allows and bans.' => '保存済みの許可とブロック。',
    'Blocked and challenged requests.' => '遮断・チャレンジされたリクエスト。',
    'The edge firewalls: status, sync and blocklists.' => 'エッジファイアウォール：状態、同期、ブロックリスト。',
    'The settings in force (read only; credentials never shown).' => '適用中の設定（読み取り専用。認証情報は表示しない）。',
    'Who changed what.' => '誰が何を変更したか。',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'インストールの構成と、正常に動作しているか（読み取り専用。シークレットは "set" か "not set" のみ）。',
    'The key in use: its name, scopes and limits.' => '使用中のキー：名前、スコープ、制限。',
    'OK.' => 'OK。',
    'This document.' => 'このドキュメント。',
    'The dashboard\'s figures and how the firewall is set up.' => 'ダッシュボードの数値と、ファイアウォールの構成。',
    'The stored rules, newest first; ?ip= for one address.' => '保存済みのルール（新しい順）。?ip= で 1 つのアドレスに絞り込む。',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'アドレスを許可またはブロックする。無期限、または指定した秒数のあいだ。すでにルールがある場合は 409。',
    'An IPv4 or IPv6 address.' => 'IPv4 または IPv6 アドレス。',
    'For how long; null or left out for good.' => '期間。null または省略で無期限。',
    'The rule of one address.' => '1 つのアドレスのルール。',
    'Store a rule for the address, replacing any it has.' => 'アドレスのルールを保存する。既存のルールは置き換える。',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'ブロックを解除する、または許可を取り消す。ブロックを解除すると、reset_counters が 0 でない限り、そのアドレスのフィルターのカウントをリセットする。',
    'Removed.' => '削除済み。',
    'The log of blocked and challenged requests, newest first.' => '遮断・チャレンジされたリクエストのログ（新しい順）。',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'エッジファイアウォールの構成と、それぞれの直近の同期の結果。認証情報は返さない。',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'エッジファイアウォールの同期を今すぐキューに入れる。有効なものが 1 つもない場合は 422。',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => '保存済みの設定でプロバイダーのリストを読み取る。何も変更しない。失敗した場合は "ok": false と安全なメッセージを返す。',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => '直近の同期後にプロバイダーが保持しているもの、または保留中・除外中のブロック。',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'アドレスを無期限でブロックする。次回の同期ですべてのプロバイダーに反映される。すでにルールがある場合は 409。',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'エッジファイアウォールからアドレスを外す：ブロックを解除する、またはブロックを残したまま never_block にアドレスを登録する。',
    'The settings in force, each with its value, default and whether it is stored.' => '適用中の設定。それぞれの値、デフォルト値、保存されているかどうか。',
    'The audit log, newest first.' => '監査ログ（新しい順）。',
    'Part of the name an entry was recorded under, in any case.' => 'エントリーが記録された名前の一部（大文字・小文字を区別しない）。',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'インストールの構成（バージョン、環境、config/shieldon.php の各スイッチとそれを設定する環境変数、キャッシュされた設定とルート）と、ネットワーク呼び出しを行わない shieldon:doctor のチェック結果。認証情報、APP_KEY、トークン、Webhook URL は true（set）か false（not set）のみ。',
    'An API key: "shd_" followed by its id and secret.' => 'API キー："shd_" に続けて ID とシークレット。',
    'ISO 8601, inclusive.' => 'ISO 8601。この時刻を含む。',
    'ISO 8601, exclusive.' => 'ISO 8601。この時刻を含まない。',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'キーがない、またはキーが不明・失効済み・期限切れ・許可されていないアドレスから使われた・アカウントが存在しない。',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'キー（error.permission）またはそのアカウントに権限がない。書き込みに人の承認が必要なキーは、ここでは読み取りのみ可能：そのキーによる書き込みには error.approval_required true が返る。MCP サーバー経由で行うか、承認不要のキーを使う。',
    'Not found.' => '見つからない。',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'このアドレスにはすでにルールがある。/edge/blocklist ではメッセージの末尾が "; change it on the Rules page." になる。',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => '入力が拒否された。error.fields に入力ごとのメッセージ、error.refusal にキーでブロックできない理由が入る。',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'キーのレート制限または 1 時間あたりのブロック上限を超えた（error.refusal "limit"）、またはこのアドレスから拒否されたキーが多すぎる。Retry-After を参照。',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'キーは権限を持つが、書き込みには人の承認が必要：REST API では読み取りのみ。',
    'Why a hard limit refused a ban.' => 'ハードリミットによってブロックが拒否された理由。',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'この行の種類（mcp、rest_api、debug...）、または "variables" では環境変数の名前。',
    'For kind "secret", only whether it is set.' => 'kind が "secret" の場合は、設定されているかどうかのみ。',
    'The config key, such as shieldon.mcp.enabled.' => '設定キー（例：shieldon.mcp.enabled）。',
    'The environment variable config/shieldon.php reads it from.' => 'config/shieldon.php がこの値を読み取る環境変数。',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'この値を変更できるパネルのページ。ステージのオプションは「ルールコンポーネント」ページのそのステージのカードで変更します。',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'このオプションが属する検査ステージ（ip、frequency など）。「ルールコンポーネント」ページのそのステージのカードに表示されます。それ以外は null。',
    'A value stored from the panel is in force over the configuration.' => 'パネルから保存した値が、設定ファイルより優先して適用されている。',
    'The command that changes it.' => 'この値を変更するコマンド。',
    'Empty: it continues the check before it.' => '空の場合、直前のチェックの続き。',
    'The configuration file the variables were read from.' => '変数を読み取った設定ファイル。',
    'The public id, after "shd_".' => '"shd_" に続く公開 ID。',
    'What the key was given.' => 'キーに付与されたもの。',
    'What it may do now: its scopes its account still holds.' => '現在可能な操作：付与されたスコープのうち、アカウントがまだ持っているもの。',
    'Requests a minute.' => '1 分あたりのリクエスト数。',
    'Its writes need a person\'s approval: it only reads on this API.' => '書き込みには人の承認が必要：この API では読み取りのみ。',
    'The most bans it may make in an hour.' => '1 時間あたりのブロック上限数。',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon はこのサイトの Web アプリケーションファイアウォールである。これらのツールで、
何をなぜ遮断しているかを確認でき、キーが許可していれば、アドレスのブロックや解除、
エッジファイアウォールへのブロックの反映も行える。

- まず読み取る：get_dashboard、search_logs、list_rules、check_ip、explain_ip、get_edge_status。
- すべての書き込みツール（ban_ip、unban_ip、sync_edge）は "dry_run": true を受け付け、
  実行せずに何が起こるかを示す。実際に呼び出す前に使い、理由を "note" に書くこと。
- 書き込みのたびに人の承認が必要なキーもある：その場合の応答は "pending" で、
  誰かがパネルで承認するまで何も起こらない。再度リクエストしないこと。
- キーでは決してブロックできないアドレスがある：プライベートおよび予約済みの範囲、
  サーバー自身のアドレス、許可済みのアドレス、検証済みの検索エンジンクローラー。
  また、キーごとに 1 時間あたりのブロック上限がある。拒否された場合はその理由が示される。回避しようとしないこと。',
    'Get the dashboard' => 'ダッシュボードを取得',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => '直近 1 日および直近数日にファイアウォールが遮断した量、保持しているルール、構成（スイッチ、ステージ、CAPTCHA、ブロック期間）。dashboard:view が必要。',
    'Search the firewall log' => 'ファイアウォールのログを検索',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'ファイアウォールが訪問者に対して行ったこと（新しい順）：アドレス、アクション（deny、challenge、queue）、理由、リクエスト、日時。フィルターとページ指定が可能。logs:view が必要。',
    'Only this IP address.' => 'この IP アドレスのみ。',
    'Only this action.' => 'このアクションのみ。',
    'Only this reason.' => 'この理由のみ。',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'この ISO 8601 時刻以降（例：2026-12-01T00:00:00Z）。',
    'Before this ISO 8601 time.' => 'この ISO 8601 時刻より前。',
    'The page, from 1.' => 'ページ番号（1 から）。',
    'Entries a page, 25 by default.' => '1 ページあたりのエントリー数。デフォルトは 25。',
    'List the rules' => 'ルールを一覧表示',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => '保存済みのルール（新しい順）：許可、ブロック、ファイアウォールによる一時ブロック。それぞれの理由、有効期限、エッジファイアウォールでの状態を含む。rules:view が必要。',
    'Only the rule of this IP address.' => 'この IP アドレスのルールのみ。',
    'Only rules of this type.' => 'この種類のルールのみ。',
    'Rules a page, 25 by default.' => '1 ページあたりのルール数。デフォルトは 25。',
    'Check an IP address' => 'IP アドレスを確認',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'IP アドレスの状態：許可済み、ブロック済み、ファイアウォールによる一時ブロック中、またはルールなし。また、そもそもキーでブロックできるかどうか（プライベートおよび予約済みの範囲、サーバー自身のアドレス、許可済みのアドレス、検証済みのクローラーは決してブロックできない）。rules:view が必要。',
    'The IPv4 or IPv6 address.' => 'IPv4 または IPv6 アドレス。',
    'Explain why an IP address is blocked' => 'IP アドレスが遮断されている理由を説明',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'IP アドレスが遮断された理由：そのルール（人によるブロック、またはファイアウォール自身による一時ブロックとそれを設定したフィルター）、開始日時と終了日時、そのアドレスの最新のログエントリー。これらを 1 文に要約する。rules:view と logs:view が必要。',
    'Get the edge firewalls\' status' => 'エッジファイアウォールの状態を取得',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => '無期限のブロックが反映されるエッジファイアウォール（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）：どれが有効か、リハーサルのみ（dry run）か、設定上の問題、それぞれの直近の同期で追加・削除・除外したもの。認証情報は返さない。edge:view が必要。',
    'Ban an IP address' => 'IP アドレスをブロック',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'IP アドレスをブロックする：そのアドレスからのリクエストはすべて、"seconds" の間または無期限に拒否され、ブロックはエッジファイアウォールに反映される。まだルールのないアドレスのみ対象。プライベートまたは予約済みの範囲、サーバー自身のアドレス、許可済みのアドレス、検証済みのクローラーは対象外で、キーごとに 1 時間あたりのブロック数に上限がある。まず dry_run で試すこと。書き込みに承認が必要なキーでは、人が承認するまで待機する。rules:create が必要。',
    'How long the ban lasts; leave it out for good.' => 'ブロックの期間。省略すると無期限。',
    'Why: shown to the person who approves it.' => '理由：承認する人に表示される。',
    'Only say what would happen.' => '何が起こるかを示すだけにする。',
    'Lift the ban of an IP address' => 'IP アドレスのブロックを解除',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'IP アドレスのブロック（人によるもの、またはファイアウォール自身によるもの）を解除し、reset_counters が false でない限り、フィルターのカウントをリセットする。まず dry_run で試すこと。書き込みに承認が必要なキーでは、人が承認するまで待機する。rules:delete が必要。',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'このアドレスのフィルターのカウントをリセットする（デフォルト）。すぐに再びチャレンジされないようにするため。',
    'Sync the edge firewalls' => 'エッジファイアウォールを同期',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => '無期限のブロックをエッジファイアウォールへ同期する処理を、今すぐキューに入れる（パネルの Sync ボタンと同じ）。すでにキューにある場合を除く。まず dry_run で試すこと。書き込みに承認が必要なキーでは、人が承認するまで待機する。edge:sync が必要。',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => '各データの保存先（カウンター、ルール、ログ、設定）：ストアまたは接続、ドライバーとテーブル、またはアプリが代わりにバインドしたクラス、そしてすべてのサーバーが同じデータを見るかどうか。',
    'The firewall is switched on (shieldon.enabled).' => 'ファイアウォールが有効（shieldon.enabled）。',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'オンになっている検査ステージを実行順に。ステージはクラス名で、パネルで作ったコンポーネントは component:<id> で示します。',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'チャレンジを受けた訪問者がブロックされる時間。null のときは、チャレンジは発動した時間枠の間だけ続く。',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'ブロック中にリクエストを繰り返すと、一時ブロックが永久ブロックになる。',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'ブロックやチャレンジしたリクエストをログに記録する（shieldon.logs.enabled）。',
    'The providers switched on (edge.drivers).' => '有効なプロバイダー（edge.drivers）。',
    'A sync only logs what it would change.' => '同期は変更内容をログに記録するだけで、実際には変更しない。',
    'The most bans pushed, the most recent first.' => '反映するブロックの上限。新しいものから優先。',
    'Why a provider cannot be used, by its name.' => 'プロバイダーを使えない理由（プロバイダー名ごと）。',
    'The last sync of each provider; null when they cannot be read.' => '各プロバイダーの直近の同期。読み取れないときは null。',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => '信頼するプロキシのプリセット（shieldon.trusted_proxies.preset）。',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => '保持中のエントリ、反映待ちと除外中のブロック、次の同期で外される保持中のエントリの数。',
    'Bans past max_entries, which are not pushed.' => 'max_entries を超えて反映されないブロック。',
    'A sync is queued and has not started.' => '同期がキューにあり、まだ始まっていない。',
    'Bans left out, by why.' => '除外されたブロックの数（理由ごと）。',
    'Entries the provider holds after the sync; null when its list could not be read.' => '同期後にプロバイダーが保持するエントリ数。リストを読み取れなかったときは null。',
    'Why the sync failed; null when it succeeded.' => '同期が失敗した理由。成功したときは null。',
    'The provider\'s last sync; null before the first.' => 'このプロバイダーの直近の同期。初回の同期より前は null。',
    'With keep_ban false: the addresses whose bans were lifted.' => 'keep_ban が false の場合：ブロックを解除したアドレス。',
    'With keep_ban false: the addresses that had no ban.' => 'keep_ban が false の場合：ブロックされていなかったアドレス。',
    'With keep_ban true: the addresses added to never_block.' => 'keep_ban が true の場合：never_block に追加したアドレス。',
    'With keep_ban true: never_block as it is now.' => 'keep_ban が true の場合：現在の never_block。',
    'Active rules by type.' => '有効なルールの数（種類ごと）。',
    'Logged requests of the last 24 hours by action.' => '直近 24 時間に記録したリクエストの数（アクションごと）。',
    'Logged requests of the last "days" days by action.' => '直近 "days" 日間に記録したリクエストの数（アクションごと）。',
    'Until it expires; null when it never does.' => '期限切れまでの秒数。期限がないときは null。',
    'Requests the address kept sending while banned.' => 'ブロック中にこのアドレスが送り続けたリクエストの数。',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'エッジファイアウォールでのルールの状態。一度も反映されていないルールは null。一覧でのみ返す。',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'すべてのプロバイダーが保持、一部が保持、すべてで除外、またはまだ反映されていない。',
    'Why it is kept off a provider.' => 'プロバイダーから除外されている理由。',
    'Where it stands with each provider, by its name.' => 'プロバイダーごとの状態。',
    'The entry as the provider holds it.' => 'プロバイダーが保持しているとおりのエントリ。',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => '保持中で次の同期でも残る、保持中で次の同期で外される、次の同期で追加される、または除外。',
    'Why it is kept off or taken off.' => '除外される、または外される理由。',
    'The ban it stands for; null when there is none.' => '対応するブロック。ないときは null。',
    'The values it takes, when it takes only some.' => '特定の値しか受け付けない場合の、受け付ける値。',
    'Values it is likely to take; others are accepted.' => 'よく使われる値。ほかの値も受け付ける。',
    'The value in force.' => '現在有効な値。',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'config/shieldon.php が与える値。保存した値を消すとこの値に戻る。',
    'The provider\'s list was read.' => 'プロバイダーのリストを読み取れた。',
    'It could not be read.' => '読み取れなかった。',
    'With keep_ban false: the bans lifted.' => 'keep_ban が false の場合：ブロックを解除。',
    'With keep_ban true: the addresses kept off the edge.' => 'keep_ban が true の場合：アドレスをエッジから除外。',
    'For a credential, whose value and default are always null: whether one is in force.' => '認証情報では value と default は常に null。現在有効な認証情報があるかどうか。',
    'For a credential: whether config/shieldon.php gives one.' => '認証情報：config/shieldon.php が与えているかどうか。',
];
