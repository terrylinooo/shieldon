# Konfigurasi

[Semua dokumentasi](README.md)

Shieldon dikonfigurasi di `config/shieldon.php`, dan banyak opsinya juga dapat diubah saat runtime melalui panel admin. Halaman ini memetakan bagian-bagian berkas tersebut ke halaman yang menjelaskannya, menjelaskan opsi mana yang dapat diubah oleh panel serta bagaimana nilai tersimpan di-cache, dan membahas halaman-halaman yang dilihat pengunjung beserta terjemahannya.

## config/shieldon.php

Semuanya berada di `config/shieldon.php`, terdokumentasi bagian demi bagian (publikasikan dengan `php artisan shieldon:install`):

| Bagian | Isi |
|---|---|
| `enabled` | Menonaktifkan firewall tanpa menghapus middleware (`SHIELDON_ENABLED`). |
| `stages` | Aturan dan filter yang dijalankan secara berurutan. Tambahkan class Anda sendiri. Lihat [Cara kerja](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Daftar dan batas dari setiap tahap. |
| `bans` | Durasi pemblokiran sementara dan eskalasi. Lihat [Pemblokiran](how-it-works.md). |
| `honeypot`, `probes` | Berkas perangkap dan pemblokiran honeypot; katalog, grup, pola, pengecualian, dan pemblokiran probe pemindai. Lihat [Honeypot](honeypot.md) dan [Probe pemindai](scanner-probes.md). |
| `captcha` | Driver CAPTCHA (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), kuncinya, dan rute tantangan. Lihat [Driver CAPTCHA](captcha.md). |
| `pages` | Tautan kontak untuk orang yang keliru diblokir; apakah halaman menampilkan alasannya. Lihat [di bawah](#halaman-dan-terjemahan). |
| `panel` | Jalur panel admin, domain, middleware, mode masuk, batas waktu diam (*idle timeout*), jumlah hari dasbor, dan logo. Lihat [Panel admin](admin-panel.md) dan [Akun panel](panel-accounts.md). |
| `api`, `mcp` | Kunci dan batas REST API; sakelar dan persetujuan server MCP. Lihat [REST API](api.md) dan [Agen AI dan MCP](mcp.md). |
| `settings` | Cara pengaturan runtime di-cache. Lihat [di bawah](#pengaturan-saat-runtime). |
| `logs`, `audit` | Retensi log dan antrean; retensi log audit. |
| `notifications` | Ke mana peringatan dikirim (email, Slack, Discord, Telegram, saluran notifikasi apa pun) dan seberapa sering. Lihat [Peringatan](alerts.md). |
| `edge`, `trusted_proxies` | Edge firewall dan kredensialnya; membaca alamat klien di balik edge. Lihat [Edge firewall](edge-firewalls.md). |
| `database`, `counters`, `dns` | Nama koneksi dan tabel, serta penyimpanan cache untuk penghitung dan jawaban DNS. Lihat [Berjalan di beberapa server](several-servers.md). |

[Halaman Sistem](admin-panel.md) di panel mencantumkan setiap variabel lingkungan yang dibaca oleh berkas ini, beserta kunci konfigurasi dan nilai yang sedang berlaku.

## Pengaturan saat runtime

Banyak opsi juga dapat diubah saat runtime, dari panel admin atau melalui `Shieldon::updateSettings()`: daftar pada aturan, batas dan jendela waktu filter, pemblokiran dan eskalasi, driver CAPTCHA, opsi halaman, retensi log, event notifikasi, opsi honeypot dan probe pemindai, urutan dan sakelar alur inspeksi, serta edge firewall (`Shieldon\Core\Settings\SettingsSchema` merinci kunci-kuncinya). Nilai yang tersimpan menggantikan nilai di dalam berkas konfigurasi sampai direset ("Use config value" di panel). Daftar tahap, koneksi, dan rute hanya dibaca dari berkas konfigurasi, begitu pula setiap kredensial selain milik edge firewall.

![Halaman Pengaturan: unggah logo Anda sendiri, serta pengaturan runtime untuk driver CAPTCHA, retensi log, event notifikasi, dan halaman pengunjung, masing-masing menampilkan nilai konfigurasinya.](../../images/panel-settings.png)

Opsi untuk suatu tahap berada di kartunya pada halaman [Komponen aturan](rule-components.md), bukan di halaman Settings; opsi edge firewall berada di halaman [Edge firewall](edge-firewalls.md).

Pengaturan yang tersimpan dibaca dari tabel pengaturan satu kali dan di-cache di `settings.cache_store` (`null` berarti menggunakan penyimpanan bawaan) selama `settings.cache_ttl` detik (satu jam; `0` membaca tabel pada setiap permintaan). Perubahan akan langsung menulis pengaturan baru ke dalam cache, sehingga server yang berbagi penyimpanan yang sama akan melihatnya pada permintaan berikutnya; dengan penyimpanan yang tidak dibagikan (`file`), server lain baru melihat perubahan ketika cache-nya kedaluwarsa. Di bawah Octane, sebuah worker mempertahankan pengaturan yang dimuat saat awal sampai ia dimulai ulang.

Setiap permintaan melalui middleware `shieldon` memerlukan pengaturan ini, apa pun tahapnya: sebelum tabel pengaturan ada, atau ketika cache kedaluwarsa sementara basis data mati, permintaan tersebut akan gagal alih-alih lolos tanpa pemeriksaan, begitu pula jika nilai tersimpan diedit secara manual sehingga tidak lagi sesuai format. Mengatur `enabled` menjadi `false` melewati Shieldon tanpa membaca pengaturan tersebut.

## Halaman dan terjemahan

Halaman tantangan, penolakan, dan antrean berupa tampilan Blade dengan terjemahan dalam bahasa Inggris, Tionghoa Tradisional, Tionghoa Sederhana, dan Jepang. Publikasikan untuk mengubahnya:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Berkas `layout.blade.php` yang dipublikasikan harus tetap mempertahankan `@stack('styles')` di dalam tag `<style>`: halaman tantangan mendorong gaya milik driver ke sana (milik puzzle geser, atau milik driver buatan Anda yang mengimplementasikan `HasStyles`). Layout yang dipublikasikan sebelum driver geser ada tidak memilikinya, sehingga puzzle tampil tanpa gaya; publikasikan ulang, atau tambahkan baris tersebut. `php artisan shieldon:doctor` memperingatkan jika driver-nya adalah geser sementara layout terpublikasi tidak memiliki stack tersebut, atau tampilan tantangan terpublikasi tidak memiliki blok `@push('styles')`.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) menambahkan tautan bagi orang yang diblokir karena kesalahan: berupa URL `http(s)` atau `mailto`, atau sebuah jalur; nilai selain itu diabaikan dan dicatat ke log. `pages.show_reason` menambahkan kode alasan, seperti `minutely_limit`, ke halaman dan respons JSON; lihat [Putusan](how-it-works.md).

## Lihat juga

- [Instalasi](installation.md).
- [Perintah Artisan dan facade](artisan.md): `Shieldon::updateSettings()`.
- [Memperluas Shieldon](extending.md): pengaturan milik Anda sendiri.
