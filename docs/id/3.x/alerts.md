# Peringatan

[Semua dokumentasi](README.md)

Shieldon memberi tahu Anda ketika memblokir suatu alamat: melalui email, Slack,
Discord, atau Telegram, tanpa paket tambahan. Halaman ini membahas cara mengatur
rute peringatan, mengujinya, memilih event, perlindungan terhadap banjir pesan,
serta mengirim peringatan melalui saluran lain. Di luar Laravel, lihat
[Tanpa Laravel](without-laravel.md).

## Mengatur rute

Atur rute yang Anda inginkan di `.env` dan biarkan yang lain kosong:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` memetakan setiap saluran ke rutenya: `mail`
menerima satu alamat atau daftar alamat. Tidak ada yang dikirim selama belum
ada rute yang disetel.

Lalu kirim peringatan uji coba ke setiap rute:

```bash
php artisan shieldon:alert-test
```

Perintah ini langsung mengirim tanpa antrean, dan melaporkan untuk setiap rute
apakah peringatan berhasil keluar atau mengapa gagal: apa jawaban layanan
tersebut ("Telegram answered with HTTP 400: Bad Request: chat not found") atau
pengaturan mana yang formatnya keliru. `shieldon:doctor` juga memeriksa rute
tersebut tanpa mengirim pesan.

## Event

`notifications.events` mencantumkan event yang memicu pengiriman peringatan:

| Event | Kapan |
|---|---|
| `ban_escalated` | Pemblokiran sementara berubah menjadi permanen ([eskalasi](how-it-works.md)). |
| `temporary_ban` | Pengunjung yang ditantang diblokir sementara; sering terjadi pada situs yang ramai. |
| `manual_ban` | Administrator memblokir suatu alamat. |
| `honeypot_ban` | Klien meminta [URL umpan](honeypot.md) lalu diblokir. |
| `probe_ban` | Klien terus memeriksa [jalur yang dicoba pemindai](scanner-probes.md) lalu diblokir; sering terjadi di situs publik mana pun. |
| `stage_ban` | [Stage milik Anda sendiri](extending.md) menolak pengunjung dan meminta pemblokiran. |
| `approval_requested` | Operasi tulis dari kunci API menunggu persetujuan seseorang; lihat [Agen AI dan MCP](mcp.md). |

Nilai bawaannya adalah `ban_escalated` dan `approval_requested`. Halaman
Settings di panel admin dapat mengubah daftar tersebut. `approval_requested`
adalah event khusus integrasi Laravel (Core tidak memiliki fitur persetujuan):
service provider menambahkannya ke pilihan pengaturan apa pun `SettingsSchema`
yang diikat, sehingga halaman Settings dan `GET {panel}/api/settings`
menampilkannya bersama pilihan lainnya.

## Cara peringatan dikirim

- **Melalui antrean.** Peringatan dikirim sebagai notifikasi antrean, sehingga
  permintaan yang diblokir tidak pernah menunggu server email atau webhook.
  Worker antrean mengirimnya, dan pengiriman yang gagal membuat job-nya gagal,
  yang kemudian dicoba ulang sesuai `--tries` milik worker.
  `notifications.queue` memilih koneksi dan antrean, dan webhook menunggu
  jawaban hingga `notifications.timeout` (5) detik.
- **Perlindungan banjir pesan.** Satu peringatan per jenis untuk setiap jendela
  waktu, bawaannya 10 menit (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, dalam detik;
  `null` atau `0` mengirim semua peringatan). Pemblokiran setelahnya dihitung,
  dan setelah jendela berakhir, satu ringkasan menyebutkan jumlahnya ("Shop: 37
  more temporary bans during this period"). Ringkasan dikirim oleh job tertunda
  atau oleh pemblokiran berikutnya dari jenis yang sama, mana saja yang terjadi
  lebih dulu. Pada koneksi antrean `sync` tidak ada job tertunda: ringkasan
  menunggu pemblokiran berikutnya dari jenis itu, dan dibuang jika tidak ada
  yang datang dalam `lookback` (enam jendela, bawaannya satu jam). Hitungan
  tersimpan di cache store penghitung (`shieldon.counters`), sehingga setiap
  worker dan server yang berbagi store tersebut juga berbagi batas ini. Jendela
  mengikuti jam (10:00, 10:10, ...), bukan waktu pemblokiran pertama; mengubah
  durasi jendela akan membuang ringkasan yang masih menunggu. Di SQS, yang hanya
  bisa menunda job paling lama 15 menit, jaga jendela tetap sependek itu.
  `approval_requested` tidak dibatasi karena masing-masing menunggu keputusan.
- **Rahasia.** URL webhook dan token bot tetap berada di `.env`. Notifikasi
  yang masuk antrean hanya membawa penunjuk ke konfigurasi, sehingga rahasia
  tersebut tidak pernah masuk ke tabel `jobs` atau `failed_jobs`, dan tidak
  pernah muncul di galat, log, atau keluaran perintah.
- **Bahasa pesan.** Pesan memakai `shieldon.notifications.locale`, atau locale
  aplikasi saat ini (tersedia bahasa Inggris, Mandarin Tradisional, Mandarin
  Sederhana, dan Jepang; publikasikan dengan `--tag=shieldon-lang` untuk
  mengubahnya). Setel `locale` jika ada middleware yang mengganti locale per
  pengunjung. Semua pesan berupa teks biasa di semua saluran.

## Telegram

Buat bot dengan @BotFather, tambahkan ke grup atau saluran (atau mulai chat
dengannya), lalu gunakan ID numerik chat tersebut (`-100...` untuk grup dan
saluran) atau `@name` saluran publik. `SHIELDON_NOTIFY_TELEGRAM_API_BASE`
mengarah ke server Bot API Anda sendiri. Telegram tidak dapat mencegah pesan
memicu ping, sehingga `@username` di dalam nama aplikasi Anda akan memberi
notifikasi ke anggota tersebut; Discord tidak memicu ping kepada siapa pun.

## Saluran lainnya

Setel `notifications.notification` ke subkelas dari
`Shieldon\Laravel\Notifications\FirewallAlert` dengan metode `to<Channel>()`
milik Anda dan tambahkan rutenya ke `notifications.routes`. Untuk mengubah
isi yang dikirim ke Slack, Discord, dan Telegram, override `toAlert()`.

Untuk kebutuhan lainnya, setiap pemblokiran mengirim event yang bisa Anda
dengarkan; lihat [Perintah Artisan dan facade](artisan.md) serta contoh
[fail2ban](fail2ban.md).

## Lihat juga

- [Konfigurasi](configuration.md).
- [Menjalankan di beberapa server](several-servers.md): worker antrean dan
  penyimpanan penghitung bersama.
