# Chặn trên máy chủ với fail2ban

[Tất cả tài liệu](README.md)

Shieldon không tự thay đổi tường lửa của máy chủ (iptables, nftables). Trang
này trình bày cách một máy chủ đơn lẻ nhận truy cập trực tiếp từ người dùng
vẫn có thể loại bỏ các địa chỉ bị chặn trước khi chúng chạm tới PHP: Shieldon
ghi mỗi lệnh chặn vĩnh viễn ra một tệp nhật ký, và
[fail2ban](https://github.com/fail2ban/fail2ban) sẽ đọc tệp đó.

## Khi nào nên dùng

Thay đổi tường lửa của máy chủ cần quyền root, quyền mà PHP tuyệt đối không
nên có; còn phía sau một CDN, bộ cân bằng tải hoặc reverse proxy, máy chủ
chỉ nhìn thấy địa chỉ của proxy, nên chặn tại đây sẽ chặn luôn cả proxy và
toàn bộ người truy cập. Phía sau một biên, hãy dùng
[Tường lửa biên](edge-firewalls.md) thay thế.

fail2ban chạy độc lập với quyền root và đọc từ tệp nhật ký. Hãy ghi mỗi lệnh
chặn vĩnh viễn thành một dòng vào một tệp nhật ký riêng của nó. Các lệnh
chặn tạm thời được cố ý bỏ qua: việc giải CAPTCHA có thể gỡ bỏ chúng, điều mà
một kết nối bị ngắt ngang không bao giờ làm được.

## Ghi các lệnh chặn ra nhật ký

Trong `config/logging.php`:

```php
'channels' => [
    // ...
    'fail2ban' => [
        'driver' => 'single',
        'path' => storage_path('logs/fail2ban.log'),
        'level' => 'notice',
    ],
],
```

Trong phương thức `boot()` của một service provider:

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

Event::listen(function (IpBanned $event): void {
    if (DesiredBlocklist::pushes($event->rule)) {
        Log::channel('fail2ban')->notice('Shieldon ban '.$event->rule->ip);
    }
});

Event::listen(function (BanEscalated $event): void {
    Log::channel('fail2ban')->notice('Shieldon ban '.$event->visitor->ip);
});
```

`DesiredBlocklist::pushes()` chính là phép kiểm tra mà cơ chế
[đồng bộ biên](edge-firewalls.md) sử dụng: nó cho qua các lệnh chặn thủ công
và các lệnh chặn do một tầng yêu cầu không có thời hạn, đồng thời bỏ qua các
lệnh chặn tạm thời và những lệnh chặn tự hết hạn của một tầng, chẳng hạn như
mức một ngày của [honeypot](honeypot.md) và
[thăm dò của trình quét](scanner-probes.md). Nếu không bỏ qua, những lệnh
này sẽ kéo dài theo `bantime` của fail2ban (một tuần như cấu hình bên dưới)
thay vì một ngày. Một lệnh chặn được nâng cấp mức sẽ đi qua sự kiện
`BanEscalated`.

Mỗi lệnh chặn ghi một dòng có dạng như
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Cấu hình fail2ban

Trên máy chủ, tạo `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

và `/etc/fail2ban/jail.d/shieldon.local`:

```ini
[shieldon]
enabled     = true
filter      = shieldon
logpath     = /var/www/app/storage/logs/fail2ban.log
backend     = auto
logtimezone = UTC
maxretry    = 1
bantime     = 1w
port        = http,https
banaction   = nftables-multiport
ignoreip    = 127.0.0.1/8 ::1
```

- `logtimezone` phải trùng với `timezone` của ứng dụng (mặc định là UTC trừ
  khi bạn đổi), là múi giờ mà Laravel dùng để ghi thời gian.
- `backend = auto` đọc trực tiếp từ tệp; trên các bản phân phối mặc định
  dùng `systemd`, nếu thiếu dòng này thì jail sẽ không bao giờ nhìn thấy tệp
  nhật ký.
- `maxretry = 1`: một dòng tương ứng với một lần chặn. `bantime` là thời
  gian riêng của fail2ban: thời hạn đặt trong Shieldon không được truyền sang
  đây, và việc gỡ chặn trong Shieldon không tự gỡ chặn trong fail2ban. Hãy gỡ
  chặn tại đó nữa: `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Đưa địa chỉ của chính bạn và của hệ thống giám sát vào `ignoreip`.
- Kiểm tra bộ lọc bằng
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` và kiểm
  tra cấu hình bằng `sudo fail2ban-client --test`.

## Xem thêm

- [Tường lửa biên](edge-firewalls.md): đẩy chính những lệnh chặn đó lên CDN
  hoặc cloud WAF.
- [Lệnh Artisan và facade](artisan.md): các sự kiện mà Shieldon phát ra.
