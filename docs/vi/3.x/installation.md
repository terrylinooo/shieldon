# Cài đặt

[Tất cả tài liệu](README.md)

Hướng dẫn này giúp bạn cài đặt Shieldon trong một ứng dụng Laravel: cài gói, tạo bảng dữ liệu, gắn middleware, lấy địa chỉ client phía sau proxy, chạy worker hàng đợi, lên lịch dọn dẹp và tạo tài khoản bảng quản trị đầu tiên. Cuối bài là các bước kiểm tra cần chạy và việc cần làm sau khi cập nhật Shieldon. Với website không dùng Laravel, xem [Không dùng Laravel](without-laravel.md).

## Yêu cầu

- PHP 8.2 trở lên.
- Laravel 12 hoặc 13 (Laravel 13 yêu cầu PHP 8.3).
- Cơ sở dữ liệu để lưu quy tắc, nhật ký và cấu hình: MySQL, MariaDB, PostgreSQL hoặc SQLite.
- Một cache store được dùng chung giữa tất cả các worker (Redis, Memcached, database; hoặc file trên một máy chủ đơn lẻ) cho các bộ đếm. Store `array` quên mọi thứ sau mỗi yêu cầu, nên sẽ không bao giờ kích hoạt giới hạn nào.
- Tiện ích mở rộng GD cho CAPTCHA hình ảnh mặc định và ghép hình trượt; CAPTCHA bằng chứng công việc (proof-of-work) không cần gì thêm; Google reCAPTCHA và Cloudflare Turnstile cần khóa tương ứng. Xem [Trình điều khiển CAPTCHA](captcha.md).

Tùy chọn:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) cho [máy chủ MCP](mcp.md) mà các tác nhân AI sử dụng.
- Tiện ích mở rộng openssl cho [tường lửa biên](edge-firewalls.md) Google Cloud Armor, dùng để ký xác thực bằng khóa tài khoản dịch vụ.

## Cài đặt gói

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` xuất bản tệp `config/shieldon.php` và các tệp đã build của bảng quản trị. Lệnh giữ nguyên tệp cấu hình đã xuất bản trước đó trừ khi bạn truyền `--force`; các tệp của bảng quản trị luôn được cập nhật mới nhất. Khi chạy trong terminal, lệnh sẽ hỏi bạn có muốn chạy migration và tạo tài khoản bảng quản trị đầu tiên hay không.

## Migration

Các migration không được xuất bản ra ngoài: `php artisan migrate` chạy chúng trực tiếp từ gói, vì vậy sau khi nâng cấp Shieldon, bạn chỉ cần chạy `php artisan migrate` để cập nhật các bảng và cột mới.

Để chỉnh sửa một migration, hãy xuất bản chúng trước lần chạy `migrate` đầu tiên:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Mỗi tệp được xuất bản sẽ chạy thay cho bản gốc của gói. Các bản sao được xuất bản sau lần `migrate` đầu tiên sẽ mang dấu thời gian mới và có thể tạo lại các bảng một lần nữa. Đặt `shieldon.database.migrations` thành `false` sẽ loại chúng hoàn toàn khỏi `migrate`, dành cho ứng dụng tự quản lý migration riêng.

Tên các bảng được quy định trong `shieldon.database.tables`, và `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) chọn kết nối khác với kết nối mặc định. Migration tạo bảng theo đúng tên đang được thiết lập tại thời điểm chạy: sau khi đổi tên bảng, hãy đổi tên bảng trong cơ sở dữ liệu hoặc rollback migration rồi chạy lại.

> **Hãy chạy migration trước khi bật middleware.** Các bước mặc định đọc bảng quy tắc của Shieldon trên mọi yêu cầu, và mọi yêu cầu đều cần cấu hình của nó. Khi các bảng chưa tồn tại, hoặc bất cứ lúc nào cơ sở dữ liệu bị gián đoạn, các yêu cầu đi qua middleware sẽ báo lỗi thay vì lọt qua không được kiểm tra: tường lửa hoạt động theo nguyên tắc đóng an toàn (fail closed). `php artisan shieldon:doctor` kiểm tra các bảng, cấu hình, các bước kiểm tra, kho lưu trữ bộ đếm, trình điều khiển CAPTCHA và bảng quản trị; [trang System](admin-panel.md) của bảng quản trị cũng chạy các bước kiểm tra tương tự.

## Bảo vệ các route của bạn

Bảo vệ các route của bạn bằng middleware `shieldon`. Để áp dụng cho toàn bộ trang web, hãy gắn nó vào cuối nhóm `web` trong `bootstrap/app.php`, sau middleware session (các bộ lọc phiên cần có session):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

hoặc chỉ áp dụng trên một số route nhất định:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Việc gắn vào nhóm `web` giúp tách riêng `routes/api.php`, đây là điều các client API cần nếu bạn bật [cookie JavaScript](javascript-cookie.md). Có hai phần của Shieldon chạy độc lập bên ngoài middleware này: các route bẫy của [honeypot](honeypot.md), và middleware toàn cục `CatchProbes` cho phép bước [probe quét lỗ hổng](scanner-probes.md) nhìn thấy các đường dẫn không có route nào trả lời.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) tắt tường lửa mà không cần gỡ bỏ middleware.

## Phía sau CDN hoặc bộ cân bằng tải

Phía sau một CDN hoặc bộ cân bằng tải, kết nối đến từ proxy chứ không phải từ khách truy cập. Cho đến khi bạn cấu hình cho Shieldon biết điều này, mọi khách truy cập đều mang địa chỉ của proxy: tất cả dùng chung một bộ đếm, chỉ vài phút bận rộn cũng có thể khiến mọi người bị thử thách, và một lệnh cấm sẽ giáng xuống proxy, kéo theo toàn bộ khách truy cập bị chặn. Hãy thiết lập phần này trước khi bật middleware:

- **Phía sau một edge** (Cloudflare, Amazon CloudFront, bộ cân bằng tải của Google, Azure Front Door), hãy khai báo tên dịch vụ trong `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Khi đó Shieldon sẽ đọc địa chỉ của client từ header của edge, và chỉ đọc khi kết nối đến từ các dải IP đã công bố của edge đó. Preset này chỉ dùng riêng cho Shieldon: để `Request::ip()` hoạt động đúng ở các phần khác trong ứng dụng của bạn, hãy cấu hình thêm `TrustProxies` của Laravel. Xem [Địa chỉ IP thực của client phía sau edge](edge-firewalls.md).
- **Phía sau một bộ cân bằng tải hoặc reverse proxy của riêng bạn**, hãy cấu hình `TrustProxies` của Laravel với địa chỉ của proxy đó; Shieldon sẽ đọc `Request::ip()`. Nếu có thêm một edge ở phía trước nữa, xem [Chạy trên nhiều máy chủ](several-servers.md).

`php artisan shieldon:doctor` sẽ kiểm tra preset và độ mới của các dải IP của nó.

## Chạy worker hàng đợi

Các yêu cầu bị chặn được ghi nhật ký và thông báo được gửi đi thông qua các tác vụ hàng đợi (queued jobs), không bao giờ bắt khách truy cập phải chờ, vì vậy hãy chạy một worker hàng đợi:

```bash
php artisan queue:work
```

Trên kết nối `sync`, công việc vẫn diễn ra ngay trong yêu cầu. `shieldon.logs.queue` và `shieldon.notifications.queue` chọn kết nối và hàng đợi (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Trong một cuộc tấn công, mỗi yêu cầu bị chặn sẽ sinh ra một job: hãy cấp cho nó một hàng đợi riêng nếu các job khác của bạn không được phép xếp hàng chờ phía sau.

## Lên lịch dọn dẹp định kỳ

Lên lịch chạy `shieldon:prune` trong `routes/console.php`. Lệnh này xóa các quy tắc hết hạn, nhật ký cũ, bản ghi nhật ký kiểm toán cũ và các yêu cầu phê duyệt cũ:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` rất quan trọng khi bạn có nhiều máy chủ; xem [Chạy trên nhiều máy chủ](several-servers.md).

## Tạo tài khoản bảng quản trị đầu tiên

Tài khoản bảng quản trị đầu tiên có vai trò Owner, và chỉ Artisan mới có thể tạo nó (`shieldon:install` sẽ đề nghị tạo giúp bạn):

```bash
php artisan shieldon:admin create admin
```

Sau đó đăng nhập tại `/shieldon/login`. Xem [Tài khoản bảng quản trị](panel-accounts.md) để biết về các tài khoản khác, vai trò, xác thực hai yếu tố, hoặc cách cho phép người dùng của chính ứng dụng đăng nhập thay thế.

## Kiểm tra cấu hình

```bash
php artisan shieldon:doctor
```

Lệnh doctor kiểm tra các bảng dữ liệu, cấu hình, các bước kiểm tra, kho lưu trữ bộ đếm, trình điều khiển CAPTCHA, cảnh báo, tường lửa biên và bảng quản trị, đồng thời cảnh báo bất kỳ thành phần nào chỉ hoạt động trên một máy chủ đơn lẻ. Cờ `--edge` cũng truy vấn danh sách hiện tại từ từng tường lửa biên. [Trang System](admin-panel.md) của bảng quản trị chạy cùng các bước kiểm tra này.

## Sau khi cập nhật Shieldon (3.x)

Sau khi chạy `composer update`:

1. Chạy `php artisan migrate` để cập nhật các bảng và cột mới.
2. Xuất bản lại các tệp đã build của bảng quản trị (bảng quản trị sẽ báo khi các tệp đã lỗi thời):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` cũng thực hiện điều tương tự.
3. Nếu đang cache route hoặc cấu hình, hãy cache lại chúng (`php artisan optimize`).

Để chuyển đổi một trang web từ bản 2.x, xem [UPGRADE.md](../../../UPGRADE.md).

## Xem thêm

- [Cách hoạt động](how-it-works.md): middleware xử lý từng yêu cầu như thế nào.
- [Cấu hình](configuration.md): từng mục trong `config/shieldon.php`.
- [Bảng quản trị](admin-panel.md): những gì bảng quản trị hiển thị.
