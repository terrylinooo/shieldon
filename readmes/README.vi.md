<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <strong>Tiếng Việt</strong> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Tường lửa ứng dụng web cho PHP, tích hợp tối ưu cho Laravel.

Shieldon kiểm tra mọi yêu cầu trước khi ứng dụng của bạn xử lý. Nó từ chối
các địa chỉ và trình thu thập dữ liệu bạn không mong muốn, xác thực các công cụ
tìm kiếm qua DNS, đếm tốc độ và mức độ bất thường trong hành vi duyệt của từng
máy khách, đồng thời hiển thị CAPTCHA cho những yêu cầu giống kịch bản tự động.
Khách truy cập giải đúng CAPTCHA có thể tiếp tục duyệt web; kịch bản cố tình
gửi yêu cầu liên tục có thể bị cấm vĩnh viễn. Bảng quản trị hiển thị những gì
đã bị chặn và cho phép bạn thay đổi quy tắc cũng như giới hạn mà không cần
triển khai lại.

Logic quyết định được viết bằng PHP thuần (`Shieldon\Core`) không phụ thuộc
framework, nên cũng chạy được trong WordPress hoặc bất kỳ ứng dụng PHP nào.
Laravel được tích hợp sẵn middleware, cấu hình, migration, lệnh Artisan,
sự kiện, thông báo, ghi nhật ký qua hàng đợi và bảng quản trị (`Shieldon\Laravel`).

![Bảng điều khiển của bảng quản trị Shieldon: số yêu cầu bị từ chối, thử thách và xếp hàng trong 7 ngày qua, số yêu cầu bị chặn mỗi ngày, các quy tắc đang hoạt động và thiết lập.](../docs/images/panel-dashboard.png)

## Cách thức phòng vệ

![Các lớp của Shieldon: yêu cầu đi qua danh sách chặn biên (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) để loại bỏ các máy khách bị cấm, sau đó qua lớp máy chủ tùy chọn chạy fail2ban, rồi đến middleware tường lửa và quy trình kiểm tra trong ứng dụng PHP của bạn trả về cho phép, từ chối 403, thử thách CAPTCHA hoặc hàng đợi 503; các lệnh cấm có thời hạn lưu lại trong ứng dụng trong khi lệnh cấm vĩnh viễn (do leo thang, mặc định tắt) và lệnh cấm thủ công được đẩy ra biên và ghi vào nhật ký cho fail2ban.](../docs/images/layers.svg)

Mỗi yêu cầu đi qua một chuỗi các giai đoạn kiểm tra trong ứng dụng của bạn.
Các quy tắc đánh giá dựa trên đặc điểm của yêu cầu, còn các bộ lọc dựa trên
hành vi của máy khách. Một máy khách đáng ngờ sẽ nhận CAPTCHA và lệnh cấm
tạm thời; máy khách vẫn tiếp tục vi phạm sẽ bị cấm vĩnh viễn, và các lệnh cấm
vĩnh viễn được đẩy ra tường lửa biên để máy khách bị chặn trước khi chạm tới
máy chủ. Trên một máy chủ đơn lẻ không có lớp biên phía trước,
[fail2ban](https://terrylinooo.github.io/shieldon/vi/3.x/fail2ban.html) có thể chặn chúng ngay tại tường lửa
của máy chủ. Xem [Cách hoạt động](https://terrylinooo.github.io/shieldon/vi/3.x/how-it-works.html).

## Tính năng

- **[Quy tắc](https://terrylinooo.github.io/shieldon/vi/3.x/how-it-works.html)**: danh sách IP cho phép và
  từ chối, lệnh cấm đã lưu, User-Agent, tiêu đề HTTP và DNS ngược.
- **[Trình thu thập dữ liệu tin cậy](https://terrylinooo.github.io/shieldon/vi/3.x/how-it-works.html)**:
  Google, Bing và các bot khác được xác thực qua DNS; kẻ giả mạo sẽ bị từ chối.
- **[Bộ lọc hành vi](https://terrylinooo.github.io/shieldon/vi/3.x/how-it-works.html)**: tần suất yêu cầu,
  cookie JavaScript, Referer, số phiên trên mỗi máy khách và số khách đang trực tuyến.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/vi/3.x/captcha.html)**: hình ảnh, bằng chứng công việc
  (proof of work) hoặc câu đố trượt không cần bên thứ ba, hoặc reCAPTCHA và Turnstile.
- **[Honeypot](https://terrylinooo.github.io/shieldon/vi/3.x/honeypot.html)**: các URL mồi nhử ẩn trong
  JavaScript của bạn sẽ cấm các trình quét gửi yêu cầu tới chúng.
- **[Thăm dò trình quét](https://terrylinooo.github.io/shieldon/vi/3.x/scanner-probes.html)**: `/.env`,
  `/wp-login.php` và các đường dẫn khác mà trình quét thường thử sẽ bị từ chối,
  và trình quét cố tình thử lặp lại sẽ bị cấm.
- **[Thành phần quy tắc](https://terrylinooo.github.io/shieldon/vi/3.x/rule-components.html)**: sắp xếp lại,
  bật/tắt các giai đoạn và tự xây dựng quy tắc của riêng bạn ngay trong bảng quản trị.
- **[Tường lửa biên](https://terrylinooo.github.io/shieldon/vi/3.x/edge-firewalls.html)**: đẩy lệnh cấm vĩnh viễn
  lên Cloudflare, AWS WAF, Google Cloud Armor hoặc Azure WAF.
- **[Cảnh báo](https://terrylinooo.github.io/shieldon/vi/3.x/alerts.html)**: email, Slack, Discord và Telegram,
  kèm bảo vệ chống ngập thông báo.
- **[Bảng quản trị](https://terrylinooo.github.io/shieldon/vi/3.x/admin-panel.html)**: bảng điều khiển, quy tắc,
  nhật ký, cài đặt, nhật ký kiểm toán và kiểm tra tình trạng hệ thống, cùng
  [tài khoản, vai trò và xác thực hai yếu tố](https://terrylinooo.github.io/shieldon/vi/3.x/panel-accounts.html).
- **[REST API](https://terrylinooo.github.io/shieldon/vi/3.x/api.html)** và **[máy chủ MCP](https://terrylinooo.github.io/shieldon/vi/3.x/mcp.html)**:
  kịch bản tự động và các tác nhân AI làm việc qua khóa API, kèm cơ chế phê duyệt
  và giới hạn cứng cho tác nhân.
- **[Nhiều máy chủ](https://terrylinooo.github.io/shieldon/vi/3.x/several-servers.html)**: bộ lưu trữ dùng chung,
  một tác vụ đồng bộ theo lịch, không lưu trạng thái riêng trên từng máy chủ.
- **[Không dùng Laravel](https://terrylinooo.github.io/shieldon/vi/3.x/without-laravel.html)**: cùng một tường lửa
  hoạt động trên PHP thuần hoặc WordPress.

## Yêu cầu hệ thống

- PHP 8.2 trở lên.
- Laravel 12 hoặc 13 cho tích hợp Laravel (Laravel 13 yêu cầu PHP 8.3).
- Cơ sở dữ liệu (MySQL, MariaDB, PostgreSQL hoặc SQLite) và một bộ nhớ đệm
  mà mọi worker dùng chung cho các bộ đếm (Redis, Memcached hoặc cơ sở dữ liệu;
  bộ lưu trữ tệp trên một máy chủ đơn lẻ).
- Tiện ích mở rộng GD cho CAPTCHA hình ảnh mặc định.

Xem chi tiết tại [Cài đặt](https://terrylinooo.github.io/shieldon/vi/3.x/installation.html).

## Bắt đầu nhanh

Cài đặt gói, xuất bản các tệp cấu hình và tạo các bảng dữ liệu:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Chạy migration trước khi bật middleware: tường lửa đọc các bảng của nó trên
mỗi yêu cầu và sẽ chặn theo cơ chế an toàn (fail closed) nếu thiếu bảng.
Sau đó bảo vệ toàn bộ trang bằng cách gắn middleware vào nhóm `web` trong
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Khi đặt sau CDN hoặc bộ cân bằng tải, hãy khai báo trước cho Shieldon
(`SHIELDON_TRUSTED_PROXY_PRESET` cho lớp biên như Cloudflare, hoặc `TrustProxies`
của Laravel cho bộ cân bằng tải), nếu không mọi khách truy cập đều trông như
địa chỉ của proxy và chính proxy đó sẽ bị cấm; xem
[Cài đặt](https://terrylinooo.github.io/shieldon/vi/3.x/installation.html).

Chạy một queue worker, vì các yêu cầu bị chặn được ghi nhật ký bằng tác vụ hàng đợi:

```bash
php artisan queue:work
```

và lên lịch dọn dẹp trong `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Tạo tài khoản bảng quản trị đầu tiên, kiểm tra thiết lập và đăng nhập tại
`/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[Cài đặt](https://terrylinooo.github.io/shieldon/vi/3.x/installation.html) hướng dẫn đầy đủ từng bước.

## Tài liệu

[Mục lục tài liệu](https://terrylinooo.github.io/shieldon/vi/3.x/) mô tả từng tài liệu và liệt kê
các tài liệu thiết kế dành cho người đóng góp.

- **Bắt đầu:** [Cài đặt](https://terrylinooo.github.io/shieldon/vi/3.x/installation.html),
  [Cách hoạt động](https://terrylinooo.github.io/shieldon/vi/3.x/how-it-works.html),
  [Cấu hình](https://terrylinooo.github.io/shieldon/vi/3.x/configuration.html).
- **Bảo vệ:** [Thành phần quy tắc](https://terrylinooo.github.io/shieldon/vi/3.x/rule-components.html),
  [Honeypot](https://terrylinooo.github.io/shieldon/vi/3.x/honeypot.html),
  [Thăm dò trình quét](https://terrylinooo.github.io/shieldon/vi/3.x/scanner-probes.html),
  [Cấm yêu cầu gửi tới trang khác](https://terrylinooo.github.io/shieldon/vi/3.x/cross-site-bans.html),
  [Cookie JavaScript](https://terrylinooo.github.io/shieldon/vi/3.x/javascript-cookie.html),
  [Trình điều khiển CAPTCHA](https://terrylinooo.github.io/shieldon/vi/3.x/captcha.html).
- **Vận hành:** [Cảnh báo](https://terrylinooo.github.io/shieldon/vi/3.x/alerts.html),
  [Tường lửa biên](https://terrylinooo.github.io/shieldon/vi/3.x/edge-firewalls.html),
  [Chặn trên máy chủ với fail2ban](https://terrylinooo.github.io/shieldon/vi/3.x/fail2ban.html),
  [Chạy trên nhiều máy chủ](https://terrylinooo.github.io/shieldon/vi/3.x/several-servers.html),
  [Giới hạn đã biết](https://terrylinooo.github.io/shieldon/vi/3.x/known-limitations.html).
- **Bảng quản trị và tự động hóa:** [Bảng quản trị](https://terrylinooo.github.io/shieldon/vi/3.x/admin-panel.html),
  [Tài khoản bảng quản trị](https://terrylinooo.github.io/shieldon/vi/3.x/panel-accounts.html),
  [REST API](https://terrylinooo.github.io/shieldon/vi/3.x/api.html), [Tác nhân AI và MCP](https://terrylinooo.github.io/shieldon/vi/3.x/mcp.html),
  [Lệnh Artisan và Facade](https://terrylinooo.github.io/shieldon/vi/3.x/artisan.html).
- **Ngoài Laravel:** [Mở rộng](https://terrylinooo.github.io/shieldon/vi/3.x/extending.html),
  [Không dùng Laravel](https://terrylinooo.github.io/shieldon/vi/3.x/without-laravel.html).

## Nâng cấp từ 2.x

Phiên bản 3.0 được viết lại hoàn toàn. [UPGRADE.md](../UPGRADE.md) liệt kê những
thay đổi và cách chuyển đổi cấu hình từ 2.x, bắt đầu với
`php artisan shieldon:migrate-config`.
[CHANGELOG.md](../CHANGELOG.md) liệt kê các thay đổi theo từng bản phát hành.

## Các phiên bản khác

Phần lõi của Shieldon cũng đã được chuyển sang ba ngôn ngữ khác, mỗi bản có gói riêng, middleware dùng chung và tài liệu:

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [tài liệu](https://terrylinooo.github.io/shieldon.py/vi/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [tài liệu](https://terrylinooo.github.io/shieldon.js/vi/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [tài liệu](https://terrylinooo.github.io/shieldon.go/vi/) (net/http)

## Tác giả

Phát triển bởi **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Tiếng Việt)](https://terryl.in/vi/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## Giấy phép

MIT
