# Instalasi

[Semua dokumentasi](README.md)

Panduan ini menjelaskan pemasangan Shieldon di aplikasi Laravel: paketnya, tabel-tabelnya, middleware-nya, alamat klien di balik proxy, worker antrean, pembersihan terjadwal, dan akun panel admin pertama. Di bagian akhir terdapat pemeriksaan yang perlu dijalankan serta langkah-langkah setelah memperbarui Shieldon. Untuk situs tanpa Laravel, lihat [Tanpa Laravel](without-laravel.md).

## Persyaratan

- PHP 8.2 atau lebih baru.
- Laravel 12 atau 13 (Laravel 13 memerlukan PHP 8.3).
- Basis data untuk aturan, log, dan pengaturan yang tersimpan: MySQL, MariaDB, PostgreSQL, atau SQLite.
- Penyimpanan cache (*cache store*) yang dibagikan oleh semua worker (Redis, Memcached, database; file pada server tunggal) untuk penghitung. Driver `array` melupakan semuanya setelah setiap permintaan, sehingga tidak ada batas yang akan terpicu.
- Ekstensi GD untuk CAPTCHA gambar bawaan dan puzzle geser; CAPTCHA proof-of-work tidak memerlukan ekstensi apa pun; Google reCAPTCHA dan Cloudflare Turnstile memerlukan kunci masing-masing. Lihat [Driver CAPTCHA](captcha.md).

Opsional:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) untuk [server MCP](mcp.md) yang digunakan oleh agen AI.
- Ekstensi openssl untuk [edge firewall](edge-firewalls.md) Google Cloud Armor, yang melakukan autentikasi menggunakan kunci akun layanan (*service account*).

## Memasang paket

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` memublikasikan `config/shieldon.php` dan berkas hasil build panel admin. Perintah ini mempertahankan berkas konfigurasi yang sudah pernah dipublikasikan kecuali Anda menyertakan `--force`; berkas panel selalu diperbarui ke versi terbaru. Saat dijalankan di terminal, perintah ini juga menawarkan untuk menjalankan migrasi dan membuat akun panel pertama.

## Migrasi

Berkas migrasi tidak dipublikasikan secara bawaan: `php artisan migrate` menjalankannya langsung dari paket, sehingga setelah memperbarui Shieldon, Anda cukup menjalankan `php artisan migrate` untuk mendapatkan tabel dan kolom baru.

Untuk mengubah migrasi, publikasikan berkasnya sebelum menjalankan `migrate` yang pertama:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Setiap berkas migrasi yang dipublikasikan akan dijalankan menggantikan milik paket. Salinan yang dipublikasikan setelah `migrate` pertama akan memiliki stempel waktu baru dan akan mencoba membuat tabel lagi. Mengatur `shieldon.database.migrations` ke `false` akan mengecualikannya sama sekali dari `migrate`, bagi aplikasi yang mengelola migrasinya sendiri.

Nama tabel ditentukan di `shieldon.database.tables`, dan `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) memilih koneksi selain koneksi bawaan. Migrasi membuat tabel sesuai nama yang disetel saat dijalankan: setelah mengubah nama tabel, ubah nama tabel di basis data atau rollback migrasi lalu jalankan kembali.

> **Jalankan migrasi sebelum mengaktifkan middleware.** Tahap-tahap bawaan membaca tabel aturan Shieldon pada setiap permintaan, dan setiap permintaan memerlukan pengaturannya. Selama tabel belum ada, dan kapan pun basis data sedang mati, permintaan yang melewati middleware akan gagal dengan galat alih-alih lolos tanpa pemeriksaan: firewall menerapkan prinsip *fail closed*. `php artisan shieldon:doctor` memeriksa tabel, pengaturan, tahap-tahap, penyimpanan penghitung, driver CAPTCHA, dan panel; [halaman Sistem](admin-panel.md) di panel menjalankan pemeriksaan yang sama.

## Melindungi rute Anda

Lindungi rute Anda dengan middleware `shieldon`. Untuk seluruh situs, tambahkan middleware ini ke grup `web` di `bootstrap/app.php`, setelah middleware sesi (filter sesi memerlukannya):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

atau hanya pada rute tertentu:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Menambahkannya ke grup `web` mengecualikan `routes/api.php`, yang memang dibutuhkan klien API jika Anda mengaktifkan [cookie JavaScript](javascript-cookie.md). Dua bagian Shieldon berjalan sendiri di luar middleware ini: rute perangkap [honeypot](honeypot.md), dan middleware global `CatchProbes` yang memungkinkan tahap [probe pemindai](scanner-probes.md) melihat jalur yang tidak ditangani rute mana pun.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) menonaktifkan firewall tanpa perlu menghapus middleware.

## Di balik CDN atau load balancer

Di balik CDN atau load balancer, koneksi datang dari proxy, bukan langsung dari pengunjung. Sebelum Shieldon diberi tahu, setiap pengunjung akan dianggap memiliki alamat proxy tersebut: semuanya berbagi satu set penghitung, beberapa menit yang sibuk akan memberi tantangan kepada semua orang, dan pemblokiran akan jatuh ke proxy—yang berarti memblokir semua pengunjung. Siapkan hal ini sebelum Anda mengaktifkan middleware:

- **Di balik edge** (Cloudflare, Amazon CloudFront, load balancer Google, Azure Front Door), sebutkan penyedianya di `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon kemudian membaca alamat klien dari header milik edge tersebut, dan hanya ketika koneksi datang dari rentang IP resmi edge yang dipublikasikan. Preset ini khusus milik Shieldon: agar `Request::ip()` di bagian lain aplikasi Anda juga akurat, atur `TrustProxies` Laravel juga. Lihat [IP klien sebenarnya di balik edge](edge-firewalls.md).
- **Di balik load balancer atau reverse proxy milik Anda sendiri**, konfigurasikan `TrustProxies` Laravel dengan alamat proxy tersebut; Shieldon membaca `Request::ip()`. Jika ada edge juga di depannya, lihat [Berjalan di beberapa server](several-servers.md).

`php artisan shieldon:doctor` memeriksa preset tersebut beserta usia daftar rentang IP-nya.

## Menjalankan worker antrean

Permintaan yang diblokir dicatat dan notifikasi dikirim melalui *queued job*, bukan saat pengunjung sedang menunggu, jadi jalankan worker antrean:

```bash
php artisan queue:work
```

Pada koneksi `sync`, pekerjaan tersebut tetap dijalankan selama permintaan berlangsung. `shieldon.logs.queue` dan `shieldon.notifications.queue` menentukan koneksi dan antrean (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Saat terjadi serangan, akan ada satu job untuk setiap permintaan yang diblokir: berikan antrean tersendiri jika job lain di aplikasi Anda tidak boleh ikut mengantre di belakangnya.

## Menjadwalkan pembersihan

Jadwalkan `shieldon:prune` di `routes/console.php`. Perintah ini menghapus aturan yang kedaluwarsa, log lama, entri log audit lama, dan permintaan persetujuan lama:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` penting begitu Anda memiliki beberapa server; lihat [Berjalan di beberapa server](several-servers.md).

## Membuat akun panel pertama

Akun panel pertama bertipe Owner, dan hanya Artisan yang dapat membuatnya (`shieldon:install` menawarkan langkah ini):

```bash
php artisan shieldon:admin create admin
```

Setelah itu masuk di `/shieldon/login`. Lihat [Akun panel](panel-accounts.md) untuk akun lainnya, peran dan autentikasi dua faktor, atau untuk mengizinkan pengguna aplikasi Anda masuk sebagai gantinya.

## Memeriksa pengaturan

```bash
php artisan shieldon:doctor
```

Perintah doctor memeriksa tabel, pengaturan, tahap-tahap, penyimpanan penghitung, driver CAPTCHA, peringatan, edge firewall, dan panel, serta memberi peringatan mengenai hal apa pun yang hanya bekerja pada satu server. Opsi `--edge` juga meminta daftar blokir dari masing-masing edge firewall. [Halaman Sistem](admin-panel.md) di panel menjalankan pemeriksaan yang sama.

## Setelah memperbarui Shieldon (3.x)

Setelah `composer update`:

1. Jalankan `php artisan migrate` untuk tabel dan kolom baru.
2. Publikasikan ulang berkas hasil build panel (panel akan memberi tahu jika berkasnya sudah usang):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` melakukan hal yang sama.
3. Jika rute atau konfigurasi di-cache, cache ulang keduanya (`php artisan optimize`).

Untuk memigrasikan situs 2.x, lihat [UPGRADE.md](../../../UPGRADE.md).

## Lihat juga

- [Cara kerja](how-it-works.md): apa yang dilakukan middleware pada setiap permintaan.
- [Konfigurasi](configuration.md): setiap bagian dari `config/shieldon.php`.
- [Panel admin](admin-panel.md): apa yang ditampilkan oleh panel.
