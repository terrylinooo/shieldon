<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Quy tắc, nhật ký, tường lửa biên và nhật ký kiểm toán của tường lửa, dành cho script và tác nhân.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Mọi yêu cầu đều mang một khóa API tạo trên màn hình Khóa API của bảng quản trị: `Authorization: Bearer shd_...`. Khóa giữ các phạm vi ("resource:action") mà chính tài khoản của nó đang có, và được kiểm tra lại ở mỗi yêu cầu: khóa ngừng hoạt động khi bị thu hồi, hết hạn, được dùng từ địa chỉ ngoài danh sách cho phép của nó, hoặc khi tài khoản bị xóa, và mất một phạm vi ngay khi tài khoản mất phạm vi đó.

Mọi lỗi có chung một dạng: `{"error": {"code", "message"}}`, kèm `fields` với 422, `permission` với 403 và `retry_after` với 429. Mỗi khóa có giới hạn số yêu cầu mỗi phút (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); vượt quá thì phản hồi là 429 kèm `Retry-After`.

Lệnh chặn tạo bằng khóa sẽ bị từ chối (422, `refusal` cho biết lý do) với địa chỉ nội bộ hoặc dành riêng, các địa chỉ của chính máy chủ (`never_block` của mạng biên), địa chỉ được cho phép hoặc trình thu thập dữ liệu đã xác minh của công cụ tìm kiếm, và khi vượt quá số lệnh chặn mỗi giờ của khóa (429, `refusal`: `limit`). Khóa có thao tác ghi cần người phê duyệt chỉ được đọc ở đây; thao tác ghi của nó đi qua máy chủ MCP, nơi giữ chúng lại chờ phê duyệt.

Mọi thay đổi thực hiện bằng khóa đều được ghi vào nhật ký kiểm toán dưới tên của khóa. Thời gian theo ISO 8601, múi giờ UTC. Các ví dụ dùng địa chỉ dành riêng cho tài liệu (RFC 5737, RFC 3849); lệnh chặn thật tạo bằng khóa sẽ từ chối chúng vì là địa chỉ dành riêng.',
    'The key in use.' => 'Khóa đang dùng.',
    'What the firewall stopped lately.' => 'Những gì tường lửa chặn gần đây.',
    'Stored allows and bans.' => 'Các quy tắc cho phép và chặn đã lưu.',
    'Blocked and challenged requests.' => 'Các yêu cầu bị chặn và bị yêu cầu xác minh.',
    'The edge firewalls: status, sync and blocklists.' => 'Tường lửa biên: trạng thái, đồng bộ và danh sách chặn.',
    'The settings in force (read only; credentials never shown).' => 'Cài đặt đang áp dụng (chỉ đọc; không bao giờ hiển thị thông tin xác thực).',
    'Who changed what.' => 'Ai đã thay đổi gì.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Cấu hình của bản cài đặt và tình trạng hoạt động (chỉ đọc; thông tin bí mật chỉ hiện "set" hoặc "not set").',
    'The key in use: its name, scopes and limits.' => 'Khóa đang dùng: tên, phạm vi và giới hạn.',
    'OK.' => 'OK.',
    'This document.' => 'Tài liệu này.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Số liệu của bảng điều khiển và cấu hình của tường lửa.',
    'The stored rules, newest first; ?ip= for one address.' => 'Các quy tắc đã lưu, mới nhất trước; ?ip= để lọc theo một địa chỉ.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Cho phép hoặc chặn một địa chỉ, vĩnh viễn hoặc trong một số giây. Trả về 409 nếu địa chỉ đã có quy tắc.',
    'An IPv4 or IPv6 address.' => 'Một địa chỉ IPv4 hoặc IPv6.',
    'For how long; null or left out for good.' => 'Thời hạn; null hoặc bỏ trống là vĩnh viễn.',
    'The rule of one address.' => 'Quy tắc của một địa chỉ.',
    'Store a rule for the address, replacing any it has.' => 'Lưu quy tắc cho địa chỉ, thay thế quy tắc hiện có nếu có.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Bỏ chặn hoặc thu hồi quyền cho phép. Khi bỏ chặn, bộ đếm của các bộ lọc cho địa chỉ đó được đếm lại từ đầu, trừ khi reset_counters là 0.',
    'Removed.' => 'Đã gỡ.',
    'The log of blocked and challenged requests, newest first.' => 'Nhật ký các yêu cầu bị chặn và bị yêu cầu xác minh, mới nhất trước.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Cấu hình của các tường lửa biên và kết quả lần đồng bộ gần nhất của từng tường lửa. Không bao giờ trả về thông tin xác thực.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Đưa ngay một lần đồng bộ tường lửa biên vào hàng đợi. Trả về 422 nếu không có tường lửa biên nào được bật.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Đọc danh sách của nhà cung cấp bằng cài đặt đã lưu; không thay đổi gì. Khi thất bại, trả về "ok": false kèm một thông báo an toàn.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Những gì nhà cung cấp đang giữ sau lần đồng bộ gần nhất, hoặc các lệnh chặn đang chờ hay không được đẩy lên nhà cung cấp đó.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Chặn vĩnh viễn một địa chỉ; lần đồng bộ tiếp theo sẽ đẩy nó lên mọi nhà cung cấp. Trả về 409 nếu địa chỉ đã có quy tắc.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Gỡ địa chỉ khỏi tường lửa biên: bỏ chặn, hoặc giữ lệnh chặn và thêm địa chỉ vào never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Cài đặt đang áp dụng, mỗi mục kèm giá trị, giá trị mặc định và việc có được lưu hay không.',
    'The audit log, newest first.' => 'Nhật ký kiểm toán, mới nhất trước.',
    'Part of the name an entry was recorded under, in any case.' => 'Một phần của tên mà mục nhật ký được ghi dưới đó, không phân biệt chữ hoa chữ thường.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Cấu hình của bản cài đặt (phiên bản, môi trường, các công tắc của config/shieldon.php kèm biến môi trường đặt từng công tắc, cấu hình và route đã cache) và kết quả các bước kiểm tra của shieldon:doctor, không gọi ra mạng. Thông tin xác thực, APP_KEY, token và URL webhook chỉ là true (đã đặt) hoặc false (chưa đặt).',
    'An API key: "shd_" followed by its id and secret.' => 'Một khóa API: "shd_" theo sau là ID và phần bí mật của khóa.',
    'ISO 8601, inclusive.' => 'ISO 8601, bao gồm thời điểm này.',
    'ISO 8601, exclusive.' => 'ISO 8601, không bao gồm thời điểm này.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Không có khóa, hoặc khóa không xác định, đã bị thu hồi, đã hết hạn, được dùng từ địa chỉ không được phép, hoặc tài khoản của khóa không còn tồn tại.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'Khóa không có quyền (error.permission), hoặc tài khoản của khóa không có. Khóa có thao tác ghi cần người phê duyệt chỉ được đọc ở đây: thao tác ghi mà nó có quyền sẽ nhận phản hồi kèm error.approval_required là true; hãy thực hiện qua máy chủ MCP, hoặc bằng một khóa không cần phê duyệt.',
    'Not found.' => 'Không tìm thấy.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'Địa chỉ đã có quy tắc. Với /edge/blocklist, thông báo sẽ kết thúc bằng "; change it on the Rules page." thay vào đó.',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Dữ liệu đầu vào bị từ chối; error.fields chứa thông báo theo từng trường, error.refusal cho biết vì sao không thể tạo lệnh chặn bằng khóa.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Vượt quá giới hạn yêu cầu của khóa hoặc số lệnh chặn mỗi giờ của nó (error.refusal là "limit"), hoặc có quá nhiều khóa bị từ chối từ địa chỉ này; xem Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'Khóa có quyền, nhưng thao tác ghi của nó cần người phê duyệt: trên REST API, khóa chỉ được đọc.',
    'Why a hard limit refused a ban.' => 'Lý do một giới hạn cứng từ chối lệnh chặn.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Dòng này là gì (mcp, rest_api, debug...), hoặc tên biến môi trường trong "variables".',
    'For kind "secret", only whether it is set.' => 'Với loại "secret", chỉ cho biết đã đặt hay chưa.',
    'The config key, such as shieldon.mcp.enabled.' => 'Khóa cấu hình, ví dụ shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'Biến môi trường mà config/shieldon.php đọc giá trị từ đó.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'Trang của bảng quản trị nơi có thể thay đổi giá trị: tùy chọn của một giai đoạn được thay đổi trên thẻ của giai đoạn đó ở trang Thành phần quy tắc.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'Giai đoạn kiểm tra sở hữu tùy chọn này (ip, frequency...), hiển thị trên thẻ của giai đoạn đó ở trang Thành phần quy tắc; null với các mục khác.',
    'A value stored from the panel is in force over the configuration.' => 'Giá trị lưu từ bảng quản trị đang được áp dụng thay cho cấu hình.',
    'The command that changes it.' => 'Lệnh để thay đổi giá trị.',
    'Empty: it continues the check before it.' => 'Trống: dòng này nối tiếp mục kiểm tra phía trên.',
    'The configuration file the variables were read from.' => 'Tệp cấu hình mà các biến được đọc từ đó.',
    'The public id, after "shd_".' => 'ID công khai, sau "shd_".',
    'What the key was given.' => 'Những gì khóa được cấp.',
    'What it may do now: its scopes its account still holds.' => 'Những gì khóa hiện được làm: các phạm vi của khóa mà tài khoản vẫn còn giữ.',
    'Requests a minute.' => 'Số yêu cầu mỗi phút.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Thao tác ghi của khóa cần người phê duyệt: trên API này khóa chỉ được đọc.',
    'The most bans it may make in an hour.' => 'Số lệnh chặn tối đa khóa được tạo trong một giờ.',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon là tường lửa ứng dụng web của trang này. Hãy dùng các công cụ này để xem nó
chặn những gì và vì sao, và khi khóa cho phép, để chặn hoặc bỏ chặn một địa chỉ, hay đẩy
các lệnh chặn lên tường lửa biên.

- Hãy đọc trước: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Mọi công cụ ghi (ban_ip, unban_ip, sync_edge) đều nhận "dry_run": true để cho biết nó
  sẽ làm gì mà không thực hiện. Hãy dùng nó trước khi gọi thật, và kèm một "note" nêu lý do.
- Một số khóa cần người phê duyệt cho mọi thao tác ghi: khi đó phản hồi là "pending", và
  không có gì xảy ra cho đến khi có người phê duyệt trong bảng quản trị. Đừng yêu cầu lại.
- Một số địa chỉ không bao giờ có thể bị chặn bằng khóa: các dải nội bộ và dành riêng,
  địa chỉ của chính máy chủ, địa chỉ được cho phép và trình thu thập dữ liệu đã xác minh
  của công cụ tìm kiếm. Mỗi khóa cũng có giới hạn số lệnh chặn mỗi giờ. Phản hồi từ chối
  sẽ cho biết lý do; đừng tìm cách lách qua.',
    'Get the dashboard' => 'Lấy bảng điều khiển',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Số yêu cầu tường lửa đã chặn trong ngày qua và những ngày qua, các quy tắc đang giữ, và cấu hình của nó (công tắc, các giai đoạn, CAPTCHA, thời hạn chặn). Cần dashboard:view.',
    'Search the firewall log' => 'Tìm trong nhật ký tường lửa',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Những gì tường lửa đã làm với khách truy cập, mới nhất trước: địa chỉ, hành động (deny, challenge, queue), lý do, yêu cầu và thời điểm, có bộ lọc và phân trang. Cần logs:view.',
    'Only this IP address.' => 'Chỉ địa chỉ IP này.',
    'Only this action.' => 'Chỉ hành động này.',
    'Only this reason.' => 'Chỉ lý do này.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Từ thời điểm ISO 8601 này trở đi, ví dụ 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Trước thời điểm ISO 8601 này.',
    'The page, from 1.' => 'Trang, bắt đầu từ 1.',
    'Entries a page, 25 by default.' => 'Số mục mỗi trang, mặc định 25.',
    'List the rules' => 'Liệt kê quy tắc',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Các quy tắc đã lưu, mới nhất trước: cho phép, chặn và các lệnh chặn tạm thời của tường lửa, mỗi quy tắc kèm lý do, thời hạn và tình trạng ở tường lửa biên. Cần rules:view.',
    'Only the rule of this IP address.' => 'Chỉ quy tắc của địa chỉ IP này.',
    'Only rules of this type.' => 'Chỉ các quy tắc thuộc loại này.',
    'Rules a page, 25 by default.' => 'Số quy tắc mỗi trang, mặc định 25.',
    'Check an IP address' => 'Kiểm tra địa chỉ IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'Tình trạng của một địa chỉ IP: được cho phép, bị chặn, bị tường lửa chặn tạm thời, hoặc chưa có quy tắc; và liệu khóa có được phép chặn nó hay không (các dải nội bộ và dành riêng, địa chỉ của chính máy chủ, địa chỉ được cho phép và trình thu thập dữ liệu đã xác minh thì không bao giờ). Cần rules:view.',
    'The IPv4 or IPv6 address.' => 'Địa chỉ IPv4 hoặc IPv6.',
    'Explain why an IP address is blocked' => 'Giải thích vì sao một địa chỉ IP bị chặn',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Vì sao một địa chỉ IP bị chặn: quy tắc của nó (lệnh chặn do người tạo, hoặc lệnh chặn tạm thời của chính tường lửa và bộ lọc đã tạo ra nó), từ khi nào đến khi nào, và các mục nhật ký gần nhất của địa chỉ, tóm tắt trong một câu. Cần rules:view và logs:view.',
    'Get the edge firewalls\' status' => 'Lấy trạng thái tường lửa biên',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Các tường lửa biên (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) mà lệnh chặn vĩnh viễn được đẩy lên: tường lửa nào đang bật, có đang chỉ chạy thử (dry run) không, các vấn đề về cấu hình, và lần đồng bộ gần nhất của từng tường lửa đã thêm, gỡ và loại trừ những gì. Không bao giờ trả về thông tin xác thực. Cần edge:view.',
    'Ban an IP address' => 'Chặn địa chỉ IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Chặn một địa chỉ IP: mọi yêu cầu từ địa chỉ đó đều bị từ chối, trong "seconds" giây hoặc vĩnh viễn, và lệnh chặn được đẩy lên tường lửa biên. Chỉ áp dụng cho địa chỉ chưa có quy tắc. Không bao giờ áp dụng cho dải nội bộ hoặc dành riêng, địa chỉ của chính máy chủ, địa chỉ được cho phép hay trình thu thập dữ liệu đã xác minh, và mỗi khóa chỉ được chặn một số lần nhất định mỗi giờ. Hãy thử với dry_run trước. Với khóa có thao tác ghi cần phê duyệt, yêu cầu sẽ chờ người phê duyệt. Cần rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Thời hạn chặn; bỏ trống là vĩnh viễn.',
    'Why: shown to the person who approves it.' => 'Lý do: hiển thị cho người phê duyệt.',
    'Only say what would happen.' => 'Chỉ cho biết điều gì sẽ xảy ra.',
    'Lift the ban of an IP address' => 'Bỏ chặn địa chỉ IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Bỏ chặn một địa chỉ IP, dù lệnh chặn do người tạo hay do chính tường lửa, và đếm lại từ đầu bộ đếm của các bộ lọc cho địa chỉ đó, trừ khi reset_counters là false. Hãy thử với dry_run trước. Với khóa có thao tác ghi cần phê duyệt, yêu cầu sẽ chờ người phê duyệt. Cần rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Đếm lại từ đầu bộ đếm của các bộ lọc cho địa chỉ này (mặc định), để nó không bị yêu cầu xác minh lại ngay.',
    'Sync the edge firewalls' => 'Đồng bộ tường lửa biên',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Đưa ngay một lần đồng bộ các lệnh chặn vĩnh viễn lên tường lửa biên vào hàng đợi, giống nút Đồng bộ của bảng quản trị, trừ khi đã có một lần trong hàng đợi. Hãy thử với dry_run trước. Với khóa có thao tác ghi cần phê duyệt, yêu cầu sẽ chờ người phê duyệt. Cần edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Nơi lưu từng loại dữ liệu (bộ đếm, quy tắc, nhật ký, cài đặt): store hoặc kết nối, driver và bảng, hoặc class mà ứng dụng bind thay thế, và liệu mọi máy chủ có thấy cùng một dữ liệu hay không.',
    'The firewall is switched on (shieldon.enabled).' => 'Tường lửa đang bật (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Các giai đoạn kiểm tra đang bật, theo thứ tự chạy: giai đoạn ghi bằng tên class, thành phần tạo trong bảng quản trị ghi dạng component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Thời gian khách truy cập bị yêu cầu xác minh vẫn bị chặn; null khi việc xác minh chỉ kéo dài bằng khoảng thời gian đã kích hoạt nó.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Vi phạm lặp lại trong khi đang bị chặn sẽ chuyển lệnh chặn tạm thời thành vĩnh viễn.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Các yêu cầu bị chặn và bị yêu cầu xác minh được ghi nhật ký (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Các nhà cung cấp đang bật (edge.drivers).',
    'A sync only logs what it would change.' => 'Lần đồng bộ chỉ ghi nhật ký những gì sẽ thay đổi.',
    'The most bans pushed, the most recent first.' => 'Số lệnh chặn tối đa được đẩy lên, ưu tiên mới nhất.',
    'Why a provider cannot be used, by its name.' => 'Lý do không dùng được một nhà cung cấp, theo tên nhà cung cấp.',
    'The last sync of each provider; null when they cannot be read.' => 'Lần đồng bộ gần nhất của từng nhà cung cấp; null khi không đọc được.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Preset proxy tin cậy (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Số mục đang giữ, số lệnh chặn đang chờ và bị loại trừ, và số mục đang giữ mà lần đồng bộ tiếp theo sẽ gỡ.',
    'Bans past max_entries, which are not pushed.' => 'Các lệnh chặn vượt quá max_entries, không được đẩy lên.',
    'A sync is queued and has not started.' => 'Đã có một lần đồng bộ trong hàng đợi và chưa bắt đầu.',
    'Bans left out, by why.' => 'Các lệnh chặn bị bỏ qua, theo lý do.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Số mục nhà cung cấp đang giữ sau lần đồng bộ; null khi không đọc được danh sách.',
    'Why the sync failed; null when it succeeded.' => 'Lý do đồng bộ thất bại; null khi thành công.',
    'The provider\'s last sync; null before the first.' => 'Lần đồng bộ gần nhất của nhà cung cấp; null trước lần đầu tiên.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Khi keep_ban là false: các địa chỉ đã được bỏ chặn.',
    'With keep_ban false: the addresses that had no ban.' => 'Khi keep_ban là false: các địa chỉ vốn không bị chặn.',
    'With keep_ban true: the addresses added to never_block.' => 'Khi keep_ban là true: các địa chỉ đã thêm vào never_block.',
    'With keep_ban true: never_block as it is now.' => 'Khi keep_ban là true: never_block ở trạng thái hiện tại.',
    'Active rules by type.' => 'Số quy tắc đang áp dụng theo loại.',
    'Logged requests of the last 24 hours by action.' => 'Số yêu cầu được ghi nhật ký trong 24 giờ qua, theo hành động.',
    'Logged requests of the last "days" days by action.' => 'Số yêu cầu được ghi nhật ký trong "days" ngày qua, theo hành động.',
    'Until it expires; null when it never does.' => 'Thời điểm hết hạn; null nếu không bao giờ hết hạn.',
    'Requests the address kept sending while banned.' => 'Số yêu cầu địa chỉ vẫn tiếp tục gửi trong khi bị chặn.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'Tình trạng của quy tắc ở tường lửa biên; null với quy tắc chưa bao giờ được đẩy lên. Chỉ có trong danh sách.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Được mọi nhà cung cấp giữ, được một số nhà cung cấp giữ, bị loại khỏi tất cả, hoặc chưa được đẩy lên.',
    'Why it is kept off a provider.' => 'Lý do bị loại khỏi một nhà cung cấp.',
    'Where it stands with each provider, by its name.' => 'Tình trạng ở từng nhà cung cấp, theo tên nhà cung cấp.',
    'The entry as the provider holds it.' => 'Mục nhập đúng như nhà cung cấp đang giữ.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Đang giữ và được lần đồng bộ tiếp theo giữ lại, đang giữ và bị lần đồng bộ đó gỡ, được lần đồng bộ đó thêm vào, hoặc bị loại trừ.',
    'Why it is kept off or taken off.' => 'Lý do bị loại trừ hoặc bị gỡ.',
    'The ban it stands for; null when there is none.' => 'Lệnh chặn mà mục này đại diện; null khi không có.',
    'The values it takes, when it takes only some.' => 'Các giá trị được chấp nhận, khi chỉ chấp nhận một số giá trị.',
    'Values it is likely to take; others are accepted.' => 'Các giá trị thường gặp; giá trị khác vẫn được chấp nhận.',
    'The value in force.' => 'Giá trị đang áp dụng.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'Giá trị do config/shieldon.php đặt, sẽ được khôi phục khi bỏ giá trị đã lưu.',
    'The provider\'s list was read.' => 'Đã đọc được danh sách của nhà cung cấp.',
    'It could not be read.' => 'Không đọc được danh sách.',
    'With keep_ban false: the bans lifted.' => 'Khi keep_ban là false: các lệnh chặn đã được gỡ.',
    'With keep_ban true: the addresses kept off the edge.' => 'Khi keep_ban là true: các địa chỉ không được đẩy lên mạng biên.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Với thông tin xác thực, vốn luôn có value và default là null: có giá trị nào đang áp dụng hay không.',
    'For a credential: whether config/shieldon.php gives one.' => 'Với thông tin xác thực: config/shieldon.php có cung cấp giá trị hay không.',
];
