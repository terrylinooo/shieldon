# REST API

[Tất cả tài liệu](README.md)

Một REST API nằm tại `{panel.path}/api/v1` (`/shieldon/api/v1`) cho phép các script
và tác nhân AI đọc và thay đổi những gì bảng quản trị thực hiện. Trang này trình bày cách tạo
khóa, gọi API, phân trang và lỗi, các giới hạn, tài liệu OpenAPI
và phần tài liệu API ngay trong bảng quản trị. Tác nhân AI cũng có thể dùng chính các khóa đó
thông qua [máy chủ MCP](mcp.md).

## Phạm vi hỗ trợ

API đọc và thay đổi bảng tổng quan, quy tắc, nhật ký, tường lửa biên
(trạng thái, đồng bộ, kiểm tra kết nối, danh sách chặn), các
cài đặt đang có hiệu lực (chỉ đọc), nhật ký kiểm toán và báo cáo của
[trang Hệ thống](admin-panel.md) (`GET /system`, chỉ
đọc, không kèm các bước kiểm tra mạng). API sử dụng khóa API, không bao giờ dùng session:
không cookie, không CSRF token.

Tài khoản, khóa API, cài đặt và thông tin xác thực biên chỉ được thay đổi trong
bảng quản trị. Tại đó, thay đổi cài đặt cần `settings:update`; quản lý
tài khoản, tạo khóa, thay đổi thông tin xác thực biên và thay đổi pipeline
làm nới lỏng lớp bảo vệ cũng yêu cầu nhập lại mật khẩu (hoặc mã xác thực)
([chế độ sudo](panel-accounts.md)). Pipeline
và các thành phần quy tắc hiện chưa có trong API.

Đặt `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) để tắt API;
khi dùng route cache, hãy chạy lại `php artisan route:cache`.
`shieldon.api.middleware` chạy trước khi khóa được kiểm tra. Khóa gắn liền với
tài khoản riêng của bảng quản trị, vì vậy ở chế độ gate thì API và trang Khóa API
sẽ không khả dụng.

## Khóa API

![Trang Khóa API: các nút kết nối tác nhân AI hoặc tạo khóa, bảng khóa với tài khoản, phạm vi và giới hạn, ngày hết hạn và lần sử dụng cuối, cùng thẻ endpoint của máy chủ MCP.](../../images/panel-api-keys.png)

Tạo khóa trên trang Khóa API của bảng quản trị (`api_keys:create`; thao tác này yêu cầu nhập lại
mật khẩu sau 15 phút). Đặt cho khóa một cái tên, thời hạn hết hạn (90 ngày
trừ khi bạn chọn khác, `shieldon.api.key_days`, tối đa
`shieldon.api.max_key_days`, 365; chỉ Owner mới được tạo khóa không bao giờ
hết hạn), tùy chọn các địa chỉ hoặc dải CIDR được phép sử dụng khóa và
giới hạn tần suất mỗi phút riêng của khóa (tối đa `shieldon.api.max_rate_limit`,
1.000), rồi đánh dấu các phạm vi (scopes) của nó. Bạn chỉ có thể chọn những quyền mà chính bạn đang nắm giữ,
và ban đầu chỉ có quyền xem (view) được đánh dấu, nên khóa chỉ có thể đọc trừ khi bạn cấp
thêm quyền. Khóa tạo cho tác nhân AI cũng có thể yêu cầu người phê duyệt đối với
các thao tác ghi của nó; xem [Tác nhân AI và MCP](mcp.md).

Khóa chỉ được hiển thị một lần, kèm nút sao chép: `shd_` và id của khóa,
sau đó là phần bí mật của nó. Shieldon chỉ lưu mã băm SHA-256 của phần bí mật, nên một khóa
bị mất sẽ không thể đọc lại; hãy tạo khóa mới và thu hồi khóa cũ. Tiền tố
`shd_` giúp các công cụ quét bí mật phát hiện khóa bị rò rỉ
(`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Một khóa không bao giờ làm được nhiều hơn tài khoản sở hữu nó: quyền của tài khoản được
đọc trên mỗi yêu cầu, nên khóa sẽ mất phạm vi ngay thời điểm tài khoản của nó
bị thu hồi quyền. Khóa không bao giờ hết hạn sẽ ngừng hoạt động một khi tài khoản của nó không còn
là Owner nữa. Xóa tài khoản sẽ thu hồi luôn các khóa của tài khoản đó. Trang này
liệt kê mọi khóa kèm tài khoản, các phạm vi (và những gì còn lại khi
tài khoản bị mất bớt quyền), thời hạn hết hạn và lần dùng cuối (thời gian và địa chỉ IP);
thu hồi một khóa (`api_keys:delete`) sẽ chặn khóa đó ngay lập tức.

Việc tạo, thu hồi và mọi thay đổi thực hiện bằng khóa đều được ghi vào
[nhật ký kiểm toán](admin-panel.md), dưới tên khóa và tên tài khoản
của nó; điều tương tự cũng xảy ra với khóa bị từ chối (sai phần bí mật, hết hạn, đến từ địa chỉ
không được phép, hoặc khóa không hết hạn gắn với tài khoản không còn là
Owner).

## Gọi API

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

## Phân trang và lỗi

Danh sách nhận `page` và `per_page` (tối đa 100) và trả về
`{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`.
Mọi lỗi đều có cùng một cấu trúc, bất kể nguyên nhân:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Trạng thái | Khi nào |
|---|---|---|
| `unauthenticated` | 401 | Không có khóa, hoặc khóa bị từ chối. |
| `forbidden` | 403 | Khóa thiếu `permission` được nêu trong phản hồi. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Kèm header `Allow` liệt kê các phương thức đường dẫn hỗ trợ. |
| `conflict` | 409 | Địa chỉ đã có quy tắc rồi. |
| `invalid` | 422 | Kèm `fields`. |
| `throttled` | 429 | Kèm `retry_after`. |
| `server_error` | 500 | Ngoại lệ không bao giờ bị lộ ra ngoài. |

## Giới hạn

- Mỗi khóa có thể gửi `shieldon.api.rate_limit` (60) yêu cầu mỗi phút
  trừ khi được cấp giới hạn riêng; phản hồi mang các header `X-RateLimit-Limit` và
  `X-RateLimit-Remaining`.
- Một địa chỉ gửi 20 khóa bị từ chối trong một phút sẽ bị chặn trong phần thời gian
  còn lại của phút đó.
- Lệnh cấm tạo bằng khóa phải tuân thủ các
  [giới hạn cứng](mcp.md) của máy chủ MCP: bị từ chối với
  `invalid` và `refusal` nêu lý do (`reserved`, `never_block`,
  `allowed`, `trusted_bot`, `unchecked`), hoặc `throttled` với
  `refusal: "limit"` khi vượt quá số lệnh cấm mỗi giờ của khóa
  (`shieldon.api.bans_per_hour`, 20, trừ khi khóa được cấp giới hạn riêng).
- Một khóa mà thao tác ghi cần người phê duyệt thì chỉ có thể đọc tại đây: thao tác ghi
  bị từ chối với `forbidden` kèm `approval_required: true` (hãy thực hiện qua
  máy chủ MCP, hoặc dùng khóa không yêu cầu phê duyệt).

## Tài liệu OpenAPI

Tài liệu OpenAPI 3.1 được phục vụ tại `/shieldon/api/v1/openapi.json`
(có khóa API) và lưu trong [openapi.json](openapi.json); mỗi thao tác
đều ghi tên quyền tương ứng trong `x-shieldon-permission`.

## Trong bảng quản trị

![Trang Tài liệu API: tab REST API với URL cơ sở của bản cài đặt này, nút tải xuống OpenAPI, header xác thực và các tham số phân trang.](../../images/panel-api-docs.png)

Liên kết **Tài liệu API** ở góc trên bên phải bảng quản trị (dành cho tài khoản có
`api_keys:view`) mở chính tài liệu này để đọc ngay trong bảng quản trị: tab
**REST API** hiển thị URL cơ sở của bản cài đặt này và API có đang bật hay không,
cách xác thực, cấu trúc lỗi và phân trang, sau đó là từng endpoint theo thẻ (tag)
với phạm vi cần thiết, tham số, thân yêu cầu và phản hồi, cùng ví dụ curl
với `shd_YOUR_KEY` thay cho khóa thật, cộng thêm nút
**Tải xuống openapi.json**. Không có thao tác nào ở đó gửi yêu cầu thật cả. Trang này
hiển thị theo ngôn ngữ của bảng quản trị; tệp tài liệu tải về vẫn giữ bằng
tiếng Anh. Bảng quản trị đọc nó từ `GET {panel.path}/api/docs/openapi.json`
bằng session của mình, được tạo bởi cùng `OpenApi::document()` như bản của API
và bản lưu trong kho mã nguồn, với URL của bản cài đặt này làm server. Tab
**MCP** được mô tả trong [Tác nhân AI và MCP](mcp.md).

## Xem thêm

- [Tác nhân AI và MCP](mcp.md): dùng chính các khóa đó cho tác nhân AI.
- [Tài khoản bảng quản trị](panel-accounts.md): các quyền mà
  phạm vi của khóa lấy từ đó.
