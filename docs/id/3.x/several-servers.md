# Menjalankan di beberapa server

[Semua dokumentasi](README.md)

Shieldon berjalan sama baiknya pada satu server maupun beberapa server aplikasi,
VM, atau kontainer di balik load balancer, asalkan semuanya berbagi state di
bawah ini. Halaman ini mencantumkan state mana disimpan di mana, apa yang wajib
dibagi bersama, apa yang rusak jika tidak demikian, serta cara menjalankan
worker antrean, penjadwal, dan trusted proxy di beberapa server.

Satu server tidak memerlukan hal-hal ini: pengaturan bawaan sudah bekerja di
sana, dan `php artisan shieldon:doctor` hanya memberi peringatan (tidak pernah
gagal) mengenai hal yang akan rusak begitu server kedua bergabung.

## Ringkasan singkat

Di balik load balancer, setiap server wajib berbagi satu basis data, satu store
cache dengan kunci atomik (`redis`, `memcached`, `database`, atau `dynamodb`)
untuk penghitung, cache pengaturan, dan kunci sinkronisasi edge, serta
`APP_KEY` yang sama. Jika tidak, setiap server menghitung sendiri-sendiri dan
klien yang menyebar permintaannya ke beberapa server dapat lolos di bawah
batas. Jalankan perintah terjadwal dengan `->onOneServer()`.

Pengaturan, urutan pipeline, dan komponen yang dibuat di panel di-cache di
`settings.cache_store` dan diperbarui saat berubah: dengan store yang dipakai
bersama oleh setiap server, permintaan berikutnya langsung melihat perubahan
tersebut; dengan cache per server (`file`, `array`), atau selama rolling deploy
masih menjalankan kode lama, sebuah server dapat tertinggal hingga satu
`settings.cache_ttl`.

## Lokasi penyimpanan setiap state

| State | Lokasi (Laravel) | Dibagi melalui |
|---|---|---|
| Aturan (pemblokiran, izin, pemblokiran sementara beserta percobaan eskalasinya) | basis data, `shieldon_rules` | basis data |
| Log | basis data, `shieldon_logs` (ditulis oleh job antrean) | basis data |
| Pengaturan yang disunting di panel, urutan pipeline, dan sakelar | basis data, `shieldon_settings`, di-cache di `shieldon.settings.cache_store` | basis data; store cache agar perubahan langsung menjangkau setiap server |
| Komponen yang dibuat di panel | basis data, `shieldon_components`, di-cache seperti pengaturan | basis data; store cache |
| Akun panel, log audit, kunci API, permintaan yang menunggu persetujuan | basis data, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | basis data |
| Logo panel, rentang edge yang diperbarui | basis data, `shieldon_files` (rentang di-cache seperti pengaturan) | basis data |
| State sinkronisasi edge (proses terakhir, entri yang ditahan) | basis data, `shieldon_edge_syncs`, `shieldon_edge_entries` | basis data |
| Penghitung filter (frekuensi, cookie, referer, multi-sesi), pemeriksaan pemindai sebelum blokir, pool batas sesi, token CAPTCHA terpakai, batas salah slider, kuota lookup crawler tepercaya, pembatas peringatan | store cache `shieldon.counters.cache_store` (`CounterStore`) | store cache |
| Jawaban DNS untuk aturan crawler tepercaya dan rDNS | store cache `shieldon.dns.cache_store` | tidak perlu: cache per server hanya melakukan lookup ulang |
| Kunci sinkronisasi edge | store cache `shieldon.edge.lock_store` | store cache |
| Kunci di sekitar perubahan pipeline dan permintaan persetujuan | store cache `shieldon.settings.cache_store` | store cache |
| ID sesi (filter multi-sesi dan batas sesi menghitung berdasarkannya) | cookie sesi pengunjung, terenkripsi dengan `APP_KEY`; hitungannya ada di counter store | `APP_KEY` yang sama di setiap server (driver sesi apa pun) |
| Token CAPTCHA | formulir pengunjung, ditandatangani dengan `APP_KEY` (atau `SHIELDON_CAPTCHA_SECRET`) | kunci yang sama di setiap server |
| Salinan latar belakang slider yang diperkecil | `shieldon.captcha.drivers.slider.cache_path`, di disk masing-masing server | tidak perlu: tiap server mendekode gambar sekali |
| Berkas jebakan honeypot | `shieldon.honeypot.file`, di-commit bersama aplikasi; rutenya di route cache | deploy: tiap server mendapat berkas yang sama, dan menjalankan `route:cache` bersamanya |

[Halaman System](admin-panel.md) pada panel menampilkan baris-baris pertama
tabel ini untuk instalasi yang sedang berjalan, di bawah "Where data is kept":
store cache penghitung dan pengaturan beserta driver-nya, koneksi basis data
dan tabel aturan, log, dan pengaturan, atau kelas yang diikat sebagai pengganti
store bawaan Shieldon, serta apakah setiap server berbagi masing-masingnya
(`file` ditandai "one server only", `array` "counts nothing").
[REST API](api.md) menyajikannya sebagai `storage` pada `GET /system`.

CAPTCHA gambar, proof of work, dan slider tidak menyimpan apa pun di sesi:
tokennya ditandatangani untuk IP pengunjung dan ditandai terpakai di counter
store, sehingga token yang diterbitkan satu server hanya diterima oleh server
lain jika setiap server memiliki `APP_KEY` yang sama (atau `secret` milik
driver di bawah `shieldon.captcha.drivers`) dan counter store yang sama. Batas
kesalahan slider beserta tokennya juga disimpan di counter store, sehingga
bekerja lintas server yang berbagi store tersebut. reCAPTCHA dan Turnstile
diverifikasi langsung ke penyedianya.

Menggambar CAPTCHA memakan CPU pada setiap halaman tantangan, terukur di
kontainer uji (PHP 8.4, tanpa ekstensi coverage): sekitar 1,0 ms untuk CAPTCHA
gambar, sekitar 3,6 ms untuk slider (dua gambar, halaman sekitar 30 KB), dan
nol untuk proof of work yang bebannya berada di browser. Latar belakang slider
milik situs didekode sekali per server (PNG 12 MP memakan 95 hingga 145 ms dan
83 MB), lalu salinan yang diperkecil dibaca dari `slider.cache_path`
(`storage/framework/cache/shieldon`, di disk masing-masing server). Lihat
[Driver CAPTCHA](captcha.md).

## Apa yang wajib dibagi bersama

- **Satu basis data** untuk setiap server (koneksi bawaan, atau
  `SHIELDON_DB_CONNECTION`). Jalankan migrasi satu kali saja.
- **Satu store cache dengan kunci atomik** untuk penghitung, cache pengaturan,
  dan kunci sinkronisasi edge: `redis`, `memcached`, atau `database` (serta
  `dynamodb`). [Atomic locks](https://laravel.com/docs/12.x/cache#atomic-locks)
  milik Laravel dan `onOneServer()` memerlukan setiap server berbicara dengan
  server cache pusat yang sama. Arahkan `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store`, dan `shieldon.edge.lock_store` ke sana, atau
  biarkan null dan jadikan ia store bawaan (`CACHE_STORE`).
- **`APP_KEY` yang sama** (dan `SHIELDON_CAPTCHA_SECRET` bila disetel) di
  setiap server. Filter sesi (`MultiSessionFilter`, `SessionLimitFilter`)
  menghitung berdasarkan ID sesi di cookie pengunjung, bukan isi sesinya, dan
  Laravel mempertahankan ID yang sah dari cookie di server mana pun yang
  mendekripsinya, bahkan ketika driver sesi server tersebut tidak memiliki data
  untuk ID itu. Jadi filter ini memerlukan counter store bersama dan satu
  `APP_KEY`, bukan driver sesi bersama atau sticky session; aplikasi Anda
  mungkin tetap membutuhkan driver sesi bersama untuk datanya sendiri. Kunci
  yang sama juga mendekripsi kredensial edge yang tersimpan di panel.

## Apa yang rusak jika tidak demikian

- **Penghitung di store `file` (atau `array`).** Setiap server menghitung
  sendiri-sendiri. Penyerang yang menyebar permintaan ke N server mengirim N
  kali batas sebelum filter terpicu; token CAPTCHA yang sudah dipakai di satu
  server diterima lagi di server lain, dan tiap server menghabiskan kuota
  lookup crawler tepercayanya sendiri. `array` lebih buruk lagi: ia lupa
  setelah setiap permintaan, sehingga tidak ada yang terpicu bahkan di satu
  server.
- **Pengaturan di-cache di store `file`.** Perubahan di panel ditulis ke cache
  server yang menanganinya; server lain mempertahankan pengaturan lama hingga
  entrinya kedaluwarsa (`shieldon.settings.cache_ttl`, bawaannya satu jam).
  Atur `cache_ttl` ke 0 untuk membaca tabel pada setiap permintaan sebagai
  gantinya, atau bagi bersama store tersebut. Penguncian di sekitar perubahan
  pipeline dan permintaan persetujuan hanya berlaku di satu server.
- **Kunci edge di store `file` atau `array`.** Dua server (atau, dengan
  `array`, dua proses) dapat melakukan sinkronisasi secara bersamaan.
  Sinkronisasi tetap akan selaras pada akhirnya, tetapi beberapa penyedia
  menolak perubahan bersamaan (Cloudflare hanya mengizinkan satu operasi massal
  dalam satu waktu; AWS WAF dan Azure memeriksa lock token).
- **`APP_KEY` berbeda di setiap server.** Server yang tidak dapat mendekripsi
  cookie sesi memulai sesi baru, yang oleh filter multi-sesi dihitung sebagai
  sesi lain dan oleh batas sesi sebagai kursi lain: pengunjung asli akan
  ditantang atau dimasukkan antrean. Token CAPTCHA yang ditandatangani di satu
  server ditolak di server lain.

`php artisan shieldon:doctor` memperingatkan tentang setiap store di atas; ia
tidak dapat memeriksa apakah setiap server memiliki `APP_KEY` yang sama.

## Worker antrean

Log, notifikasi, dan sinkronisasi edge setelah pemblokiran adalah job antrean.
Jalankan worker di sebanyak mungkin server sesuai kebutuhan, semuanya pada
koneksi antrean yang sama (`redis`, `database`, `sqs`, ...): setiap job
berjalan sekali, pada worker mana pun yang mengambilnya. `SendAlertSummaries`
dan `SyncEdgeFirewall` mengklaim pekerjaannya di counter store dan lock store
bersama, sehingga dua worker tidak pernah mengirim ringkasan yang sama atau
melakukan sinkronisasi bersamaan. Pada koneksi `sync`, pekerjaan berjalan selama
permintaan pada server yang menerimanya.

## Penjadwalan

Jalankan penjadwal Laravel (`php artisan schedule:run` setiap menit) di setiap
server, atau di satu server saja. Dengan beberapa server, tandai tugas yang
bekerja pada basis data bersama atau penyedia agar hanya berjalan sekali per
klaster.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
memerlukan store cache bawaan berupa `database`, `memcached`, `dynamodb`, atau
`redis` yang dipakai bersama oleh setiap server (atau `Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` juga mengambil kunci edge itu sendiri, sehingga proses
  kedua yang telanjur berjalan akan melewatinya (keluar 0); `onOneServer()`
  mencegahnya berjalan sama sekali.
- `shieldon:edge-ranges` menyimpan rentang tersebut di basis data (tabel
  `shieldon_files`), tempat setiap server membaca salinan yang sama, sehingga
  cukup satu server yang memperbaruinya. Setiap server langsung melihat
  pembaruan jika store cache pengaturan dipakai bersama, atau saat salinan
  cache-nya kedaluwarsa (`cache_ttl`); worker yang berjalan lama (Octane)
  membaca ulang cache maksimal sekali per menit. Hanya `--path`, yang menulis
  berkas untuk PHP biasa, yang bersifat per server: jalankan itu di setiap
  server, atau taruh direktorinya di penyimpanan bersama.

## Trusted proxy di balik load balancer dan edge

Alamat klien harus tetap utuh melewati setiap hop:

- **Hanya load balancer.** Konfigurasikan `TrustProxies` Laravel dengan alamat
  atau subnet load balancer; Shieldon membaca `Request::ip()`.
- **Edge (Cloudflare, CloudFront, Google, Azure Front Door) di depan load
  balancer.** Atur `SHIELDON_TRUSTED_PROXY_PRESET` ke edge tersebut dan
  cantumkan subnet load balancer di `shieldon.trusted_proxies.proxies`:
  Shieldon lalu mempercayai rentang edge serta load balancer Anda, dan
  menelusuri `X-Forwarded-For` dari kanan melewati keduanya. Lihat
  [Edge firewall](edge-firewalls.md).
- Konfigurasikan `TrustProxies` untuk sisa aplikasi juga, dan buat server hanya
  dapat dijangkau melalui load balancer, jika tidak klien dapat terhubung
  langsung dan menaruh alamat apa pun sesukanya di header.
- Cantumkan alamat server, load balancer, dan NAT gateway di
  `shieldon.edge.never_block` serta daftar izin IP, sehingga tidak pernah
  dikirim ke edge maupun diblokir.

## Tanpa Laravel

Aturan yang sama berlaku untuk situs PHP biasa:

- Simpan aturan, log, pengaturan, dan state sinkronisasi edge dalam satu basis
  data melalui store PDO (`PdoRuleRepository`, `PdoLogRepository`,
  `PdoSettingsRepository`, `PdoEdgeStateRepository`).
- Simpan penghitung di store yang dipakai bersama oleh setiap server:
  `PdoCounterStore` pada basis data yang sama (atomik), atau
  `SimpleCacheCounterStore` pada cache PSR-16 bersama seperti Redis
  (baca-lalu-tulis, sehingga permintaan bersamaan dapat kehilangan satu
  hitungan). Cache per server (APCu, berkas) menghitung terpisah di tiap server,
  seperti di atas.
- Berikan rahasia yang sama kepada `ImageCaptcha`, `ProofOfWorkCaptcha`, atau
  `SliderCaptcha` di setiap server.
- Jalankan `EdgeSync` dan `PruneExpired` dari cron pada satu server, atau
  pegang kunci milik Anda sendiri di sekitarnya.
- `EdgeRanges::load($edge, $directory)` membaca berkas dari disk lokal:
  perbarui di setiap server (`EdgeRanges::write()`), atau simpan direktorinya
  di penyimpanan bersama. `EdgeRanges::toArray()` dan `fromArray()`
  memungkinkan Anda menyimpan rentang yang diperbarui di store milik Anda
  sendiri sebagai gantinya.

## Lihat juga

- [Instalasi](installation.md).
- [Tanpa Laravel](without-laravel.md).
