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
  <a href="README.vi.md">Tiếng Việt</a> ·
  <strong>Bahasa Indonesia</strong> ·
  <a href="README.ar.md">العربية</a>
</p>

Firewall aplikasi web untuk PHP, dengan integrasi Laravel kelas satu.

Shieldon memeriksa setiap permintaan sebelum aplikasi Anda memprosesnya. Firewall ini menolak
alamat dan crawler yang tidak Anda inginkan, memverifikasi mesin pencari melalui DNS,
menghitung seberapa cepat dan tidak wajarnya setiap klien menjelajah, serta menampilkan CAPTCHA
kepada klien yang terlihat seperti skrip. Pengunjung yang menyelesaikannya dapat terus
menjelajah; skrip yang terus membanjiri permintaan dapat diblokir secara permanen. Panel admin
menampilkan apa yang diblokir dan memungkinkan Anda mengubah aturan serta batas tanpa perlu deploy ulang.

Logika keputusannya adalah PHP murni (`Shieldon\Core`) tanpa ketergantungan framework,
sehingga juga dapat berjalan di WordPress atau aplikasi PHP mana pun. Laravel
mendapatkan middleware, konfigurasi, migrasi, perintah Artisan, event,
notifikasi, pencatatan log berbasis antrean, dan panel admin (`Shieldon\Laravel`).

![Dasbor panel admin Shieldon: permintaan yang ditolak, ditantang, dan diantrekan dalam 7 hari terakhir, permintaan yang diblokir per hari, aturan aktif, dan pengaturan.](../docs/images/panel-dashboard.png)

## Cara kerjanya dalam bertahan

![Lapisan Shieldon: permintaan melewati daftar blokir edge (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) yang menjatuhkan klien terblokir, lalu lapisan server opsional yang menjalankan fail2ban, kemudian middleware firewall aplikasi PHP Anda dan alur inspeksi yang mengembalikan izin (allow), tolak 403, tantangan CAPTCHA, atau antre 503; pemblokiran sementara tetap berada di aplikasi sedangkan pemblokiran permanen (melalui eskalasi, nonaktif secara default) dan pemblokiran manual dikirim ke edge serta ditulis ke log untuk fail2ban.](../docs/images/layers.svg)

Setiap permintaan berjalan melalui serangkaian tahapan di aplikasi Anda. Aturan memutuskan
berdasarkan tampilan permintaan, sementara filter berdasarkan perilaku klien. Klien yang
mencurigakan mendapatkan CAPTCHA dan pemblokiran sementara; klien yang terus memaksa
akan diblokir selamanya, dan pemblokiran permanen dikirim keluar ke firewall edge Anda,
sehingga klien ditolak sebelum mencapai server. Pada satu server tanpa edge di depannya,
[fail2ban](../docs/id/3.x/fail2ban.md) dapat menolaknya di firewall server itu sendiri. Lihat
[Cara kerja](../docs/id/3.x/how-it-works.md).

## Fitur

- **[Aturan](../docs/id/3.x/how-it-works.md)**: daftar izin dan daftar tolak IP,
  pemblokiran tersimpan, user agent, header, dan reverse DNS.
- **[Crawler tepercaya](../docs/id/3.x/how-it-works.md)**: Google, Bing,
  dan lainnya diverifikasi melalui DNS; peniru akan ditolak.
- **[Filter perilaku](../docs/id/3.x/how-it-works.md)**: laju permintaan,
  cookie JavaScript, referer, sesi per klien, dan pengunjung
  online.
- **[CAPTCHA](../docs/id/3.x/captcha.md)**: gambar, proof of work, atau teka-teki
  geser tanpa pihak ketiga, maupun reCAPTCHA dan Turnstile.
- **[Honeypot](../docs/id/3.x/honeypot.md)**: URL umpan yang tersembunyi di dalam
  JavaScript Anda memblokir pemindai yang memintanya.
- **[Probe pemindai](../docs/id/3.x/scanner-probes.md)**: `/.env`,
  `/wp-login.php`, dan jalur lain yang dicoba pemindai akan ditolak, dan
  pemindai yang terus mencoba akan diblokir.
- **[Komponen aturan](../docs/id/3.x/rule-components.md)**: susun ulang dan ubah
  urutan tahapan, serta buat aturan Anda sendiri di dalam panel.
- **[Firewall edge](../docs/id/3.x/edge-firewalls.md)**: pemblokiran permanen dikirim
  ke Cloudflare, AWS WAF, Google Cloud Armor, atau Azure WAF.
- **[Peringatan](../docs/id/3.x/alerts.md)**: email, Slack, Discord, dan Telegram,
  dengan perlindungan banjir notifikasi.
- **[Panel admin](../docs/id/3.x/admin-panel.md)**: dasbor, aturan, log,
  pengaturan, log audit, dan pemeriksaan kesehatan, dengan
  [akun, peran, dan autentikasi dua faktor](../docs/id/3.x/panel-accounts.md).
- **[REST API](../docs/id/3.x/api.md)** dan **[server MCP](../docs/id/3.x/mcp.md)**:
  skrip dan agen AI bekerja menggunakan kunci API, dengan persetujuan dan batas
  ketat untuk agen.
- **[Beberapa server](../docs/id/3.x/several-servers.md)**: penyimpanan bersama, satu
  sinkronisasi terjadwal, tanpa status per server.
- **[Tanpa Laravel](../docs/id/3.x/without-laravel.md)**: firewall yang sama di
  PHP murni atau WordPress.

## Persyaratan

- PHP 8.2 atau lebih baru.
- Laravel 12 atau 13 untuk integrasi Laravel (Laravel 13 membutuhkan PHP 8.3).
- Basis data (MySQL, MariaDB, PostgreSQL, atau SQLite) dan penyimpanan cache
  yang dipakai bersama oleh setiap worker untuk penghitung (Redis, Memcached, atau basis data;
  penyimpanan file pada satu server).
- Ekstensi GD untuk CAPTCHA gambar default.

[Instalasi](../docs/id/3.x/installation.md) memuat detail lengkapnya.

## Mulai cepat

Pasang paket, publikasikan file-filenya, dan buat tabelnya:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Jalankan migrasi sebelum Anda mengaktifkan middleware: firewall membaca
tabelnya pada setiap permintaan, dan gagal tertutup (fail closed) tanpanya. Kemudian lindungi
seluruh situs dengan menambahkan middleware ke grup `web` di
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Di balik CDN atau load balancer, beri tahu Shieldon terlebih dahulu
(`SHIELDON_TRUSTED_PROXY_PRESET` untuk edge seperti Cloudflare, atau
`TrustProxies` milik Laravel untuk load balancer), jika tidak setiap pengunjung akan terlihat seperti
alamat proxy dan proxy itu sendiri yang akan diblokir; lihat
[Instalasi](../docs/id/3.x/installation.md).

Jalankan queue worker, karena permintaan yang diblokir dicatat oleh job antrean:

```bash
php artisan queue:work
```

dan jadwalkan pembersihan di `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Buat akun panel admin pertama, periksa pengaturan, lalu masuk di
`/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[Instalasi](../docs/id/3.x/installation.md) membahas setiap langkah secara lengkap.

## Dokumentasi

[Indeks dokumentasi](../docs/id/3.x/README.md) menjelaskan setiap dokumen dan
mencantumkan dokumen desain bagi para kontributor.

- **Memulai:** [Instalasi](../docs/id/3.x/installation.md),
  [Cara kerja](../docs/id/3.x/how-it-works.md),
  [Konfigurasi](../docs/id/3.x/configuration.md).
- **Perlindungan:** [Komponen aturan](../docs/id/3.x/rule-components.md),
  [Honeypot](../docs/id/3.x/honeypot.md),
  [Probe pemindai](../docs/id/3.x/scanner-probes.md),
  [Memblokir permintaan untuk situs lain](../docs/id/3.x/cross-site-bans.md),
  [Cookie JavaScript](../docs/id/3.x/javascript-cookie.md),
  [Driver CAPTCHA](../docs/id/3.x/captcha.md).
- **Operasi:** [Peringatan](../docs/id/3.x/alerts.md),
  [Firewall edge](../docs/id/3.x/edge-firewalls.md),
  [Pemblokiran di server dengan fail2ban](../docs/id/3.x/fail2ban.md),
  [Berjalan di beberapa server](../docs/id/3.x/several-servers.md),
  [Batasan yang diketahui](../docs/id/3.x/known-limitations.md).
- **Panel admin dan otomatisasi:** [Panel admin](../docs/id/3.x/admin-panel.md),
  [Akun panel](../docs/id/3.x/panel-accounts.md),
  [REST API](../docs/id/3.x/api.md), [Agen AI dan MCP](../docs/id/3.x/mcp.md),
  [Perintah Artisan dan facade](../docs/id/3.x/artisan.md).
- **Di luar Laravel:** [Ekstensi](../docs/id/3.x/extending.md),
  [Tanpa Laravel](../docs/id/3.x/without-laravel.md).

## Upgrade dari 2.x

3.0 adalah penulisan ulang. [UPGRADE.md](../UPGRADE.md) mencantumkan apa yang berubah dan cara
memindahkan pengaturan 2.x, dimulai dengan `php artisan shieldon:migrate-config`.
[CHANGELOG.md](../CHANGELOG.md) mencantumkan perubahan untuk setiap rilis.

## Penulis

Dibuat oleh **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Bahasa Indonesia)](https://terryl.in/id/blog) · [X (@terrylinooo)](https://x.com/terrylinooo)

## Lisensi

MIT. Lihat [LICENSE](../LICENSE).
