# Tài liệu Shieldon 3.x

Hướng dẫn cài đặt, cấu hình và vận hành Shieldon 3.x, một tường lửa ứng dụng web (WAF) cho PHP với khả năng tích hợp hàng đầu cho Laravel. Hãy bắt đầu với [Cài đặt](installation.md) và [Cách hoạt động](how-it-works.md); các tài liệu còn lại có thể đọc theo bất kỳ thứ tự nào. Trang chủ của dự án là [README](../../../README.md).

Các hướng dẫn dưới đây dành cho những người cài đặt và vận hành Shieldon; tên tệp của chúng được viết bằng chữ thường. Các tài liệu thiết kế dành cho cộng tác viên nằm riêng trong mục [design/](#danh-cho-cong-tac-vien), với tên tệp viết hoa. Những hướng dẫn dài hơn 400 dòng sẽ mở đầu bằng danh sách các mục của nó.

## Bắt đầu

| Tài liệu | Nội dung bao gồm |
|---|---|
| [Cài đặt](installation.md) | Yêu cầu hệ thống, cài đặt gói, migration, middleware, địa chỉ của client phía sau CDN hoặc bộ cân bằng tải, worker hàng đợi, tác vụ dọn dẹp định kỳ, tài khoản bảng quản trị đầu tiên, cập nhật Shieldon (3.x). |
| [Cách hoạt động](how-it-works.md) | Thuật ngữ, các lớp phòng thủ, quy trình kiểm tra, phán quyết, quy tắc, bộ lọc và lệnh cấm. |
| [Cấu hình](configuration.md) | Các mục trong `config/shieldon.php`, cấu hình khi chạy, cùng các trang hiển thị cho khách truy cập và bản dịch của chúng. |

## Bảo vệ

| Tài liệu | Nội dung bao gồm |
|---|---|
| [Thành phần quy tắc](rule-components.md) | Sắp xếp và bật/tắt các bước trong bảng quản trị, kiểm tra thứ tự, xây dựng thành phần không cần mã nguồn, thử nghiệm một yêu cầu. |
| [Honeypot](honeypot.md) | Các URL mồi nhử ẩn trong JavaScript của bạn để cấm bất kỳ ai gửi yêu cầu tới chúng. |
| [Probe quét lỗ hổng](scanner-probes.md) | Từ chối các đường dẫn mà trình quét lỗ hổng thường thử và cấm những đối tượng tiếp tục thử. |
| [Cấm yêu cầu gửi từ trang khác](cross-site-bans.md) | Lý do mặc định không cấm yêu cầu do trình duyệt tạo cho một trang web khác, và tùy chọn bật lệnh cấm đó. |
| [Cookie JavaScript](javascript-cookie.md) | Thử thách các client không chạy JavaScript, đồng thời giữ cho các client AJAX và API hoạt động bình thường. |
| [Trình điều khiển CAPTCHA](captcha.md) | Hình ảnh, bằng chứng công việc (proof of work), ghép hình trượt, reCAPTCHA và Turnstile: những gì mỗi loại xác minh và chi phí đi kèm. |

## Vận hành

| Tài liệu | Nội dung bao gồm |
|---|---|
| [Cảnh báo](alerts.md) | Cảnh báo lệnh cấm qua email, Slack, Discord và Telegram, cùng cơ chế chống tràn cảnh báo. |
| [Tường lửa biên](edge-firewalls.md) | Đẩy các lệnh cấm vĩnh viễn lên Cloudflare, AWS WAF, Google Cloud Armor hoặc Azure WAF, và đọc địa chỉ client phía sau tường lửa biên. |
| [Chặn trên máy chủ với fail2ban](fail2ban.md) | Chặn các địa chỉ bị cấm trên một máy chủ đơn lẻ được truy cập trực tiếp. |
| [Chạy trên nhiều máy chủ](several-servers.md) | Trạng thái nào nằm ở đâu và những gì mọi máy chủ cần dùng chung. |
| [Giới hạn đã biết](known-limitations.md) | Những đánh đổi cần lưu ý. |

## Bảng quản trị và tự động hóa

| Tài liệu | Nội dung bao gồm |
|---|---|
| [Bảng quản trị](admin-panel.md) | Các trang của bảng quản trị, nhật ký kiểm toán, trang System và logo tùy chỉnh của bạn. |
| [Tài khoản bảng quản trị](panel-accounts.md) | Tài khoản, vai trò và quyền hạn, xác thực hai yếu tố và cho phép người dùng của ứng dụng đăng nhập thay thế. |
| [REST API](api.md) | Khóa API, các endpoint, lỗi, giới hạn và tài liệu OpenAPI. |
| [openapi.json](../../3.x/openapi.json) | Tài liệu OpenAPI 3.1 của REST API, được kiểm thử tự động để luôn đồng bộ với mã nguồn. |
| [Tác nhân AI và MCP](mcp.md) | Máy chủ MCP, các công cụ, phê duyệt và giới hạn cứng, cùng cách kết nối một client. |
| [Lệnh Artisan và facade](artisan.md) | Từng lệnh Artisan, facade `Shieldon` và các sự kiện. |

## Ngoài Laravel

| Tài liệu | Nội dung bao gồm |
|---|---|
| [Mở rộng](extending.md) | Tự xây dựng các bước kiểm tra, trình điều khiển CAPTCHA và cấu hình riêng. |
| [Không dùng Laravel](without-laravel.md) | PHP thuần và WordPress: front controller, honeypot, probe, cảnh báo và đồng bộ tường lửa biên. |

## Nâng cấp

[UPGRADE.md](../../../UPGRADE.md) liệt kê những thay đổi từ bản 2.x và hướng dẫn cách chuyển đổi cấu hình 2.x; [CHANGELOG.md](../../../CHANGELOG.md) liệt kê các thay đổi theo từng phiên bản phát hành.

## Dành cho cộng tác viên

Các tài liệu trong `design/` là các bản thiết kế chuẩn làm cơ sở đánh giá mã nguồn và rà soát thay đổi. Người dùng thông thường không cần đọc chúng.

| Tài liệu | Nội dung bao gồm |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Mục tiêu, các lớp kiến trúc, luồng yêu cầu, mẫu thiết kế, cấu trúc thư mục, chuẩn mực bảo mật và hiệu năng, kiểm thử. |
| [EDGE.md](../../3.x/design/EDGE.md) | Thiết kế cơ chế đồng bộ tường lửa biên và cách từng trình điều khiển giao tiếp với nhà cung cấp tương ứng. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Những gì đã xây dựng ở mỗi giai đoạn và kế hoạch tiếp theo. |
