# Edge firewall

[Semua dokumentasi](README.md)

Shieldon menentukan siapa yang diblokir; edge firewall (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) dapat menjatuhkan klien tersebut sebelum mereka
mencapai server. Halaman ini membahas apa saja yang dikirim dan yang tidak
pernah dikirim, cara menyiapkannya di Laravel maupun di halaman Edge firewalls
pada panel, pengaturan serta batas masing-masing penyedia, dan cara membaca
alamat asli klien di balik edge. Di luar Laravel, lihat
[Tanpa Laravel](without-laravel.md); untuk desain sinkronisasinya, lihat
[EDGE.md](../../3.x/design/EDGE.md).

- [Yang dikirim](#yang-dikirim)
- [Yang tidak pernah dikirim](#yang-tidak-pernah-dikirim)
- [Cara kerja sinkronisasi](#cara-kerja-sinkronisasi)
- [Menyiapkannya](#menyiapkannya)
- [Halaman Edge firewalls](#halaman-edge-firewalls)
- [Penyedia](#penyedia)
- [IP klien sebenarnya di balik edge](#ip-klien-sebenarnya-di-balik-edge)

## Yang dikirim

- **Pemblokiran permanen dan pemblokiran manual**: setiap pemblokiran manual
  (dengan atau tanpa masa kedaluwarsa), pemblokiran sementara yang mengalami
  eskalasi menjadi permanen, dan pemblokiran permanen yang diminta oleh sebuah
  stage (milik [honeypot](honeypot.md), [pemeriksaan pemindai](scanner-probes.md)).
  Pemblokiran yang diminta oleh stage dengan masa kedaluwarsa tidak dikirim:
  hal itu akan membuat daftar edge sering berubah-ubah dan dapat mendorong
  pemblokiran manual melewati batas kapasitas.
- **Pemblokiran sementara tetap berada di aplikasi.** Firewall menantang
  pengunjung tersebut, dan menyelesaikan CAPTCHA akan mencabut pemblokiran, hal
  yang tidak pernah bisa dilakukan klien jika sudah dijatuhkan di edge.
- **Pemblokiran manual didahulukan, lalu yang terbaru, hingga batas kapasitas**
  (`SHIELDON_EDGE_MAX_ENTRIES`, 1.000), sehingga pemblokiran otomatis tidak
  pernah menggantikan pemblokiran manual. Pemblokiran lama di luar batas tetap
  berada di firewall aplikasi, yang masih tetap menolaknya. Pastikan batas
  kapasitas ini berada di bawah batas penyedia (lihat masing-masing
  [penyedia](#penyedia)).

## Yang tidak pernah dikirim

Sebuah entri tidak pernah dikirim jika berbagi alamat dengan:

- rentang tujuan khusus: ruang privat, loopback, link-local, CGNAT,
  dokumentasi, benchmarking, multicast, dan ruang cadangan;
- `shieldon.edge.never_block`: alamat dan rentang yang Anda cantumkan, seperti
  alamat server itu sendiri, load balancer-nya, dan jaringan kantor;
- daftar izin (allow list) IP yang sedang berlaku (dari pengaturan dan
  konfigurasi);
- crawler yang diverifikasi oleh `TrustedBotRule` (`edge.skip_trusted_bots`,
  aktif secara bawaan).

## Cara kerja sinkronisasi

Setiap proses membaca daftar milik penyedia, membandingkannya dengan daftar
pemblokiran yang seharusnya ada di sana, lalu menerapkan selisihnya, sehingga
pemblokiran yang dicabut atau kedaluwarsa keluar dari daftar, dan proses yang
gagal, gangguan pada penyedia, atau suntingan manual akan diperbaiki pada
proses berikutnya. Shieldon menghapus apa pun yang bukan ditaruh olehnya,
sehingga **berikan Shieldon daftar tersendiri**, yang diblokir oleh satu aturan
WAF. Penyedia yang sedang bermasalah tidak pernah memperlambat permintaan:
tidak ada bagian proses ini yang berjalan di jalur permintaan. Tidak perlu
cloud SDK.

## Menyiapkannya

Siapkan penyedia di [halaman Edge firewalls](#halaman-edge-firewalls) pada panel
(aktifkan penyedia, isi kolomnya, "Test connection", "Sync now"), atau sebutkan
penyedia beserta kredensialnya di `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Kunci untuk penyedia lain mengikuti pola yang sama (`SHIELDON_EDGE_AWS_*`,
`SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`) dan berkorespondensi satu
per satu dengan kolom di bawah [Penyedia](#penyedia):
`shieldon.edge.providers.aws.region` adalah `SHIELDON_EDGE_AWS_REGION`.
`config/shieldon.php` mencantumkan setiap kunci. Penyedia yang tidak dapat
dibangun akan disebutkan beserta kunci konfigurasi yang bermasalah
(`shieldon.edge.providers.cloudflare.list_id`), sedangkan penyedia lainnya
tetap disinkronkan. `never_block` menerima alamat IP dan rentang CIDR.

Periksa pengaturannya, lalu lihat apa yang akan diubah oleh sinkronisasi:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` memverifikasi kredensial dan izin tanpa mengubah apa pun; doctor juga
memeriksa apakah setiap penyedia yang tercantum dapat dibangun, pengecualian,
batas kapasitas, dry run, antrean, dan proses terakhir.

Kemudian jadwalkan sinkronisasi, sekali saja untuk seluruh server Anda:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` memerlukan store cache bawaan yang dipakai bersama oleh semua
server; lihat [Menjalankan di beberapa server](several-servers.md).

### Perintah sinkronisasi dan sinkronisasi antrean

- `php artisan shieldon:edge-sync [--dry-run]` menyelaraskan setiap penyedia yang
  tercantum, mencetak satu baris per penyedia (`+added -removed`, ditahan,
  dilewati, melebihi batas; `-v` mencantumkan perubahannya) dan keluar dengan
  kode 1 jika ada yang gagal.
- Dengan `edge.sync_on_change` (aktif secara bawaan), pemblokiran permanen,
  pencabutan pemblokiran permanen, pengizinan (allow), perubahan daftar izin di
  pengaturan (`rules.ip.allow`), eskalasi, atau pembersihan (prune) yang
  menghapus aturan akan memasukkan sinkronisasi ke antrean setelah `edge.delay`
  detik (10); lonjakan pemblokiran sekaligus hanya memasukkan satu job ke
  antrean. Job tidak pernah dicoba ulang: jadwal berkala yang akan
  menyelaraskannya. Antrean yang mati dilaporkan ke exception handler dan tidak
  pernah menggagalkan permintaan yang memicu pemblokiran. Jalankan worker
  antrean: pada koneksi `sync`, permintaan yang memblokir harus menunggu
  penyedia.
- Perintah dan job mengambil satu kunci cache (`edge.lock_store`, 30 menit),
  sehingga keduanya tidak pernah berjalan bersamaan (pada beberapa server,
  hanya jika `lock_store` adalah store yang dipakai bersama: redis, memcached,
  database, atau dynamodb; `shieldon:doctor` memberi peringatan untuk file dan
  array). Kunci yang sedang sibuk membuat perintah melewati proses (keluar 0)
  dan job menjadwalkan ulang job baru 30 detik kemudian (kecuali sudah ada
  pemblokiran yang menjadwalkan satu lagi sejak saat itu).
- `edge.dry_run` membuat setiap proses hanya melaporkan apa yang akan diubah,
  seperti `--dry-run`.
- Panggilan ke penyedia melewati HTTP client Laravel (sehingga `Http::fake()`
  bekerja dalam pengujian), tanpa mengikuti redirect, dalam batas waktu
  `edge.timeout` detik (10).
- Setiap proses dicatat (`shieldon_edge_syncs`, `shieldon_edge_entries`; dry
  run tidak dicatat). Dasbor panel menampilkan proses terakhir setiap penyedia,
  dan setiap pemblokiran permanen di halaman Rules menyatakan apakah ia berada
  di edge, sebagian, menunggu sinkronisasi berikutnya, atau ditahan agar tidak
  masuk beserta alasannya (pengecualian, atau penyedia tidak dapat menampungnya,
  seperti pemblokiran IPv6 tanpa set IPv6 di AWS). `GET {panel.path}/api/edge`
  mengembalikan data yang sama.

## Halaman Edge firewalls

![Halaman Edge firewalls: tab Overview dan masing-masing penyedia, tabel Sync status yang menampilkan Cloudflare dan AWS tersinkronisasi beserta tautan ke alamat yang ditahan, serta tabel Edge network ranges.](../../images/panel-edge.png)

Halaman **Edge firewalls** di panel (`edge:view` untuk melihatnya,
`settings:update` untuk menyimpannya) mengatur kunci yang sama tanpa deploy:
sakelar tiap penyedia (`edge.drivers`), `dry_run`, `sync_on_change`,
`skip_trusted_bots`, `max_entries`, `never_block`, dan setiap kolom milik tiap
penyedia (`edge.providers.<provider>.<field>`). `delay`, `timeout`,
`lock_store`, dan `queue` hanya dibaca dari konfigurasi. Aturan yang sama
seperti di halaman Settings berlaku di sini:

- Nilai yang disimpan di sana menggantikan nilai di `config/shieldon.php` dan
  `.env` mulai sinkronisasi berikutnya, tanpa deploy; "Use config value"
  melupakannya dan mengembalikan nilai konfigurasi. Setiap kolom menunjukkan
  dari mana nilainya berasal. Dengan `sync_on_change`, perubahan itu sendiri
  memasukkan sinkronisasi ke antrean.
- Mengaktifkan penyedia akan ditolak jika penyedia tidak dapat dibangun (kolom
  kurang atau salah format), dengan pesan di sebelah kolom terkait.
- Kredensial (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) bersifat
  hanya-tulis: hanya disimpan terenkripsi dengan `APP_KEY`, tidak pernah
  dikirim kembali ke browser, tidak pernah dicatat di log, dan tidak pernah
  muncul di pesan. Melihat apakah kredensial sudah disetel dan asalnya
  memerlukan `edge_credentials:view`; mengubahnya memerlukan
  `edge_credentials:update` dan
  [konfirmasi kata sandi](panel-accounts.md) yang masih baru. Halaman
  menyediakan opsi Enter atau Replace, Clear (tanpa kredensial, meskipun `.env`
  memilikinya), dan Use config value. Kunci Google harus berupa JSON-nya
  langsung (ditempel atau dimuat dari berkasnya); jalur menuju berkas kunci
  hanya dibaca dari `config/shieldon.php`, sehingga panel tidak dapat memaksa
  server membaca berkas.
- Setelah merotasi `APP_KEY`, kredensial yang tersimpan tidak dapat
  didekripsi kecuali kunci lama tercantum di `APP_PREVIOUS_KEYS`: penyedia
  tersebut akan melaporkan "stored encrypted with another key", dan
  `shieldon:doctor` menyebutkan pengaturan mana yang perlu dimasukkan ulang.
- **Test connection** (`edge:test`, 10 per menit) membangun penyedia dari
  pengaturan tersimpan, baik sedang aktif maupun tidak, lalu membaca daftarnya:
  jumlah entri yang ditahan, atau pesan aman dari penyedia. **Sync now**
  (`edge:sync`, 6 per menit) langsung memasukkan sinkronisasi ke antrean, sama
  seperti saat pemblokiran terjadi, sehingga `dry_run` dan kunci berlaku; pada
  koneksi `sync`, ia berjalan sebelum halaman mendapat respons.
- Preset trusted-proxy (`shieldon.trusted_proxies.preset`) ditampilkan secara
  hanya-baca: ia dibaca sekali per proses, dan edge yang keliru akan memberi
  setiap pengunjung alamat milik edge itu sendiri.

Setiap perubahan yang dibuat di halaman ini dicatat dalam
[log audit](admin-panel.md).

### Yang ditahan masing-masing penyedia

![Alamat yang diblokir Cloudflare: waktu sinkronisasi yang dicerminkan daftar tersebut, formulir untuk memblokir dan mengirim alamat, serta entri yang ditahan bertanda removed at next sync dengan tautan ke halaman Rules, ditambah tab untuk pemblokiran yang menunggu dan yang ditahan.](../../images/panel-edge-blocklist.png)

"View addresses" pada status sinkronisasi menampilkan, untuk setiap penyedia
yang diaktifkan, apa yang ditahannya setelah sinkronisasi terakhir. Data ini
dibaca dari sinkronisasi yang tercatat, dicari dan diberi paginasi di server,
tidak pernah diambil langsung dari penyedia, sehingga penyedia yang menahan
puluhan ribu entri tidak pernah dikirim sekaligus. Entri diurutkan menurut
teks alamatnya (tetap, sehingga halaman stabil, namun IPv4 dan IPv6 saling
bercampur); pencarian mencocokkan bagian alamat, dan alamat lengkap terlebih
dahulu ditulis dalam bentuk kanonis (`2001:0DB8::1` menemukan
`2001:db8::1/128`). Ada tiga tab:

- **Held**: entri yang ditahan penyedia setelah sinkronisasi yang waktunya
  ditampilkan halaman, masing-masing dengan pemblokiran permanen yang
  diwakilinya (alasan, sejak kapan, tautan ke halaman Rules) dan apa yang akan
  dilakukan sinkronisasi berikutnya terhadapnya: dipertahankan, atau "Removed
  at next sync" beserta alasannya (tidak ada lagi pemblokiran permanen, masuk
  pengecualian seperti `never_block`, atau melewati batas kapasitas).
- **Waiting**: pemblokiran permanen yang belum ditahan penyedia.
- **Kept off**: pemblokiran permanen yang dilewati sinkronisasi berikutnya,
  beserta pengecualiannya.

Pemblokiran permanen Anda tetap menjadi satu-satunya sumber dari apa yang
dikirim, sehingga perubahan yang dilakukan di sana mengubah daftar tersebut:

- **Add address** (`edge:create`) memblokir suatu alamat secara permanen, sama
  seperti halaman Rules. Aturan menyimpan alamat tunggal, sehingga rentang
  ditolak (tahan rentang agar tidak ke edge dengan `never_block`); alamat yang
  sudah memiliki aturan mengembalikan 409 agar diubah di halaman Rules.
- **Remove** (`edge:delete`), untuk satu entri atau pilihan hingga 100 entri,
  bertanya terlebih dahulu caranya: cabut pemblokiran (dan hitungan filter
  dimulai ulang, seperti di halaman Rules), atau pertahankan pemblokiran di
  situs dan tambahkan alamat tersebut ke `never_block`. Pengaturan runtime lalu
  menyimpan daftar yang sedang berlaku termasuk yang dari konfigurasi, sehingga
  perubahan selanjutnya terhadap `never_block` di `config/shieldon.php` baru
  berlaku setelah "Use config value"; dialognya memberi tahu hal ini.

Keduanya disimpan di basis data, diumumkan melalui event biasa (`IpBanned`,
`IpUnbanned`, `SettingsUpdated`), dicatat di log audit, dan memasukkan
sinkronisasi ke antrean bila `sync_on_change` aktif; sebelum sinkronisasi
berjalan, entri tampak sebagai waiting atau "Removed at next sync". Perubahan
ini dibatasi 30 per menit.

### Rentang jaringan edge

Kartu **Edge network ranges** menampilkan rentang yang dipercaya oleh setiap
[preset trusted-proxy](#ip-klien-sebenarnya-di-balik-edge), sebagaimana dibaca
setiap server (salinan di basis data, atau rentang bawaan Shieldon): apakah
preset tersebut sedang dipakai, dari mana asalnya (bawaan paket, diperbarui
pada tanggal tertentu, atau disunting administrator pada tanggal tertentu,
beserta URL sumbernya), berapa banyak rentang IPv4 dan IPv6, serta mengapa
salinan tersimpan tidak dapat dipakai jika memang tidak bisa. Daftar tiap edge
dapat dicari dan dipaginasi, memeriksa apakah suatu alamat ada di dalamnya,
dan menyunting salinan basis data tersebut:

- **Add ranges** (`edge:create`): selain batas lebar rentang yang diperbolehkan
  untuk daftar penyedia (tidak ada `0.0.0.0/0`, tidak ada yang lebih lebar dari
  yang dimiliki edge), rentang privat, loopback, dokumentasi, atau rentang
  tujuan khusus lainnya ditolak, karena tidak ada edge yang terhubung dari
  rentang tersebut dan mempercayainya memungkinkan siapa saja memalsukan IP
  kliennya sendiri. Load balancer milik Anda sendiri tempatnya di
  `shieldon.trusted_proxies.proxies`.
- **Remove** (`edge:delete`) meminta konfirmasi terlebih dahulu, dan minimal
  satu rentang harus tersisa.
- **Refresh** (`edge:update`, 6 per menit) mengambil daftar resmi yang
  dipublikasikan Cloudflare atau AWS (berkas Azure berpindah setiap minggu:
  gunakan `shieldon:edge-ranges azure --file`; Google tidak mempublikasikan
  daftar).
- **Reset** (`edge:update`) menghapus salinan tersebut sehingga rentang bawaan
  paket kembali berlaku; opsi ini ditawarkan kapan pun ada salinan tersimpan,
  termasuk salinan yang tidak dapat dibaca, sehingga salinan yang rusak dapat
  dibersihkan dari panel.

Suntingan diterapkan pada rentang yang sedang berlaku dan disimpan utuh,
ditandai dengan tanggalnya. Refresh mengganti daftar dengan milik penyedia
termasuk suntingan sebelumnya, dan halaman menyatakan hal tersebut. Setiap
perubahan ditulis ke basis data dan ke store cache pengaturan, sehingga setiap
server menggunakannya dalam satu menit tanpa deploy. Penambahan, penghapusan,
dan reset dibatasi 30 per menit.

## Penyedia

Nama penyedianya adalah `cloudflare`, `aws`, `google` (atau `gcp`), dan
`azure`. Setiap bagian menjelaskan penyiapan dengan izin paling minimal,
kolom-kolomnya, dan batas kapasitas agar `max_entries` tetap berada di
dalamnya. Cara masing-masing driver berkomunikasi dengan API penyedianya
dijelaskan di [EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Satu **daftar IP** tingkat akun, yang dipakai oleh satu **aturan kustom WAF** di
setiap zona yang harus menjatuhkan klien tersebut.

1. Buat daftar kustom bertipe IP di akun Anda (Manage Account > Configurations
   > Lists), misalnya `shieldon_bans`. Jangan gunakan untuk hal lain:
   sinkronisasi menghapus apa pun yang tidak ditaruh olehnya.
2. Tambahkan aturan kustom WAF ke zona, ekspresi `ip.src in $shieldon_bans`,
   aksi Block
   ([menggunakan daftar dalam ekspresi](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Buat token API dengan satu izin saja, **Account Filter Lists Edit**, untuk
   akun tersebut
   ([izin endpoint items](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Konfigurasikan `cloudflare_api_token`, `cloudflare_account_id`, dan
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; masing-masing 32 karakter
   heksadesimal untuk ID-nya; ID daftar ada di URL daftar pada dasbor, atau
   dari `GET /accounts/{account_id}/rules/lists`).

Batas ([daftar kustom](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[ketersediaan](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Daftar IP menerima alamat dan rentang IPv4 dari `/8` hingga `/32` serta
  alamat dan rentang IPv6 dari `/12` hingga `/128`; yang lebih lebar ditolak.
- Item daftar di seluruh daftar kustom: 10.000 pada paket Free, Pro, dan
  Business, 500.000 pada Enterprise; satu daftar kustom pada Free. Atur
  `max_entries` di bawah batas paket Anda dikurangi item yang ada di daftar
  lain.
- Maksimal 1.000.000 perubahan item, dan maksimal 30.000 permintaan API yang
  mengubah item, dalam 12 jam. Setiap batch adalah satu permintaan, jadi jaga
  ukuran batch tetap besar: dengan bawaan 1000 dan proses setiap lima menit,
  kedua batas tidak akan terdekati, tetapi ukuran batch 1 bisa menyentuh batas
  permintaan.
- Cloudflare tidak mendokumentasikan batas maksimum item per permintaan; ukuran
  batch (bawaan 1000, maksimal 10.000) adalah pilihan driver sendiri.

### AWS WAF

Dua **IP set**, satu `IPV4` dan satu `IPV6` (satu IP set hanya menampung satu
versi alamat), masing-masing dirujuk oleh pernyataan referensi IP set di dalam
aturan Block pada web ACL. Satu driver mengelola keduanya sehingga tidak ada
pemblokiran yang dilaporkan sebagai tidak didukung; jika hanya diberikan satu
set, pemblokiran versi lainnya akan dilewati sebagai `unsupported`.

1. Buat IP set di Region milik web ACL (untuk CloudFront, cakupan `CLOUDFRONT`
   di `us-east-1`), misalnya `shieldon-v4` (IPv4) dan `shieldon-v6` (IPv6),
   dalam keadaan kosong. Jangan gunakan untuk hal lain.
2. Tambahkan aturan ke web ACL: kecocokan "IP set" pada masing-masing set, aksi
   Block (atau satu aturan dengan pernyataan OR atas keduanya).
3. Buat identitas IAM untuk sinkronisasi dengan kebijakan ini saja (kedua ARN
   ada di halaman masing-masing IP set):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Dengan `aws_scope` `CLOUDFRONT`, set bersifat global, sehingga ARN-nya
   berbunyi `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([aksi, sumber daya, dan kunci kondisi AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Konfigurasikan `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` beserta `aws_ipv4_set_id`, `aws_ipv6_set_name` beserta
   `aws_ipv6_set_id`, dan `aws_scope` (`REGIONAL`, bawaan, atau `CLOUDFRONT`)
   (`SHIELDON_EDGE_AWS_*`). Dengan kredensial sementara, sertakan juga
   `aws_session_token`; kredensial ini kedaluwarsa, sehingga apa pun yang
   menjalankan sinkronisasi harus menyegarkannya.

Region komersial dan GovCloud (`us-gov-*`) didukung
([endpoint AWS WAF](https://docs.aws.amazon.com/general/latest/gr/waf.html));
Region Tiongkok (`cn-*`) dan terisolasi (`*-iso*-*`) ditolak sebagai galat
pengaturan `aws_region`. Alamat dikirim dalam notasi CIDR (`192.0.2.44/32`);
setiap rentang selain `/0` diterima.

Batas ([kuota AWS WAF](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10.000 alamat dalam notasi CIDR per IP set (tetap; driver menolak menulis
lebih dari itu, jadi jaga `max_entries` di dalam batas 10.000 per versi);
bawaannya 100 IP set per akun dan Region; satu panggilan per detik ke aksi
Update dan lima per detik ke aksi Get, per akun dan Region, yang dengan ukuran
batch 10.000 (bawaan sekaligus maksimum) membuat proses berjalan jauh di bawah
batas tersebut.

### Google Cloud Armor

Aturan kebijakan keamanan Cloud Armor hanya menampung sepuluh rentang
([kuota](https://docs.cloud.google.com/armor/quotas)), sehingga pemblokiran
dikirim ke **grup alamat (address groups)** Network Security yang dirujuk oleh
satu aturan deny. Satu grup bersifat IPv4 atau IPv6, ditetapkan saat pembuatan,
begitu pula kapasitasnya
([ikhtisar](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
sehingga driver mengelola dua grup, satu per versi (salah satunya boleh tidak
disertakan). Grup alamat memerlukan **Cloud Armor Enterprise** dan hanya
bekerja dengan kebijakan keamanan backend global. Driver masuk menggunakan
kunci akun layanan (service account), yang memerlukan ekstensi `openssl` PHP.

Penyiapan ([konfigurasi grup alamat](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Aktifkan Network Security API (`networksecurity.googleapis.com`).
2. Buat grupnya, misalnya:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Tambahkan aturan deny ke kebijakan keamanan backend, ekspresi
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Buat akun layanan beserta kunci JSON untuknya, lalu berikan peran kustom
   pada proyek tersebut dengan izin `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update`, dan
   `networksecurity.operations.get` saja (izin yang disebut pada referensi
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems),
   dan [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems),
   serta pembacaan operasi yang dimulainya). Peran bawaan Compute Network Admin
   juga bisa digunakan, tetapi memberikan izin yang jauh lebih luas.
5. Konfigurasikan `google_credentials` (JSON kunci itu sendiri, atau jalur berkas
   yang menyimpannya, yang hanya dapat dibaca oleh proses sinkronisasi),
   `google_ipv4_group` dan/atau `google_ipv6_group`, serta secara opsional
   `google_project_id` (bawaannya `project_id` milik kunci) dan
   `google_location` (`global`) (`SHIELDON_EDGE_GOOGLE_*`).

Batas ([kuota](https://docs.cloud.google.com/armor/quotas)): satu grup menampung
hingga kapasitas yang ditetapkan saat pembuatannya, maksimal 150.000 rentang
IPv4 atau 50.000 rentang IPv6; satu panggilan mengubah maksimal 50.000 rentang
IPv4 atau 20.000 rentang IPv6, sehingga ukuran batch (bawaan 1000) maksimal
20.000. Kapasitas seluruh grup bercakupan proyek juga dihitung terhadap kuota
per proyek dan per organisasi, dengan satu rentang IPv6 dihitung tiga kali.
Jaga `max_entries` di dalam kapasitas grup; jika melebihi, Google menolak
perubahan tersebut dan hasilnya akan melaporkannya.

### Azure WAF

Aturan kustom dengan kondisi `IPMatch` di dalam kebijakan WAF **Front Door**
atau **Application Gateway**. Driver mengelola aturan bernama `{prefix}1`,
`{prefix}2`, ... (`ShieldonBans1`, ... secara bawaan) dengan prioritas mulai
dari `azure_first_priority` ke atas (bawaannya 90 hingga 99), dan membiarkan
setiap aturan serta pengaturan kebijakan lain sebagaimana dibacanya. Satu
aturan menampung maksimal 600 rentang, sehingga pemblokiran dipecah ke beberapa
aturan sesuai kebutuhan, hingga `azure_max_rules` (bawaannya 10).

1. Buat (atau pilih) kebijakan WAF yang terhubung dengan endpoint Front Door
   atau Application Gateway. Biarkan prioritas `azure_first_priority` hingga
   `azure_first_priority + azure_max_rules - 1` tetap kosong: sinkronisasi
   menolak berjalan jika ada aturan lain yang memakai salah satunya.
2. Daftarkan aplikasi di Entra ID, buat client secret untuknya, dan berikan
   service principal-nya—khusus pada kebijakan tersebut—peran kustom dengan:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     dan `/write`;
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     dan `/write`
   ([izin jaringan](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Konfigurasikan `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, bawaan, atau `application_gateway`),
   serta secara opsional `azure_rule_prefix`, `azure_first_priority`,
   `azure_max_rules`, `azure_values_per_rule`, `azure_match_variable`, dan
   `azure_ipv6` (di bawah) (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php`
   mencantumkan yang dibaca dari `.env`).

Alamat yang dibandingkan oleh aturan:

- Front Door memiliki `SocketAddr`, alamat yang terhubung ke Front Door, dan
  `RemoteAddr`, alamat klien asli, biasanya dari `X-Forwarded-For`, yang dapat
  ditulis oleh klien
  ([aturan pembatasan IP](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` adalah peer TCP, yang diteruskan oleh Front Door sebagai
  `X-Azure-SocketIP` dan ditambahkan sebagai entri paling kanan di
  `X-Forwarded-For`; `RemoteAddr` cocok dengan `X-Azure-ClientIP`, yang oleh
  Microsoft disebut "can be arbitrarily overwritten by a user"
  ([header HTTP Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  Secara bawaan driver menggunakan `SocketAddr`, yang tidak dapat diubah oleh
  klien yang diblokir. `azure_match_variable` harus selaras dengan header
  tempat Shieldon membaca IP klien: dengan `SocketAddr`, baca
  `X-Azure-SocketIP` (atau entri paling kanan di `X-Forwarded-For`), jangan
  pernah `X-Azure-ClientIP`, jika tidak Shieldon akan memblokir alamat yang
  ditulis klien sementara aturan edge membandingkan alamat lain
  (`X-Forwarded-For` palsu bahkan bisa membuat alamat orang lain terblokir).
  Preset trusted-proxy `azure` membaca `X-Azure-SocketIP`. Gunakan
  `RemoteAddr` hanya bila ada proxy tepercaya di depan Front Door dan Shieldon
  membaca alamat yang diteruskannya.
- Aturan Application Gateway membandingkan `RemoteAddr`, alamat koneksi, dan
  `IPMatch`-nya hanya menerima IPv4
  ([aturan kustom](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  pemblokiran IPv6 dilewati sebagai `unsupported`.
- Referensi Front Door tidak menyebutkan apakah `IPMatch` menerima IPv6,
  sehingga pemblokiran IPv6 di sana juga dilewati kecuali `azure_ipv6` disetel;
  uji terlebih dahulu pada kebijakan Anda sebelum mengaktifkannya, karena
  penulisan yang ditolak juga menghentikan pemblokiran IPv4.

Batas ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 aturan kustom per kebijakan pada keduanya, berbagi dengan aturan milik Anda
sendiri; 600 rentang IP per aturan kustom (Front Door classic) atau per kondisi
kecocokan (Front Door Standard dan Premium); 540 rentang IP per kondisi
kecocokan di Application Gateway, 600 dengan CRS 3.2 atau DRS.
`azure_values_per_rule` bawaannya adalah 600 di Front Door dan 540 di
Application Gateway (maksimal 600), dan prioritas Application Gateway berjalan
dari 1 hingga 100. Driver menolak menulis lebih dari
`azure_max_rules × azure_values_per_rule` entri (bawaannya 6.000 atau 5.400);
jaga `max_entries` di dalamnya.

## IP klien sebenarnya di balik edge

Di balik edge, koneksi datang dari edge: setiap pemblokiran akan jatuh pada
alamat milik edge. Atur `SHIELDON_TRUSTED_PROXY_PRESET`
(`shieldon.trusted_proxies.preset`) ke edge tersebut, maka Shieldon membaca
klien dari header milik edge hanya bila koneksi datang dari rentang resmi
milik edge (atau proxy yang tercantum di `shieldon.trusted_proxies.proxies`),
dengan menelusuri `X-Forwarded-For` dari kanan. Satu preset dalam satu waktu:
tiap edge mengirim header yang berbeda.

| Preset | Header | Rentang yang dipercaya | Sumber |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Rentang IP Cloudflare | [Header HTTP](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [API daftar IP](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | Server CloudFront yang menghadap origin (`CLOUDFRONT_ORIGIN_FACING`) | [Perilaku origin kustom](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [sintaks ip-ranges.json](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (atau `gcp`) | `X-Forwarded-For`, dikurangi alamat load balancer itu sendiri | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | Tag layanan `AzureFrontDoor.Backend` | [Header Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [keamanan origin](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [unduhan tag layanan](https://www.microsoft.com/download/details.aspx?id=56519) |

- Load balancer Google menambahkan `client, load-balancer` ke
  `X-Forwarded-For`, sehingga preset melewati satu entri setelah setiap hop dari
  rentang Google, dan hanya saat itu; reverse proxy milik Anda sendiri di
  depan PHP tidak menggeser alamat klien.
- `X-Azure-SocketIP` adalah alamat yang dibandingkan aturan `SocketAddr` milik
  Front Door; `X-Azure-ClientIP` yang bisa ditulis klien tidak pernah dibaca.
- AWS Application Load Balancer tidak memiliki rentang yang dipublikasikan:
  tambahkan subnet-nya ke `proxies`. Di balik CloudFront dan ALB sekaligus,
  preset mempercayai keduanya.
- Rentang tersebut disertakan bersama Shieldon, lengkap dengan tanggal
  publikasinya. `php artisan shieldon:edge-ranges [preset]` mengambil daftar
  milik Cloudflare dan AWS (atau membaca berkas tag layanan Azure dengan
  `--file`, karena Microsoft mempublikasikannya di balik halaman unduhan) lalu
  menyimpannya di basis data (satu baris pada tabel `shieldon_files`), yang
  kemudian mengungguli data bawaan paket. Setiap server membaca satu salinan
  yang sama tersebut, jadi jalankan pada satu server saja, mingguan. Sebuah
  permintaan membaca salinan itu dari store cache pengaturan (dari tabel jika
  cache meleset, lalu sekali per `cache_ttl`), dan refresh langsung
  menulisnya ke cache; worker yang berjalan lama menyimpannya di memori selama
  satu menit. Tidak ada yang diambil saat ada permintaan. Google hanya
  mendokumentasikan rentangnya dalam teks biasa, sehingga nilainya berubah
  mengikuti rilis Shieldon.
- `shieldon:doctor` memberi peringatan jika rentang yang digunakan berumur
  lebih dari 90 hari atau salinan yang tersimpan tidak dapat dibaca atau
  dipakai. Panel menampilkan salinan yang sama dan dapat menyuntingnya
  ([Rentang jaringan edge](#rentang-jaringan-edge)); refresh berikutnya akan
  menimpa suntingan tersebut.

Bagian ini hanya mencakup `Visitor` milik Shieldon sendiri. `TrustProxies`
milik Laravel dan `Request::ip()` dibiarkan apa adanya, jadi konfigurasikan juga
keduanya untuk bagian aplikasi lainnya (untuk Cloudflare, percayai rentangnya
dan baca `CF-Connecting-IP`, atau gunakan paket yang melakukannya). Jika ada
load balancer di antara edge dan PHP, lihat
[Menjalankan di beberapa server](several-servers.md).

## Lihat juga

- [fail2ban](fail2ban.md): pemblokiran pada satu server yang diakses langsung,
  tanpa edge.
- [EDGE.md](../../3.x/design/EDGE.md): desain sinkronisasi, untuk kontributor.
- [Perintah Artisan](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
