# Lệnh Artisan và facade

[Tất cả tài liệu](README.md)

Mọi thứ bảng quản trị làm được cũng đều có thể thực hiện từ máy chủ. Trang này
liệt kê các lệnh Artisan của Shieldon, facade `Shieldon` dùng trong mã của riêng
bạn và các sự kiện mà Shieldon phát đi.

## Các lệnh

| Lệnh | |
|---|---|
| `shieldon:install [--force]` | Xuất bản cấu hình và các tệp bảng quản trị; đề xuất chạy migrate và tạo tài khoản Owner đầu tiên. `--force` ghi đè cấu hình đã xuất bản trước đó. |
| `shieldon:admin {task} [username]` | Quản lý tài khoản của bảng quản trị: `create`, `password`, `delete`, `list`, `reset-2fa`. Xem [Tài khoản bảng quản trị](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Kiểm tra thiết lập; `--edge` cũng truy vấn từng nhà cung cấp biên để lấy danh sách của nó. Trang Hệ thống của bảng quản trị chạy cùng các bước kiểm tra này. |
| `shieldon:ban {ip} [--seconds=]` | Cấm một địa chỉ, vĩnh viễn hoặc trong một khoảng thời gian. CAPTCHA không thể gỡ bỏ lệnh cấm này. |
| `shieldon:unban {ip} [--keep-counters]` | Gỡ lệnh cấm và đặt lại bộ đếm của địa chỉ (`--keep-counters` giữ lại bộ đếm, nên client vẫn vượt ngưỡng sẽ tiếp tục bị thử thách). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Liệt kê các lệnh cho phép và lệnh cấm đã lưu, mới nhất trước (`--type`: `allow`, `deny` hoặc `temporary_deny`; 50 mục mỗi trang). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Xóa các quy tắc đã hết hạn, nhật ký cũ, các mục nhật ký kiểm toán cũ và các yêu cầu phê duyệt cũ; hãy lập lịch chạy hàng ngày. |
| `shieldon:migrate-config {path} [--dry-run]` | Chuyển đổi tệp `config.json` của 2.x thành các cài đặt mới. Xem [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Tạo tệp bẫy honeypot, liệt kê các bẫy (`--json`: danh sách đường dẫn, cho quy trình build không dùng Vite), hoặc kiểm tra xem có route nào trùng với bẫy không. Xem [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | In ra thứ tự kiểm tra đang có hiệu lực và các giai đoạn đã bật/tắt trên trang Thành phần quy tắc; `--reset` đưa chúng về lại `shieldon.stages`, sau khi hỏi xác nhận (`--force` khi không có terminal tương tác). Xem [Thành phần quy tắc](rule-components.md). |
| `shieldon:alert-test` | Gửi một cảnh báo thử nghiệm tới mọi kênh và báo cáo kết quả từng kênh. Xem [Cảnh báo](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Đẩy các lệnh cấm vĩnh viễn lên các tường lửa biên; hãy lập lịch chạy định kỳ. Xem [Tường lửa biên](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Làm mới dải địa chỉ đã công bố của biên cho cấu hình sẵn trusted-proxy, lưu trong cơ sở dữ liệu mà mọi máy chủ đều đọc; hãy lập lịch chạy hàng tuần. `--file` đọc tệp tải về từ nhà cung cấp (service tags của Azure); `--path` ghi ra tệp trong một thư mục thay thế, dành cho PHP thuần. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` và
`shieldon:pipeline --reset` được ghi lại trong
[nhật ký kiểm toán](admin-panel.md).

## Facade

Các thao tác tương tự khi gọi từ mã nguồn:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

Facade cũng có `unban($ip, resetCounters: false)`, `allow($ip,
seconds: ...)` cho lệnh cho phép có thời hạn, `revokeAllow($ip)`,
`resetCounters($ip)`, `settings()` (các cài đặt đang có hiệu lực),
`updateSettings($values, forget: [...])` để đưa các khóa về lại giá trị trong
cấu hình, và `prune($logDays)`.

`updateSettings()` ghi cài đặt trực tiếp, không thực hiện
[kiểm tra thứ tự](rule-components.md) đối với các khóa
`pipeline.*`; hãy thực hiện việc sắp xếp thứ tự qua bảng quản trị và `shieldon:pipeline`.

## Sự kiện

Mỗi thao tác đều phát đi một sự kiện (`Shieldon\Core\Events\IpBanned`,
`VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) thông qua event
dispatcher của Laravel, nên bạn có thể lắng nghe chúng giống như bất kỳ sự kiện nào khác.
[fail2ban](fail2ban.md) minh họa một listener ghi nhật ký cho từng lệnh cấm vĩnh viễn.
Một yêu cầu phê duyệt từ tác nhân AI sẽ phát đi
`Shieldon\Laravel\Events\ApprovalRequested`.

## Xem thêm

- [Cài đặt](installation.md): các lệnh cần chạy và lập lịch.
- [Mở rộng](extending.md).
