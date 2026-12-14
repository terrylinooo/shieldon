# Dokumentasi Shieldon 3.x

Panduan untuk memasang, mengonfigurasi, dan menjalankan Shieldon 3.x, sebuah firewall aplikasi web untuk PHP dengan integrasi Laravel kelas utama. Mulailah dengan [Instalasi](installation.md) dan [Cara kerja](how-it-works.md); selebihnya dapat dibaca dalam urutan mana pun. Halaman utama proyek ini ada di [README](../../../README.md).

Panduan di bawah ini ditujukan bagi pengguna yang memasang dan menjalankan Shieldon; nama berkasnya menggunakan huruf kecil. Dokumen desain untuk kontributor berada secara terpisah di [design/](#untuk-kontributor), dengan nama huruf kapital. Panduan yang lebih panjang dari 400 baris diawali dengan daftar bagiannya.

## Memulai

| Dokumen | Cakupan |
|---|---|
| [Instalasi](installation.md) | Persyaratan, paket, migrasi, middleware, alamat klien di balik CDN atau load balancer, worker antrean, pembersihan terjadwal, akun panel pertama, pembaruan Shieldon (3.x). |
| [Cara kerja](how-it-works.md) | Istilah, lapisan pertahanan, alur inspeksi, putusan, aturan, filter, dan pemblokiran. |
| [Konfigurasi](configuration.md) | Bagian-bagian `config/shieldon.php`, pengaturan saat runtime, serta halaman untuk pengunjung dan terjemahannya. |

## Perlindungan

| Dokumen | Cakupan |
|---|---|
| [Komponen aturan](rule-components.md) | Mengatur urutan dan mengaktifkan/menonaktifkan tahap di panel, pengecekan urutan, komponen yang dibuat tanpa kode, menguji permintaan. |
| [Honeypot](honeypot.md) | URL umpan yang disembunyikan di dalam JavaScript Anda yang akan memblokir siapa pun yang memintanya. |
| [Probe pemindai](scanner-probes.md) | Menolak jalur yang sering dicoba pemindai kerentanan, dan memblokir klien yang terus mencoba. |
| [Memblokir permintaan yang dibuat untuk situs lain](cross-site-bans.md) | Mengapa permintaan yang dibuat browser untuk situs lain tidak diblokir secara bawaan, dan opsi untuk memblokirnya. |
| [Cookie JavaScript](javascript-cookie.md) | Memberikan tantangan kepada klien yang tidak menjalankan JavaScript, serta menjaga klien AJAX dan API tetap berjalan. |
| [Driver CAPTCHA](captcha.md) | Gambar, proof of work, puzzle geser, reCAPTCHA, dan Turnstile: apa yang dibuktikan dan biaya masing-masing. |

## Operasional

| Dokumen | Cakupan |
|---|---|
| [Peringatan](alerts.md) | Peringatan pemblokiran melalui email, Slack, Discord, dan Telegram, serta perlindungan dari banjir notifikasi. |
| [Edge firewall](edge-firewalls.md) | Mendorong pemblokiran permanen ke Cloudflare, AWS WAF, Google Cloud Armor, atau Azure WAF, serta membaca alamat klien di balik edge. |
| [Pemblokiran di server dengan fail2ban](fail2ban.md) | Menjatuhkan alamat yang diblokir pada server tunggal yang diakses secara langsung. |
| [Berjalan di beberapa server](several-servers.md) | State apa saja yang disimpan di mana dan apa yang harus dibagikan oleh setiap server. |
| [Batasan yang diketahui](known-limitations.md) | Kompromi dan batasan yang perlu diketahui. |

## Panel admin dan otomatisasi

| Dokumen | Cakupan |
|---|---|
| [Panel admin](admin-panel.md) | Halaman-halaman panel, log audit, halaman Sistem, dan logo Anda sendiri. |
| [Akun panel](panel-accounts.md) | Akun, peran dan izin, autentikasi dua faktor, serta mengizinkan pengguna aplikasi Anda masuk sebagai gantinya. |
| [REST API](api.md) | Kunci API, endpoint, galat, batas laju, dan dokumen OpenAPI. |
| [openapi.json](openapi.json) | Dokumen OpenAPI 3.1 untuk REST API, yang dijaga agar selalu selaras dengan kode melalui pengujian. |
| [Agen AI dan MCP](mcp.md) | Server MCP, perkakasnya, persetujuan dan batas kerasnya, serta cara menghubungkan klien. |
| [Perintah Artisan dan facade](artisan.md) | Setiap perintah, facade `Shieldon`, dan event-eventnya. |

## Di luar Laravel

| Dokumen | Cakupan |
|---|---|
| [Memperluas Shieldon](extending.md) | Tahap, driver CAPTCHA, dan pengaturan milik Anda sendiri. |
| [Tanpa Laravel](without-laravel.md) | PHP murni dan WordPress: front controller, honeypot, probe, peringatan, dan sinkronisasi edge. |

## Peningkatan versi

[UPGRADE.md](../../../UPGRADE.md) merinci perubahan dari versi 2.x dan cara memigrasikan pengaturan 2.x; [CHANGELOG.md](../../../CHANGELOG.md) mencatat perubahan pada setiap rilis.

## Untuk kontributor

Dokumen di dalam `design/` merupakan kontrak desain yang menjadi acuan penilaian kode dan tinjauan. Pengguna biasa tidak memerlukannya.

| Dokumen | Cakupan |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Tujuan, lapisan, alur permintaan, pola, tata letak direktori, standar dasar keamanan dan performa, pengujian. |
| [EDGE.md](../../3.x/design/EDGE.md) | Desain sinkronisasi edge firewall dan cara setiap driver berkomunikasi dengan penyedianya. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Apa yang dibangun di setiap fase, dan apa yang akan datang berikutnya. |
