# Honeypot

[Semua dokumentasi](README.md)

Pemindai mengekstrak endpoint API dari skrip suatu situs lalu mencobanya. Honeypot memberi mereka umpan untuk ditemukan: URL umpan yang tampak seperti endpoint pembayaran, pesanan, dan akun, disembunyikan di dalam JavaScript hasil build Anda, yang tidak akan pernah diminta oleh manusia. Halaman ini membahas apa yang terjadi ketika salah satunya diminta, permintaan yang ditolak tanpa pemblokiran, cara menyiapkan perangkap dengan plugin Vite, dan cara menjaganya tetap bekerja. Di luar Laravel, lihat [Tanpa Laravel](without-laravel.md).

![Honeypot: shieldon:honeypot generate menulis jalur umpan ke shieldon-honeypot.json; plugin Vite menyebarkan kode umpan ke seluruh chunk JavaScript hasil build; pemindai yang meminta umpan akan ditolak dan diblokir, sementara permintaan browser lintas situs ditolak dan dicatat tetapi tidak diblokir secara bawaan.](../../images/honeypot.svg)

## Apa yang dilakukan perangkap

Permintaan ke sebuah perangkap, dengan metode HTTP apa pun, ditolak dan alamatnya diblokir selama `honeypot.ban_seconds` (satu hari; `0` atau `null` berarti selamanya, yang juga mendorongnya ke [edge firewall](edge-firewalls.md); pemblokiran yang kedaluwarsa tetap berada di aplikasi). Peristiwa ini dicatat dengan alasan `honeypot`, dan memicu [peringatan](alerts.md) sebagai `honeypot_ban`. Durasi pemblokiran dapat diubah saat runtime pada kartu tahap ini di halaman [Komponen aturan](rule-components.md).

## Hit yang tidak memicu pemblokiran

Beberapa hit ditolak tanpa memicu pemblokiran, agar tidak ada yang bisa membalikkan honeypot untuk menjebak pengunjung Anda sendiri:

- Permintaan browser yang bukan berasal dari fetch skrip situs sendiri: hanya `Sec-Fetch-Site` bernilai `same-origin` (atau `none`), `Sec-Fetch-Dest` bernilai `empty`, `Sec-Fetch-Mode` bernilai `cors` (atau `same-origin`), dan tanpa `Sec-Purpose` yang diblokir. Tag `<img>` di situs lain yang mengarah ke perangkap, tautan ke sana, serta `<a ping>` atau `<link rel=prefetch>` dalam HTML yang diposting pengguna Anda tidak akan memblokir siapa pun. Permintaan tanpa salah satu header tersebut (pemindai, skrip, klien baris perintah) tetap diblokir, kecuali jika mengirimkan `Sec-Purpose` (prefetch atau prerender).

  Header tersebut adalah klaim dari klien: pemindai yang mengirim `Sec-Fetch-Site: cross-site` pada setiap permintaan akan lolos dari pemblokiran. Setiap permintaannya ke perangkap tetap ditolak dan dicatat, tetapi alamatnya tidak diblokir untuk bagian situs lainnya. Untuk tetap memblokirnya, aktifkan `honeypot.ban_cross_site` (opsi *Ban requests made for other sites* di panel, mati secara bawaan): permintaan yang menyatakan `Sec-Fetch-Site: cross-site` atau `same-site` kemudian akan tetap memicu pemblokiran apa pun nilai header lainnya. Konsekuensinya adalah serangan yang dicegah oleh setelan bawaan: halaman apa pun yang dibuka pengunjung Anda dapat menaruh perangkap di dalam `<img>` dan membuat mereka terblokir. Perangkap disembunyikan di skrip Anda, sehingga halaman tersebut harus membaca bundle Anda untuk menemukannya; lihat [Memblokir permintaan yang dibuat untuk situs lain](cross-site-bans.md).
- Alamat internal (loopback, privat, CGNAT). Di balik proxy yang tidak dipercayai oleh `TrustProxies`, semua klien tampak sebagai proxy; memblokirnya akan memblokir semua orang. Percayakan proxy Anda terlebih dahulu; `shieldon:doctor` memperingatkan jika semua alamat dipercayai, karena header `X-Forwarded-For` palsu dapat membuat alamat mana pun terblokir pada server yang bisa diakses tanpa melewati proxy.

## Penyiapan

1. Buat berkas perangkap dan commit bersama aplikasi:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Perintah ini menulis `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) berisi jalur seperti `/api/v2/payments/paypal/capture/8f3a1c` atau `/billing/invoices/2210984/pdf`. Jalur yang ditangani oleh rute aplikasi Anda, panel, maupun formulir tantangan tidak akan pernah dibuat. `shieldon.honeypot.count` dan `shieldon.honeypot.keywords` menyimpan nilai bawaannya.

2. Tambahkan plugin Vite, yang membaca berkas tersebut saat Anda melakukan build:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Plugin ini menyisipkan kode yang menyebut jalur perangkap (peta endpoint, tabel rute, helper permintaan) di awal, tengah, dan akhir chunk JavaScript pertama, tengah, dan terakhir, setelah minifikasi. Kode tersebut tidak pernah dipanggil: tidak menjalankan apa pun dan tidak mengirim permintaan apa pun. Source map tetap akurat; CSS dan berkas lain tidak disentuh, begitu pula bundle server (SSR). Daftarkan plugin ini sebelum plugin yang menghitung hash atau mendaftarkan berkas hasil build (subresource integrity, manifest precache PWA), agar mereka melihat kode finalnya. Plugin ini tidak melakukan apa pun pada `vite dev`, dan tidak memerlukan paket tambahan.

   | Opsi | Fungsi |
   |---|---|
   | `file` | Berkas perangkap, relatif terhadap direktori konfigurasi Vite (`shieldon-honeypot.json`). |
   | `base` | Jalur aplikasi yang disajikan dari subdirektori, seperti `'/shop'`, ditambahkan sebelum setiap perangkap. |
   | `positions` | Posisi kode di dalam chunk (`['start', 'middle', 'end']`). |
   | `chunks` | Filter untuk memilih chunk yang digunakan. |
   | `missing` | `'warn'` (bawaan), `'error'`, atau `'ignore'` ketika berkas perangkap tidak ada. |
   | `enabled` | `false` mematikan plugin. |

3. Deploy bersama berkas perangkapnya. Service provider merutekan setiap perangkap melalui firewall, sehingga perangkap tetap tertangkap meskipun middleware `shieldon` hanya berjalan di grup `web`. Jalankan `php artisan route:cache` di lingkungan produksi: tanpanya, setiap permintaan akan membaca berkas perangkap dan mendaftarkan rutenya (perintah doctor akan memperingatkan). Cache ulang rute setelah membuat berkas perangkap baru; di bawah Octane, mulai ulang worker-nya. Pada [beberapa server](several-servers.md), berkas ini dikirim bersama setiap deploy, seperti halnya kode aplikasi.

### Tanpa Vite

`php artisan shieldon:honeypot list --json` mencetak daftar jalur dalam format JSON agar proses build Anda dapat memasukkannya ke dalam skrip dengan cara Anda sendiri: sebagai string yang akan dianggap endpoint oleh pemindai mana pun yang membaca skrip tersebut. Berkasnya berupa JSON biasa, sehingga Anda juga dapat menyunting jalurnya secara manual (`shieldon:doctor` memberi tahu jika berkasnya tidak lagi bisa dibaca).

### Ziggy dan Wayfinder

Rute perangkap tidak memiliki nama, sehingga `@routes` milik Ziggy dan rute bernama milik Wayfinder tidak pernah mencantumkannya di halaman; rute tersebut ditandai dengan route default `_shieldon_trap`. Jika perkakas Anda mendaftar jalur setiap rute, kecualikan rute yang memiliki default tersebut. Wayfinder juga menghasilkan berkas aksi per controller, milik `HoneypotController` berisi jalur perangkap dengan nama yang mudah ditebak: jangan pernah mengimpornya (maupun barrel dari namespace `Shieldon`), atau hapus `resources/js/actions/Shieldon` setelah menjalankan `php artisan wayfinder:generate`.

## Mengelola perangkap

`shieldon:honeypot list` menampilkan daftar perangkap; `shieldon:honeypot check` gagal jika ada rute aplikasi yang sejak saat itu menangani salah satu jalurnya; `shieldon:doctor` melaporkan jumlah perangkap, atau bahwa honeypot belum disiapkan. Untuk merotasi perangkap, jalankan `generate --force`, bangun ulang front end, dan deploy keduanya bersamaan. Tahap ini membaca berkas perangkap baru atau yang disunting pada permintaan berikutnya, tetapi dengan rute yang di-cache, rute perangkap tetap memakai versi cache sampai Anda menjalankan `php artisan route:cache` lagi (mulai ulang juga worker Octane).

Laravel mencocokkan rute dengan memperhatikan huruf besar/kecil, sehingga `/API/V2/...` untuk perangkap `/api/v2/...` hanya mencapai firewall jika middleware `shieldon` berjalan di setiap permintaan; selain itu akan menghasilkan 404, seperti jalur tidak dikenal lainnya. Rute perangkap tetap terdaftar meskipun tahapnya nonaktif, dan menjawab dengan 404.

## Posisinya dalam urutan

`HoneypotRule` berada di `shieldon.stages` dan aktif secara bawaan; tanpa berkas perangkap, tahap ini tidak melakukan apa pun selain satu panggilan `stat()` per permintaan. Pertahankan di bawah aturan IP, aturan tersimpan, dan crawler tepercaya, seperti urutan bawaannya ([pengecekan urutan](rule-components.md) akan memperingatkan jika tidak): alamat yang diizinkan dan crawler tepercaya—yang merender skrip dan mungkin mengikuti URL yang ditemukannya—akan melewatinya.

Klien yang mengklaim user agent crawler namun gagal diverifikasi oleh tahap crawler tepercaya (kuota pencariannya habis, atau DNS gagal) diblokir paling lama 10 menit; jika tahap tersebut mati, berada di bawah honeypot, atau `deny_impostors` bernilai `false`, tidak ada yang memeriksa klaim tersebut dan klien diblokir seperti biasa. Pengunjung yang sudah berada dalam pemblokiran sementara akan menerima halaman tantangan pada jalur perangkap, sebagaimana di halaman mana pun: pemblokiran baru berlaku setelah pemblokiran sementara. Izinkan sistem pemantau dan pemindai keamanan milik Anda sendiri sebelum mengarahkannya ke situs.

## Lihat juga

- [Probe pemindai](scanner-probes.md): tahap lain yang memblokir berdasarkan URL yang tidak pernah diminta pengunjung.
- [Memblokir permintaan yang dibuat untuk situs lain](cross-site-bans.md).
- [Perintah Artisan](artisan.md): `shieldon:honeypot`.
