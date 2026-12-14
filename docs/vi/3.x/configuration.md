# Cấu hình

[Tất cả tài liệu](README.md)

Shieldon được cấu hình trong `config/shieldon.php`, và nhiều tùy chọn của nó cũng có thể thay đổi ngay khi đang chạy từ bảng quản trị. Trang này đối chiếu các mục trong tệp cấu hình với các trang giải thích tương ứng, cho biết tùy chọn nào bảng quản trị có thể thay đổi và cách giá trị đã lưu được cache, đồng thời trình bày các trang hiển thị cho khách truy cập và bản dịch của chúng.

## config/shieldon.php

Mọi thứ đều nằm trong `config/shieldon.php`, được ghi chú rõ từng mục một (xuất bản bằng `php artisan shieldon:install`):

| Mục | Nội dung lưu trữ |
|---|---|
| `enabled` | Tắt tường lửa mà không cần gỡ bỏ middleware (`SHIELDON_ENABLED`). |
| `stages` | Các quy tắc và bộ lọc sẽ chạy theo thứ tự. Thêm các lớp của riêng bạn. Xem [Cách hoạt động](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Danh sách và giới hạn của từng bước kiểm tra. |
| `bans` | Thời lượng lệnh cấm tạm thời và cơ chế leo thang. Xem [Cách hoạt động](how-it-works.md). |
| `honeypot`, `probes` | Tệp bẫy và lệnh cấm của honeypot; danh mục, nhóm, mẫu khớp, ngoại lệ và lệnh cấm của probe quét lỗ hổng. Xem [Honeypot](honeypot.md) và [Probe quét lỗ hổng](scanner-probes.md). |
| `captcha` | Trình điều khiển CAPTCHA (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), các khóa và route thử thách. Xem [Trình điều khiển CAPTCHA](captcha.md). |
| `pages` | Liên kết liên hệ cho người dùng bị chặn nhầm; tùy chọn có hiển thị mã lý do trên trang hay không. Xem [bên dưới](#trang-va-ban-dich). |
| `panel` | Đường dẫn, tên miền, middleware, chế độ đăng nhập, thời gian chờ khi không hoạt động, số ngày thống kê trên bảng điều khiển và logo của bảng quản trị. Xem [Bảng quản trị](admin-panel.md) và [Tài khoản bảng quản trị](panel-accounts.md). |
| `api`, `mcp` | Khóa và giới hạn của REST API; công tắc bật/tắt và phê duyệt của máy chủ MCP. Xem [REST API](api.md) và [Tác nhân AI và MCP](mcp.md). |
| `settings` | Cách cache các cấu hình khi chạy. Xem [bên dưới](#cau-hinh-khi-chay). |
| `logs`, `audit` | Thời gian lưu giữ và hàng đợi của nhật ký; thời gian lưu giữ nhật ký kiểm toán. |
| `notifications` | Nơi gửi cảnh báo (email, Slack, Discord, Telegram, bất kỳ kênh thông báo nào) và tần suất gửi. Xem [Cảnh báo](alerts.md). |
| `edge`, `trusted_proxies` | Các tường lửa biên và thông tin xác thực của chúng; cách đọc địa chỉ client phía sau một edge. Xem [Tường lửa biên](edge-firewalls.md). |
| `database`, `counters`, `dns` | Tên kết nối và tên bảng cơ sở dữ liệu, cùng các cache store cho bộ đếm và kết quả DNS. Xem [Chạy trên nhiều máy chủ](several-servers.md). |

[Trang System](admin-panel.md) của bảng quản trị liệt kê mọi biến môi trường mà tệp cấu hình đọc, kèm khóa cấu hình và giá trị đang có hiệu lực.

## Cấu hình khi chạy

Nhiều tùy chọn cũng có thể được thay đổi khi đang chạy, từ bảng quản trị hoặc qua `Shieldon::updateSettings()`: danh sách của các quy tắc, giới hạn và cửa sổ của bộ lọc, lệnh cấm và leo thang, trình điều khiển CAPTCHA, tùy chọn trang hiển thị, thời gian lưu giữ nhật ký, sự kiện thông báo, tùy chọn của honeypot và probe quét lỗ hổng, thứ tự và công tắc của quy trình kiểm tra, cùng các tường lửa biên (`Shieldon\Core\Settings\SettingsSchema` liệt kê các khóa này). Giá trị đã lưu sẽ thay thế giá trị trong tệp cho đến khi được đặt lại ("Use config value" trong bảng quản trị). Danh sách `stages`, các kết nối và route chỉ được đọc từ tệp cấu hình, và mọi thông tin xác thực cũng vậy, ngoại trừ thông tin của tường lửa biên.

![Trang Cài đặt: phần tải lên logo riêng của bạn, và các cấu hình khi chạy cho trình điều khiển CAPTCHA, thời gian lưu giữ nhật ký, sự kiện thông báo và trang khách truy cập, mỗi mục đều hiển thị giá trị mặc định trong cấu hình.](../../images/panel-settings.png)

Các tùy chọn của từng bước nằm trên thẻ của bước đó tại trang [Thành phần quy tắc](rule-components.md) thay vì ở trang Cài đặt; còn tùy chọn của tường lửa biên nằm trên trang [Tường lửa biên](edge-firewalls.md).

Các cấu hình đã lưu được đọc từ bảng settings một lần và cache trong `settings.cache_store` (`null` cho store mặc định) trong `settings.cache_ttl` giây (một giờ; `0` sẽ đọc bảng trên mọi yêu cầu). Mọi thay đổi đều ghi giá trị mới vào cache ngay lập tức, nên các máy chủ dùng chung store sẽ nhìn thấy chúng ở yêu cầu tiếp theo; với store không dùng chung (`file`), các máy chủ khác sẽ thấy thay đổi khi cache của riêng chúng hết hạn. Dưới Octane, mỗi worker giữ cấu hình lúc mới khởi động cho đến khi khởi động lại.

Mọi yêu cầu đi qua middleware `shieldon` đều cần những cấu hình này, bất kể đang bật bước nào: khi bảng settings chưa tồn tại, hoặc khi cache đã hết hạn mà cơ sở dữ liệu bị gián đoạn, các yêu cầu đó sẽ báo lỗi thay vì lọt qua không kiểm tra, và điều tương tự cũng xảy ra nếu một giá trị đã lưu bị sửa thủ công dẫn đến sai định dạng. Đặt `enabled` thành `false` sẽ bỏ qua Shieldon mà không cần đọc các cấu hình này.

## Trang và bản dịch

Các trang thử thách, từ chối và xếp hàng là các Blade view kèm sẵn bản dịch tiếng Anh, tiếng Trung phồn thể, tiếng Trung giản thể và tiếng Nhật. Xuất bản chúng nếu bạn muốn chỉnh sửa:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Một tệp `layout.blade.php` đã xuất bản phải giữ lại `@stack('styles')` bên trong thẻ `<style>` của nó: trang thử thách đẩy CSS của trình điều khiển vào đó (của ghép hình trượt, hoặc của trình điều khiển tùy chỉnh có triển khai `HasStyles`). Một layout được xuất bản từ trước khi trình điều khiển ghép hình trượt ra đời sẽ thiếu dòng này, khiến phần ghép hình hiển thị bị vỡ giao diện; hãy xuất bản lại hoặc tự thêm dòng đó vào. `php artisan shieldon:doctor` sẽ cảnh báo khi trình điều khiển là ghép hình trượt mà layout đã xuất bản thiếu stack, hoặc view thử thách đã xuất bản thiếu khối `@push('styles')`.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) thêm một liên kết cho những người bị chặn nhầm: chấp nhận URL `http(s)`, `mailto`, hoặc một đường dẫn; mọi giá trị khác sẽ bị bỏ qua và ghi nhật ký. `pages.show_reason` thêm mã lý do, như `minutely_limit`, vào các trang hiển thị và JSON; xem [Cách hoạt động](how-it-works.md).

## Xem thêm

- [Cài đặt](installation.md).
- [Lệnh Artisan và facade](artisan.md): `Shieldon::updateSettings()`.
- [Mở rộng](extending.md): cấu hình của riêng bạn.
