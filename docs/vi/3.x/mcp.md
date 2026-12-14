# Tác nhân AI và MCP

[Tất cả tài liệu](README.md)

Shieldon cung cấp một máy chủ [MCP](https://modelcontextprotocol.io) (Model Context
Protocol) tại `{panel.path}/mcp` (`/shieldon/mcp`), giúp một tác nhân AI
như Claude Code hoặc bất kỳ MCP client nào khác có thể xem tường lửa đang chặn
những gì và tại sao, và khi bạn cho phép, có thể cấm hoặc gỡ cấm một địa chỉ hay đẩy
các lệnh cấm lên tường lửa biên. Nó đăng nhập bằng khóa API, chính là các
khóa của [REST API](api.md), và không thể làm gì vượt quá phạm vi (scopes) của khóa.
Trang này trình bày cách bật máy chủ, tạo khóa cho tác nhân,
các công cụ (tools), quy trình phê duyệt, giới hạn cứng và cách kết nối client.

## Bật máy chủ

Máy chủ được xây dựng trên gói chính thức [laravel/mcp](https://github.com/laravel/mcp)
(`^1.4`), gói mà Shieldon gợi ý nhưng không bắt buộc:

```bash
composer require laravel/mcp
```

Khi đã cài gói này thì endpoint sẽ xuất hiện; nếu chưa cài, hoặc khi
`SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), sẽ hoàn toàn không có
route `/mcp` nào. Hãy chạy `php artisan migrate` sau khi nâng cấp Shieldon:
các yêu cầu chờ phê duyệt nằm trong bảng `shieldon_approvals`, và bảng khóa
được bổ sung thêm hai cột.

Route được quyết định vào lúc các route được đăng ký. Nếu ứng dụng cache
chúng (`php artisan route:cache` hoặc `optimize`, như hầu hết các bản triển khai),
hãy chạy lại lệnh đó sau khi cài đặt `laravel/mcp` hoặc thay đổi
`SHIELDON_MCP_ENABLED`; khi có config cache, hãy chạy
`php artisan config:clear` (hoặc `config:cache`) trước sau khi sửa `.env`.
Trang Khóa API và trang Hệ thống của bảng quản trị sẽ báo cáo trạng thái endpoint
từ các route đã cache vào lúc đó, nên chúng sẽ không bao giờ báo sẵn sàng
khi chưa có route ("không có trong các route đã cache").

Giống như REST API, endpoint này không lưu trạng thái (stateless): không session, cookie hay CSRF
token, cần có khóa trên mọi yêu cầu (`Authorization: Bearer shd_...`), áp dụng
giới hạn tần suất mỗi phút của khóa, và không khả dụng ở chế độ gate, nơi không tồn tại khóa.
`shieldon.mcp.middleware` chạy trước khi khóa được kiểm tra.

## Trong bảng quản trị

Trang **Khóa API** của bảng quản trị có thẻ **Kết nối tác nhân AI (MCP)**
(nút ở đầu trang sẽ cuộn nhanh tới thẻ này). Thẻ hiển thị:

- URL endpoint của bản cài đặt này, được tạo từ địa chỉ dùng để truy cập
  bảng quản trị cùng `shieldon.panel.path` (và `shieldon.panel.domain`);
- máy chủ đã sẵn sàng, đang tắt với
  `SHIELDON_MCP_ENABLED=false`, đang chờ cài `laravel/mcp` (kèm dòng lệnh
  `composer require` cần chạy), hay bị thiếu trong các route đã cache;
- cấu hình khóa được khuyến nghị (bên dưới), các công cụ cùng phạm vi mà mỗi công cụ cần,
  lệnh cho Claude Code và một khối `mcpServers` để sao chép, với
  `shd_YOUR_KEY` thay thế cho khóa thật.

Ngay sau khi tạo khóa, chính lệnh và khối cấu hình đó sẽ hiển thị với
khóa mới đã được điền sẵn. Đó là lần duy nhất: Shieldon chỉ lưu mã băm của khóa,
nên một khi đóng thẻ đó lại thì khóa không thể hiển thị lại được nữa.

Tab **MCP** trong **Tài liệu API** của bảng quản trị (liên kết ở góc trên bên phải,
`api_keys:view`) là tài liệu tham chiếu: endpoint và trạng thái tồn tại,
giao thức truyền tải (Streamable HTTP) và header khóa, cấu hình cho các client,
hàng rào bảo vệ và giới hạn cứng, hướng dẫn mà máy chủ gửi cho tác nhân,
và từng công cụ kèm tiêu đề, mô tả, tham số (tên, kiểu,
bắt buộc hay không, mô tả), các phạm vi cần thiết, có thực hiện ghi hay không,
`dry_run` và cơ chế phê duyệt. Tab này được xây dựng từ chính định nghĩa công cụ của máy chủ
(`Shieldon\Laravel\Enums\McpTool`, danh sách mà máy chủ
đăng ký), nên nó liệt kê các công cụ và tham số ngay cả trước khi
cài `laravel/mcp`, đồng thời chỉ rõ thành phần nào đang thiếu. Phần tham số cần
Laravel 12.41 trở lên; tab này sẽ thông báo nếu chạy trên Laravel cũ hơn. Tab
hiển thị theo ngôn ngữ của bảng quản trị; nội dung mà tác nhân đọc vẫn giữ bằng tiếng Anh.

## Tạo khóa cho tác nhân

Tạo khóa trên trang [Khóa API](api.md) của bảng quản trị, tương tự như cho một script:

1. Đặt tên theo tác nhân và nơi nó chạy ("Claude Code trên laptop của Ada"),
   để nhật ký kiểm toán và trang Phê duyệt ghi rõ ai đã yêu cầu.
2. Chỉ đánh dấu các phạm vi mà những công cụ bạn muốn dùng cần tới (bên dưới). Quyền xem
   được đánh dấu sẵn, nên khóa mới chỉ đọc trừ khi bạn cấp thêm quyền.
3. Giữ nguyên dấu chọn **Các thao tác ghi cần người phê duyệt** (mặc định). Khi đó
   các lệnh cấm, gỡ cấm và đồng bộ của tác nhân sẽ chờ trên trang Phê duyệt cho đến khi
   có người chấp thuận.
4. Giữ thời hạn hết hạn ngắn, thêm các địa chỉ IP nguồn nếu chúng
   cố định, và đặt **Số lần cấm mỗi giờ** thấp hơn mặc định nếu muốn.

Thiết lập được khuyến nghị là một khóa có quyền đọc, cộng thêm `rules:create` (và
`rules:delete` hoặc `edge:sync` nếu muốn) kèm bật chế độ phê duyệt: tác nhân
tự điều tra và đề xuất thay đổi, còn con người quyết định.
Chỉ bỏ chọn phê duyệt đối với tác nhân bạn tin tưởng để nó tự hành động độc lập, và ngay cả khi đó
các giới hạn cứng bên dưới vẫn có hiệu lực.

Một khóa có thao tác ghi cần phê duyệt chỉ có thể đọc trên REST API:
hàng đợi phê duyệt thuộc về máy chủ MCP, nên cùng khóa đó không thể ghi vòng qua
hệ thống bằng `curl`. Mọi thao tác ghi thử trên REST API đều bị từ chối với mã 403,
`error.approval_required: true` và thông báo giải thích lý do.

## Các công cụ

| Công cụ | Chức năng | Phạm vi |
|---|---|---|
| `get_dashboard` | Những gì tường lửa đã chặn trong ngày qua và nhiều ngày qua, các quy tắc đang giữ, cấu hình hiện tại | `dashboard:view` |
| `search_logs` | Nhật ký tường lửa, mới nhất trước, lọc theo địa chỉ, hành động, lý do và thời gian, có phân trang | `logs:view` |
| `list_rules` | Các lệnh cho phép và lệnh cấm đã lưu, kèm thời hạn và trạng thái tại biên | `rules:view` |
| `check_ip` | Trạng thái hiện tại của một địa chỉ, và khóa có được phép cấm nó hay không | `rules:view` |
| `explain_ip` | Lý do một địa chỉ bị chặn: quy tắc của nó (do ai hoặc bộ lọc nào, từ khi nào, đến khi nào) và các mục nhật ký gần nhất, tóm tắt thành một câu | `rules:view`, `logs:view` |
| `get_edge_status` | Các tường lửa biên, vấn đề cấu hình và lần đồng bộ cuối của chúng (không bao giờ lộ thông tin xác thực) | `edge:view` |
| `ban_ip` | Cấm một địa chỉ chưa có quy tắc nào, trong `seconds` giây hoặc vĩnh viễn | `rules:create` |
| `unban_ip` | Gỡ lệnh cấm và đặt lại bộ đếm của các bộ lọc trừ khi `reset_counters` là false | `rules:delete` |
| `sync_edge` | Đưa vào hàng đợi một lượt đồng bộ các lệnh cấm vĩnh viễn lên tường lửa biên ngay lập tức | `edge:sync` |

Máy chủ chỉ liệt kê các công cụ mà khóa được phép dùng, và kiểm tra lại phạm vi
trên mỗi lần gọi, cũng như khi quyền của chính tài khoản bị thu hẹp. Các công cụ
gọi trực tiếp các controller và Core Action của bảng quản trị, nên tác nhân đọc đúng những gì
bảng quản trị hiển thị và mọi thay đổi đều đi qua cùng các bước kiểm tra.

### Công cụ ghi

Mỗi công cụ ghi đều nhận:

- `dry_run`: `true` trả về những gì lời gọi sẽ làm (`would`), liệu nó
  có phải chờ phê duyệt hay không và đối với lệnh cấm, khóa còn bao nhiêu lượt cấm
  trong giờ này, mà không thay đổi gì. Không có gì được ghi nhật ký cho một lần chạy thử.
- `note`: lý do theo lời của tác nhân (tối đa 500 ký tự), hiển thị cho
  người phê duyệt xem.

Kết quả trả về là `status: "done"` kèm nội dung đã thực hiện, hoặc đối với khóa có
thao tác ghi cần phê duyệt là `status: "pending"` kèm id yêu cầu và
thời điểm hết hạn: chưa có gì xảy ra cả, và tác nhân không nên yêu cầu lại nữa.

Một sự từ chối (giới hạn cứng, địa chỉ đã có quy tắc, không có lệnh cấm nào để
gỡ, không có tường lửa biên nào đang bật) sẽ trả về lỗi công cụ kèm thông báo để tác nhân có thể
xử lý tiếp.

## Phê duyệt

![Trang Phê duyệt: các yêu cầu đang chờ từ khóa API của tác nhân AI, mỗi yêu cầu gồm thay đổi được đề xuất, ghi chú của tác nhân, tên khóa, thời điểm và địa chỉ gửi yêu cầu, thời hạn hết hạn, cùng các nút phê duyệt hoặc từ chối.](../../images/panel-approvals.png)

Trang Phê duyệt của bảng quản trị (`approvals:view`) liệt kê những gì tác nhân đã yêu cầu:
thay đổi được diễn giải thành lời, ghi chú của tác nhân, khóa, thời điểm và nơi
yêu cầu được gửi, cùng thời hạn hết hạn. Khi phê duyệt một yêu cầu (`approvals:update`
và quyền tương ứng của chính thay đổi đó, để không ai phê duyệt được thứ mà chính họ không thể
tự làm), thay đổi sẽ được áp dụng ngay lập tức, ghi nhận dưới tên người đã
phê duyệt; từ chối thì không làm gì cả. Mỗi yêu cầu chỉ được quyết định một lần.
Bộ quyền Operator và Admin có thể phê duyệt; Viewer chỉ xem được danh sách.

Không ai phải ngồi canh trang này: mỗi yêu cầu được gửi tới các
[kênh cảnh báo](alerts.md) ngay khi phát sinh, nêu tên khóa, thay đổi,
địa chỉ và ghi chú của tác nhân, kèm liên kết dẫn thẳng tới trang. Đó là sự kiện
`approval_requested`, mặc định được bật; hãy gỡ nó khỏi
`notifications.events` (trong file cấu hình hoặc trang Cài đặt) để tắt. Những
cảnh báo này không bị giới hạn tần suất (throttle), vì mỗi yêu cầu đều đang chờ quyết định. Liên kết
được tạo dựa trên `app.url`, nên hãy đưa vào đó cả thư mục con nếu ứng dụng được phục vụ
dưới thư mục con. Mỗi yêu cầu cũng phát đi sự kiện
`Shieldon\Laravel\Events\ApprovalRequested` để listener của riêng bạn lắng nghe.
Nếu chưa thiết lập kênh cảnh báo nào, sẽ không có thông báo được gửi và các yêu cầu sẽ hết hạn mà không ai biết,
nên hãy thiết lập một kênh trước khi cấp các khóa yêu cầu phê duyệt.

Một khóa có thể có tối đa 50 yêu cầu đang chờ cùng lúc (khi một yêu cầu được quyết định hoặc hết hạn sẽ giải phóng
chỗ của nó), được đếm dưới một khóa đồng bộ (lock) để các yêu cầu gửi đồng thời không thể vượt
quá giới hạn này. Lock nằm trong kho cache cài đặt (settings cache store), kho này phải được mọi
máy chủ dùng chung: redis hoặc database (file chỉ dùng trên một máy đơn lẻ; tuyệt đối không dùng
array).

Trước khi một yêu cầu được phê duyệt thực sự chạy, nó được kiểm tra lại: khóa phải vẫn
tồn tại, chưa hết hạn và còn giữ phạm vi, và thay đổi vẫn phải
hợp lệ, bao gồm cả các giới hạn cứng. Nếu không, nó bị đánh dấu thất bại, không có gì được
thực hiện, và trang sẽ nêu rõ lý do. Một yêu cầu không được quyết định trong vòng
`shieldon.mcp.approval_minutes` (1440, một ngày) sẽ hết hạn. `shieldon:prune`
xóa các yêu cầu đã quyết định hoặc hết hạn quá
`shieldon.mcp.approval_retention_days` (30) ngày trước; nhật ký kiểm toán vẫn giữ lại các
quyết định.

## Giới hạn cứng

Không một khóa, phạm vi hay lượt phê duyệt nào vượt qua được các giới hạn này, trên cả máy chủ MCP lẫn
REST API. Một khóa không bao giờ được phép cấm:

- dải địa chỉ riêng tư hoặc dành riêng (RFC 1918, loopback, link-local,
  dải tài liệu và các dải mục đích đặc biệt khác, cả IPv4 và IPv6);
- một địa chỉ nằm trong `shieldon.edge.never_block`: địa chỉ của chính máy chủ,
  các bộ cân bằng tải, văn phòng của bạn;
- một địa chỉ đã được cho phép, nằm trong danh sách cho phép ở phần cài đặt hoặc dưới dạng quy tắc
  cho phép (allow rule);
- một trình thu thập dữ liệu đáng tin cậy, máy tìm kiếm hoặc mạng xã hội đã xác minh
  qua DNS (`TrustedBotRule`), bất kể `edge.skip_trusted_bots` đặt là gì.

Nếu không đọc được các danh sách đó, mọi lệnh cấm thực hiện bằng khóa đều bị từ chối cho đến khi
đọc lại được. Và mỗi khóa tạo tối đa `shieldon.api.bans_per_hour` (20)
lệnh cấm mỗi giờ, hoặc con số được cấp riêng cho khóa đó (từ 0 đến 1000; 0 là không cho phép); vượt quá
con số này, lệnh cấm bị từ chối cho đến hết giờ (trả về 429 kèm `Retry-After` trên
REST API). Chạy thử (`dry_run`) không bị tính vào giới hạn. Khi bật phê duyệt, mỗi lệnh cấm được tính
ngay lúc được yêu cầu, bất kể sau đó được chấp thuận, bị từ chối hay hết hạn:
giới hạn này kiểm soát luôn số lệnh cấm mà tác nhân có thể đề xuất. Người dùng
thao tác cấm trực tiếp trên bảng quản trị không bị ràng buộc bởi các giới hạn này: họ thấy rõ mình đang cấm gì.

`check_ip` cho tác nhân biết trước liệu một địa chỉ có được bảo vệ hay không
(`never_banned_by_keys`), để tác nhân khỏi cần thử.

## Nhật ký kiểm toán

Mọi thay đổi thực hiện qua máy chủ MCP đều được ghi vào
[nhật ký kiểm toán](admin-panel.md) dưới danh nghĩa thao tác bằng khóa (gồm
public id, tên khóa và tài khoản của khóa): chính lệnh cấm, gỡ cấm hoặc đồng bộ, mỗi
yêu cầu phê duyệt (`approvals.request`), và mỗi lệnh cấm bị giới hạn cứng
từ chối (`rules.ban_refused`). Các quyết định được ghi dưới tên người đã
thực hiện (`approvals.approve`, `approvals.reject`,
`approvals.approve_failed`), và thay đổi do phê duyệt tạo ra sẽ ghi rõ
yêu cầu mà nó bắt nguồn từ đó.

## Kết nối client

Endpoint giao tiếp bằng giao thức truyền tải Streamable HTTP của MCP. Hãy dùng HTTPS khi ra ngoài
máy cục bộ của bạn: khóa được truyền trong một HTTP header.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Hoặc đặt trong tệp `.mcp.json` của dự án, đọc khóa từ biến môi trường để
không đưa khóa vào kho mã nguồn:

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

**Các client khác.** Bất kỳ MCP client nào hỗ trợ Streamable HTTP và gửi được
header đều hoạt động theo cách tương tự: dùng URL trên và
`Authorization: Bearer shd_...`. Client chỉ hỗ trợ stdio có thể
kết nối thông qua cầu nối như `mcp-remote` (header được truyền qua
biến môi trường, không có khoảng trắng sau dấu hai chấm vì
một số client tách tham số theo khoảng trắng):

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

Sau đó hãy thử hỏi, ví dụ: "Why was 203.0.113.7 blocked yesterday?" hoặc
"Look at what was blocked in the last hour and propose bans for the
worst offenders." Khi bật chế độ phê duyệt, các lệnh cấm sẽ xuất hiện trên trang
Phê duyệt để bạn chấp thuận.

## Giữ khóa an toàn

- Coi khóa như mật khẩu: giữ khóa trong biến môi trường hoặc
  trình quản lý bí mật (secret store), không bao giờ lưu trong tệp được commit. Tiền tố `shd_` giúp các trình quét
  bí mật phát hiện khóa bị lộ; hãy thu hồi nó trên trang Khóa API và khóa sẽ
  ngừng hoạt động ngay lập tức.
- Dùng một khóa riêng cho mỗi tác nhân và mỗi máy, để khi thu hồi chỉ ảnh hưởng riêng khóa đó và
  nhật ký kiểm toán phân biệt được chúng với nhau.
- Tác nhân đọc các văn bản không đáng tin cậy (đường dẫn nhật ký, user-agent); khi bật
  phê duyệt, một prompt bị tiêm nhiễm (prompt injection) trong nhật ký tệ nhất cũng chỉ đề xuất được một thay đổi
  để con người xem xét lại.

## Xem thêm

- [REST API](api.md): các khóa và chính những thao tác đó qua HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md):
  cách danh mục công cụ và tài liệu API được xây dựng, dành cho người đóng góp mã nguồn.
