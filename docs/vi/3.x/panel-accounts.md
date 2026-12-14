# Tài khoản bảng quản trị

[Tất cả tài liệu](README.md)

Bảng quản trị có các tài khoản riêng, tách biệt với người dùng trong ứng dụng của bạn.
Trang này trình bày cách tạo tài khoản, đăng nhập, vai trò và quyền hạn,
xác thực hai yếu tố, yêu cầu xác nhận trước các thay đổi nhạy cảm,
cũng như cách cho phép người dùng của chính ứng dụng đăng nhập qua gate thay thế.

## Tạo tài khoản

Mỗi tài khoản có một tên người dùng, mật khẩu tối thiểu 12 ký tự (được băm
bằng `Hash` của Laravel), tên hiển thị, vai trò và tập quyền hạn.
Tài khoản đầu tiên là Owner, và chỉ có thể được tạo trực tiếp trên máy chủ:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Tạo tài khoản (mặc định là Owner trừ khi `--role` chỉ định `admin`, `operator` hoặc `viewer`). |
| `password {username} [--password-stdin]` | Đặt mật khẩu mới; tài khoản bị đăng xuất ở mọi nơi. |
| `delete {username} [--force]` | Xóa tài khoản; Owner cuối cùng được giữ lại. |
| `list` | Liệt kê các tài khoản, vai trò, yếu tố thứ hai và lần đăng nhập cuối. |
| `reset-2fa {username}` | Tắt yếu tố thứ hai của một tài khoản, dùng khi bị mất điện thoại. |

Mật khẩu được đọc từ dấu nhắc ẩn hoặc từ đầu vào chuẩn (stdin), không bao giờ
nhận từ tham số dòng lệnh, và không bao giờ được in ra hoặc ghi vào nhật ký. Sau Owner đầu tiên,
các Owner có thể thêm những tài khoản khác trên trang Người dùng của bảng quản trị.

## Đăng nhập

![Trang đăng nhập: logo Shieldon phía trên một thẻ trắng với ô tên người dùng, mật khẩu và nút Đăng nhập.](../../images/panel-login.png)

Trang đăng nhập nằm tại `{panel.path}/login` (`/shieldon/login`). Lần đăng nhập
thất bại chỉ thông báo rằng thông tin đăng nhập không khớp, bất kể
tên người dùng có tồn tại hay không; các lần thử bị giới hạn tần suất theo cặp tên người dùng + địa chỉ IP và theo
địa chỉ IP. Khi đăng nhập thành công, phiên làm việc được cấp ID mới, lưu tài khoản vào một
khóa session riêng của Shieldon (người dùng `Auth` của ứng dụng hoàn toàn không bị đụng tới), và
kết thúc sau `shieldon.panel.session_minutes` (30,
`SHIELDON_PANEL_SESSION_MINUTES`) phút không hoạt động, hoặc ngay lập tức khi
mật khẩu thay đổi. Đăng xuất là một yêu cầu POST.

Mọi lần đăng nhập, thành công hay thất bại, đều được ghi lại trong
[nhật ký kiểm toán](admin-panel.md).

## Vai trò và quyền hạn

Mỗi quyền là một hành động trên một khu vực của bảng quản trị: `dashboard`,
`rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`,
`users`, `api_keys`, `approvals`, `audit` và `system`, với các hành động `view`,
`create`, `update`, `delete`, cùng `logs:export`, `edge:sync`, `edge:test`.
Vai trò sẽ đánh dấu sẵn bộ quyền mẫu của nó; mọi ô vẫn có thể chỉnh sửa cho từng tài khoản, ngoại trừ
việc Owner luôn giữ mọi quyền và chỉ Owner mới giữ các quyền
`users`.

| Vai trò | Bộ quyền mặc định |
|---|---|
| Owner | Mọi quyền, và là vai trò duy nhất quản lý tài khoản. |
| Admin | Mọi quyền trừ quản lý tài khoản (bao gồm cả trang Hệ thống và nhật ký kiểm toán). |
| Operator | Quy tắc, nhật ký, tường lửa biên, khóa API và phê duyệt; xem được tổng quan, cài đặt, thành phần quy tắc và trạng thái đã đặt thông tin xác thực hay chưa. |
| Viewer | Xem được tổng quan, quy tắc, nhật ký, tường lửa biên, cài đặt, thành phần quy tắc và phê duyệt, cũng như trạng thái đã đặt thông tin xác thực hay chưa; không thể thay đổi gì. |

Máy chủ kiểm tra quyền trên mọi lệnh gọi API; bảng quản trị chỉ ẩn đi
những gì tài khoản không được phép sử dụng. Thông tin xác thực biên chỉ cho phép ghi: bảng quản trị
cho biết thông tin đó đã được đặt hay chưa, không bao giờ hiển thị giá trị của nó. Owner cuối cùng
không thể bị xóa hay bị đổi sang vai trò khác.

`audit:view` cho thấy vai trò, quyền hạn và địa chỉ đăng nhập của mọi tài khoản
(xem [Nhật ký kiểm toán](admin-panel.md)), ngay cả đối với
tài khoản không có `users:view`.

![Trang Người dùng: bảng tài khoản với vai trò của từng người, trạng thái xác thực hai yếu tố, lần đăng nhập cuối và các thao tác, cùng thẻ chọn vai trò nào bắt buộc phải dùng xác thực hai yếu tố.](../../images/panel-users.png)

## Xác thực hai yếu tố

![Trang Tài khoản: tóm tắt tài khoản đang đăng nhập, biểu mẫu đổi mật khẩu và thẻ xác thực hai yếu tố với trạng thái hiện tại và nút thiết lập.](../../images/panel-account.png)

Trên trang Tài khoản, mỗi người có thể đổi mật khẩu và bật
yếu tố thứ hai: mã TOTP từ ứng dụng xác thực (RFC 6238: 30
giây, 6 chữ số), được thiết lập từ mã QR hiển thị trên trang, kèm 10
mã khôi phục dùng một lần chỉ hiển thị duy nhất một lần. Khóa bí mật được mã hóa bằng khóa
ứng dụng của bạn, mã khôi phục được lưu ở dạng băm và mỗi mã chỉ được chấp nhận một lần.

Trên trang Người dùng, Owner có thể bắt buộc một số vai trò phải dùng yếu tố thứ hai
(các tài khoản đó sẽ thiết lập ngay sau mật khẩu của họ) và đặt lại yếu tố thứ hai cho
tài khoản khác. `shieldon:admin reset-2fa` thực hiện điều tương tự từ máy chủ.

## Xác nhận các thay đổi nhạy cảm

Việc thay đổi tài khoản hoặc quyền hạn, thông tin xác thực biên và yếu tố thứ hai,
tạo khóa API, và một [thay đổi pipeline làm nới lỏng
tường lửa](rule-components.md) sẽ yêu cầu nhập lại
mật khẩu (hoặc mã xác thực) khi lần nhập gần nhất đã quá 15
phút trước đó. Cho đến khi được xác nhận, máy chủ sẽ trả về mã 423. Cơ chế này áp dụng
cho tài khoản riêng của Shieldon; ở chế độ gate, việc đó do ứng dụng của bạn quyết định (xem bên dưới).

## Sử dụng người dùng của ứng dụng thay thế

Đặt `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) để cho phép người dùng đã đăng nhập
của ứng dụng truy cập thông qua gate `viewShieldon`, không cần trang đăng nhập hay
tài khoản riêng của Shieldon, nhằm hỗ trợ đăng nhập một lần (SSO). Cho đến khi bạn định nghĩa
gate này, nó sẽ từ chối tất cả mọi người. Hãy định nghĩa nó trong `boot()` của một service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Bất kỳ ai được gate cho phép đều nắm giữ mọi quyền ngoại trừ các quyền về tài khoản.
Mỗi quyền đều được cấp trừ khi bạn định nghĩa một gate tên là
`shieldon:<area>:<action>` cho nó; chỉ những quyền có gate tương ứng mới
tuân theo gate đó:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

Ở chế độ gate, bảng quản trị không yêu cầu nhập lại mật khẩu trước khi thực hiện
thay đổi nhạy cảm (chế độ sudo thuộc về ứng dụng của bạn, giống như yếu tố thứ hai). Để
duy trì cơ chế đó, hãy bảo vệ các quyền liên quan bằng một gate yêu cầu xác nhận
gần đây thông qua route `password.confirm` của ứng dụng:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Để chuyển hướng khách truy cập đến trang đăng nhập của ứng dụng thay vì trả về 403, hãy thêm
middleware xác thực (`auth`) vào `shieldon.panel.middleware`, chỉ trong
chế độ gate; ở chế độ `shieldon`, hãy bỏ nó ra, nếu không màn hình đăng nhập của ứng dụng sẽ xuất hiện
trước màn hình đăng nhập của bảng quản trị.

Menu tài khoản hiển thị người dùng của ứng dụng theo tên (`name`, `username` hoặc
`email`) và chỉ có tùy chọn ngôn ngữ: tài khoản, mật khẩu, yếu tố
thứ hai và việc đăng xuất thuộc về ứng dụng của bạn, và bảng quản trị không có phiên làm việc
riêng để kết thúc. Các trang Người dùng và Tài khoản được tắt. Khóa API, REST
API, máy chủ MCP và tài liệu API gắn liền với tài khoản riêng của bảng quản trị,
vì vậy chúng không khả dụng trong chế độ gate.

`php artisan shieldon:doctor` kiểm tra chế độ này, cảnh báo khi chưa có Owner nào
tồn tại, và báo lỗi ở chế độ gate nếu `viewShieldon` chưa được định nghĩa.

## Xem thêm

- [Bảng quản trị](admin-panel.md).
- [Lệnh Artisan](artisan.md): `shieldon:admin`.
