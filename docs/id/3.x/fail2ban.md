# Pemblokiran di server dengan fail2ban

[Semua dokumentasi](README.md)

Shieldon tidak mengubah firewall milik server sendiri (iptables, nftables).
Halaman ini menunjukkan cara agar satu server yang diakses langsung oleh
pengunjung tetap dapat menjatuhkan alamat yang diblokir sebelum mencapai PHP:
Shieldon menulis setiap pemblokiran permanen ke sebuah log, dan
[fail2ban](https://github.com/fail2ban/fail2ban) membacanya.

## Kapan menggunakannya

Mengubah firewall server memerlukan akses root, yang tidak boleh dimiliki PHP,
dan di balik CDN, load balancer, atau reverse proxy, server hanya melihat
alamat proxy tersebut, sehingga pemblokiran di sana akan memblokir proxy, dan
bersamanya seluruh pengunjung. Di balik edge, gunakan
[Edge firewall](edge-firewalls.md) sebagai gantinya.

fail2ban berjalan sebagai root secara terpisah dan membaca sebuah log. Tulis
satu baris per pemblokiran permanen ke log tersendiri. Pemblokiran sementara
sengaja tidak disertakan: menyelesaikan CAPTCHA akan mencabutnya, hal yang
tidak akan pernah bisa dilakukan jika koneksi sudah dijatuhkan.

## Menulis pemblokiran ke log

Di `config/logging.php`:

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

Di `boot()` milik service provider:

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

`DesiredBlocklist::pushes()` adalah pengujian yang dipakai oleh
[sinkronisasi edge](edge-firewalls.md): metode ini meloloskan pemblokiran manual
serta pemblokiran yang diminta oleh stage tanpa masa kedaluwarsa, dan
mengecualikan pemblokiran sementara serta pemblokiran dari stage yang
kedaluwarsa sendiri, seperti batas satu hari milik [honeypot](honeypot.md) dan
[pemeriksaan pemindai](scanner-probes.md). Tanpa itu, pemblokiran tersebut akan
berlangsung selama `bantime` fail2ban (satu minggu pada contoh di bawah), bukan
satu hari. Pemblokiran yang mengalami eskalasi datang sebagai `BanEscalated`.

Setiap pemblokiran menulis baris seperti
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Mengonfigurasi fail2ban

Di server, buat `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

dan `/etc/fail2ban/jail.d/shieldon.local`:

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

- `logtimezone` harus sama dengan `timezone` aplikasi Anda (UTC kecuali Anda
  mengubahnya), zona waktu yang dipakai Laravel saat menulis log.
- `backend = auto` membaca berkas secara langsung; pada distribusi yang
  bawaannya `systemd`, tanpanya jail tidak pernah melihat log tersebut.
- `maxretry = 1`: satu baris berarti satu pemblokiran. `bantime` adalah milik
  fail2ban sendiri: masa kedaluwarsa yang disetel di Shieldon tidak diteruskan,
  dan mencabut pemblokiran di Shieldon tidak mencabutnya di fail2ban. Cabut di
  sana juga: `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Masukkan alamat Anda sendiri dan alamat pemantauan Anda ke dalam `ignoreip`.
- Periksa filter dengan
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` dan periksa
  konfigurasi dengan `sudo fail2ban-client --test`.

## Lihat juga

- [Edge firewall](edge-firewalls.md): pemblokiran yang sama dikirim ke CDN atau
  WAF cloud.
- [Perintah Artisan dan facade](artisan.md): event yang dikirimkan oleh
  Shieldon.
