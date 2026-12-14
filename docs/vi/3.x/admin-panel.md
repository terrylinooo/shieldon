# Bảng quản trị

[Tất cả tài liệu](README.md)

Bảng quản trị hiển thị những gì Shieldon đã chặn và cho phép bạn thay đổi quy tắc,
giới hạn và tường lửa biên mà không cần triển khai lại. Trang này giới thiệu tổng quan
các trang trong bảng quản trị, sau đó đề cập đến nhật ký kiểm toán, trang Hệ thống và logo
của riêng bạn. Việc đăng nhập, tài khoản, vai trò và xác thực hai yếu tố được trình bày tại
[Tài khoản bảng quản trị](panel-accounts.md).

## Vị trí truy cập

Bảng quản trị nằm tại `/shieldon` (`shieldon.panel.path`,
`SHIELDON_PANEL_PATH`), trên chính tên miền của ứng dụng trừ khi
`shieldon.panel.domain` chỉ định một tên miền khác. Không có thành phần nào trong bảng quản trị
mở được nếu chưa đăng nhập, trong bất kỳ môi trường nào.

- JSON API của bảng quản trị chạy dưới `shieldon.panel.middleware` (`web`), vì vậy nó sử dụng
  phiên làm việc (session) của bạn và kiểm tra CSRF token. Middleware đó phải khởi tạo
  session và kiểm tra CSRF token như `web` thực hiện: nếu không kiểm tra token,
  một trang web khác có thể cấm địa chỉ dưới danh nghĩa của bạn.
- Mọi phản hồi từ bảng quản trị đều cấm hiển thị trong khung (frame)
  (`X-Frame-Options` và CSP `frame-ancestors`).
- `shieldon.panel.path` không được để trống (nếu để trống, bảng quản trị sẽ chiếm trang chủ
  của ứng dụng); hãy đặt `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) thành
  false để tắt bảng quản trị. Khi sử dụng route cache, hãy chạy lại
  `php artisan route:cache` sau khi bật hoặc tắt.
- Các tệp đã biên dịch của bảng quản trị được xuất bản bởi `shieldon:install`; hãy xuất bản lại
  sau mỗi lần nâng cấp (xem
  [Cài đặt](installation.md)).

Bảng quản trị chỉ có một giao diện sáng; nó vẫn giữ giao diện sáng ngay cả trên hệ thống đặt chế độ tối.

## Các trang

| Trang | Quyền | Nội dung hiển thị |
|---|---|---|
| Tổng quan | `dashboard:view` | Các yêu cầu bị từ chối, thử thách và đưa vào hàng đợi trong `panel.dashboard_days` ngày qua (7; từ 1 đến 90), số yêu cầu bị chặn mỗi ngày, các quy tắc đang hoạt động, cấu hình hiện tại và lần đồng bộ cuối của tường lửa biên. |
| Quy tắc | `rules:view` | Các lệnh cho phép và lệnh cấm đã lưu, kèm trạng thái từng lệnh cấm tại biên; thêm, sửa và gỡ bỏ chúng. |
| Nhật ký | `logs:view` | Các yêu cầu mà tường lửa đã chặn, lọc theo địa chỉ IP, hành động, lý do và thời gian. |
| [Thành phần quy tắc](rule-components.md) | `components:view` | Các giai đoạn kiểm tra theo thứ tự, tùy chọn và công tắc của chúng, các thành phần được tích hợp trong bảng quản trị và chế độ chạy thử. |
| [Tường lửa biên](edge-firewalls.md) | `edge:view` | Các nhà cung cấp, cài đặt và lần đồng bộ cuối cùng của họ, các địa chỉ mà mỗi bên đang giữ và dải địa chỉ của các mạng biên. |
| [Cài đặt](configuration.md) | `settings:view` | Các thiết lập thời gian chạy (run-time) và logo của riêng bạn. |
| [Hệ thống](#trang-hệ-thống) | `system:view` | Cách bản cài đặt được thiết lập và tình trạng hoạt động của nó. |
| [Người dùng](panel-accounts.md) | `users:view` | Các tài khoản của bảng quản trị, vai trò và quyền hạn của chúng. |
| [Nhật ký kiểm toán](#nhật-ký-kiểm-toán) | `audit:view` | Ai đã thay đổi những gì. |
| [Phê duyệt](mcp.md) | `approvals:view` | Những gì các tác nhân AI đã yêu cầu thay đổi. |
| [Khóa API](api.md) | `api_keys:view` | Các khóa dành cho REST API và máy chủ MCP. |

![Trang tổng quan của bảng quản trị Shieldon: các yêu cầu bị từ chối, thử thách và đưa vào hàng đợi trong 7 ngày qua, số yêu cầu bị chặn mỗi ngày, các quy tắc đang hoạt động và cấu hình.](../../images/panel-dashboard.png)

![Trang Quy tắc: thêm lệnh cho phép hoặc lệnh cấm cho một địa chỉ IP, và các quy tắc đã lưu kèm trạng thái của từng lệnh cấm tại biên.](../../images/panel-rules.png)

![Trang Nhật ký: bộ lọc theo địa chỉ IP, hành động, lý do và thời gian, cùng các yêu cầu mà tường lửa đã chặn.](../../images/panel-logs.png)

Máy chủ kiểm tra quyền trên mọi lệnh gọi API; bảng quản trị chỉ ẩn đi
những gì tài khoản không được phép sử dụng.

## Menu tài khoản

Tài khoản bạn đang đăng nhập nằm ở chân thanh menu: nút của nó mở ra
menu gồm **Tài khoản** (mật khẩu và xác thực hai yếu tố), **Khóa API**
(với quyền `api_keys:view`), ngôn ngữ
(English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia, hoặc العربية với bố cục từ phải sang trái; mặc định theo locale của ứng dụng cho đến khi bạn chọn một ngôn ngữ, trình duyệt sẽ ghi nhớ lựa chọn đó) và **Đăng xuất**. Liên kết **Tài liệu API**
ở góc trên bên phải (với quyền `api_keys:view`) mở tài liệu tham khảo cho [REST API](api.md)
và [MCP](mcp.md).

Ở chế độ gate, menu hiển thị người dùng của ứng dụng và chỉ cung cấp tùy chọn ngôn ngữ;
xem [Sử dụng người dùng của ứng dụng thay thế](panel-accounts.md).

## Nhật ký kiểm toán

Mọi thay đổi được thực hiện trong bảng quản trị đều được ghi vào nhật ký kiểm toán (bảng
`shieldon_audit`): quy tắc, cài đặt và thông tin xác thực biên, các thành phần quy tắc
và thứ tự của pipeline, danh sách chặn và dải địa chỉ biên, yêu cầu
đồng bộ, logo, tài khoản, vai trò và quyền hạn, yêu cầu xác thực hai yếu tố,
cũng như mật khẩu và yếu tố thứ hai của mỗi người. Ngoài ra còn ghi lại:

- mọi lần đăng nhập và xác nhận thay đổi nhạy cảm (kèm yếu tố thứ hai đã dùng:
  mã từ ứng dụng xác thực, hoặc mã khôi phục và số mã còn lại);
- mọi lần nhập sai mật khẩu hoặc mã (kèm tên người dùng đã thử, và mã sai
  trong lúc thiết lập yếu tố thứ hai) và lần đăng xuất;
- những gì `shieldon:admin`, `shieldon:ban`, `shieldon:unban` và
  `shieldon:pipeline --reset` thay đổi, dưới tên "artisan" và tên lệnh;
- mọi khóa API được tạo hoặc thu hồi, mọi thay đổi thực hiện bằng khóa và mọi khóa
  bị từ chối (xem [REST API](api.md)), cùng mọi yêu cầu phê duyệt và
  quyết định tương ứng (xem [Tác nhân AI và MCP](mcp.md)).

Mỗi mục ghi rõ ai thực hiện (tài khoản, khóa API và tài khoản sở hữu, hoặc ở
chế độ gate là email, tên hoặc id người dùng của ứng dụng), hành động gì, địa chỉ hoặc
tài khoản liên quan, giá trị trước và sau, cùng địa chỉ IP và
trình duyệt gửi yêu cầu. Các thay đổi không có người đứng sau (lệnh cấm từ bộ lọc,
lệnh gọi facade từ mã ứng dụng của bạn, các lệnh chạy theo lịch) không được
ghi lại.

Thông tin bí mật không bao giờ được ghi lại: không lưu mật khẩu, mã xác thực, khóa bí mật TOTP hay
mã khôi phục; thông tin xác thực biên chỉ được ghi là đã đặt, đã xóa hoặc đã quên theo khóa của nó.
Tên tài khoản được sao chép thẳng vào mục nhật ký, nên vẫn đọc được sau khi
tài khoản bị xóa.

![Trang Nhật ký kiểm toán: bộ lọc theo tác nhân, khu vực, sự kiện và thời gian, cùng các mục ghi lại lần đăng nhập và quy tắc được thêm hoặc sửa bởi tài khoản bảng quản trị và shieldon:ban trên dòng lệnh, kèm địa chỉ và trình duyệt phát sinh.](../../images/panel-audit.png)

Trang Nhật ký kiểm toán (dành cho tài khoản có `audit:view`: mặc định là Owner và Admin)
liệt kê các mục theo thứ tự mới nhất trước, lọc theo tác nhân, khu vực, sự kiện và
thời gian; mỗi mục mở ra để xem chi tiết nội dung thay đổi. Nhật ký nêu tên vai trò,
quyền hạn của mọi tài khoản và địa chỉ mà mọi người đăng nhập từ đó, bao gồm
cả chi tiết tài khoản mà trang Người dùng ẩn đi, vì vậy hãy cân nhắc kỹ khi cấp quyền `audit:view`.
Lưu tài khoản hoặc yêu cầu xác thực hai yếu tố mà không có thay đổi sẽ không tạo mục mới.
`shieldon:prune` xóa các mục cũ hơn
`shieldon.audit.retention_days` (365 ngày; null để giữ lại tất cả), hoặc
`--audit-days`.

## Trang Hệ thống

Trang Hệ thống (`system:view`: mặc định là Owner và Admin) cho thấy
bản cài đặt được thiết lập như thế nào và có đang hoạt động ổn định hay không, để bạn không cần mở
`.env` hay chạy artisan để kiểm tra:

![Trang Hệ thống: thẻ cài đặt hiển thị phiên bản Shieldon, PHP và Laravel, môi trường production, chế độ debug tắt, trạng thái khóa ứng dụng, đường dẫn bảng quản trị, chế độ đăng nhập và trạng thái cache, kèm biến môi trường và khóa cấu hình cho từng thiết lập có thể cấu hình.](../../images/panel-system.png)

- **Cài đặt:** phiên bản Shieldon, PHP và Laravel, `APP_ENV`, chế độ
  debug, `APP_KEY` đã được đặt hay chưa, đường dẫn, tên miền và chế độ đăng nhập
  của bảng quản trị, cùng việc cấu hình và route có đang được cache hay không. Khi
  chúng được cache, thay đổi đối với `.env` chỉ có hiệu lực sau khi chạy
  `php artisan config:cache` (hoặc `config:clear`), và việc bật hoặc tắt bảng quản trị,
  REST API hoặc máy chủ MCP chỉ có hiệu lực sau khi chạy
  `php artisan route:cache` (hoặc `optimize`); trang này sẽ thông báo rõ điều đó.
- **Tính năng:** từng công tắc kèm giá trị hiện tại và biến môi trường
  thiết lập nó: tường lửa, nhật ký và thời gian lưu giữ,
  REST API, máy chủ MCP (bị tắt với `SHIELDON_MCP_ENABLED=false`,
  `laravel/mcp` đã cài đặt hay chưa, thiếu trong route đã cache, URL của nó),
  trình điều khiển CAPTCHA, cấu hình sẵn trusted proxy, từng tường lửa biên (chưa
  sử dụng, sẵn sàng hoặc thiếu thiết lập) và chế độ chạy thử của nó, từng kênh
  cảnh báo, yêu cầu xác thực hai yếu tố, hàng đợi (queue) và kho cache (cache store).
  Giá trị được lưu từ bảng quản trị được đánh dấu rõ ràng, kèm liên kết đến trang Cài đặt,
  Tường lửa biên hoặc Người dùng nơi thay đổi nó.
- **Nơi lưu trữ dữ liệu:** các kho lưu trữ và bảng dữ liệu, cũng như việc mọi máy chủ
  có dùng chung từng thành phần hay không; xem
  [Chạy trên nhiều máy chủ](several-servers.md).
- **Biến môi trường:** mọi biến mà `config/shieldon.php` đọc,
  được tìm thấy ngay trong tệp đó (bản sao đã xuất bản của bạn hoặc bản của gói), kèm
  khóa cấu hình và giá trị đang có hiệu lực.
- **Kiểm tra sức khỏe:** các bước kiểm tra của `shieldon:doctor`, chạy mỗi khi
  trang được mở, hiển thị trạng thái OK, cảnh báo, thất bại hoặc bỏ qua cùng dòng chi tiết.
  Chúng không thực hiện lời gọi mạng nào; nút **Chạy kiểm tra mạng** (cùng quyền `edge:test`,
  tối đa ba lần mỗi phút) cũng truy vấn từng tường lửa biên để lấy danh sách của nó, giống như
  `shieldon:doctor --edge`. Pipeline đang có hiệu lực và các giai đoạn mà trang
  Thành phần quy tắc đã bật/tắt cũng được liệt kê.

Trang này chỉ có quyền đọc. Thông tin xác thực, `APP_KEY`, token, URL webhook, địa chỉ
cảnh báo hoặc URL có chứa mật khẩu chỉ hiển thị là "đã đặt" hoặc "chưa đặt",
và văn bản mà bước kiểm tra trích dẫn từ bên ngoài (thông báo ngoại lệ,
lỗi từ nhà cung cấp) được lọc sạch các giá trị bí mật có trong
cấu hình và thông tin xác thực lưu từ trang Tường lửa biên,
nên lỗi từ nhà cung cấp nếu có trích dẫn bí mật sẽ hiển thị là `[hidden]`. Văn bản riêng của doctor
và thông báo riêng của Shieldon về một thiết lập không phù hợp
(nêu tên khóa `shieldon.*` và không bao giờ trích dẫn thông tin xác thực) sẽ
không bao giờ bị thay đổi. [REST API](api.md) cung cấp báo cáo tương tự tại
`GET /system`, không kèm các bước kiểm tra mạng.

## Logo của riêng bạn

Logo Shieldon ở góc trên bên trái có thể được thay thế từ màn hình Cài đặt
(`settings:update`): chọn tệp PNG, JPEG, WebP hoặc SVG có dung lượng tối đa
256 KB, xem trước và lưu lại. "Khôi phục logo mặc định" sẽ đưa
trở lại logo được thiết lập trong `config/shieldon.php`, hoặc logo Shieldon nếu không có.

Logo được lưu trong bảng `shieldon_files`, nhờ đó mọi máy chủ đều hiển thị
cùng một hình ảnh, và được vẽ với chiều cao 40 pixel trong một khung riêng ở góc trên
bên trái, phía trên menu và cao bằng thanh trên cùng, co giãn vừa vặn mà không bao giờ
bị kéo dãn; văn bản thay thế (alt text) của nó là tên ứng dụng (`app.name`). Logo Shieldon,
một tệp vector, được vẽ trong cùng khung đó và đi kèm với các tệp đã biên dịch
của bảng quản trị, cùng với favicon hình chiếc khiên và chú voi.

Nếu muốn thiết lập logo ngay khi triển khai, hãy gán cho `shieldon.panel.logo` (hoặc
`SHIELDON_PANEL_LOGO`) một URL hoặc một đường dẫn bên dưới `public/`; logo được tải lên trong
bảng quản trị sẽ được ưu tiên hơn thiết lập này.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Tệp tải lên được kiểm tra dựa trên nội dung thực tế, không bao giờ dựa vào tên tệp hay kiểu
do trình duyệt gửi lên, và mọi định dạng khác đều bị từ chối. Tệp SVG có chứa script,
trình xử lý sự kiện (event handler), khai báo hoặc tài liệu nhúng cũng bị từ chối, và logo
chỉ bao giờ được hiển thị qua thẻ `<img>`, nơi SVG không thể chạy script. Logo
được phục vụ từ chính địa chỉ của bảng quản trị (`/shieldon/logo`) kèm
Content-Type tương ứng, `X-Content-Type-Options: nosniff` và chính sách
Content-Security-Policy cô lập (sandbox), vì vậy Content-Security-Policy riêng của bạn chỉ cần
`img-src 'self'` cho nó; bản xem trước trước khi lưu sử dụng URL `blob:`.

## Xem thêm

- [Tài khoản bảng quản trị](panel-accounts.md): đăng nhập, vai trò, xác thực hai yếu tố
  và chế độ gate.
- [REST API](api.md) và [Tác nhân AI và MCP](mcp.md): các thao tác của bảng quản trị
  dành cho script và tác nhân AI.
