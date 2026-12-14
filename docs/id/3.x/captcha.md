# Driver CAPTCHA

[Semua dokumentasi](README.md)

Pengunjung yang ditantang akan melihat halaman berisi CAPTCHA.
Menyelesaikannya akan mencabut pemblokiran sementara mereka dan mengulang
hitungan filter dari awal, sehingga permintaan berikutnya dapat lewat. Halaman
ini membandingkan driver yang tersedia, menjelaskan cara driver yang di-host
sendiri menyimpan tokennya, serta membahas proof of work dan teka-teki slider
secara rinci: apa yang dibuktikan masing-masing, apa yang tidak dapat
dihentikannya, dan berapa biayanya.

## Memilih driver

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) menentukan apa yang harus
diselesaikan pengunjung yang ditantang; halaman Settings di panel dapat
mengubahnya saat runtime. Setelah mengganti (terutama ke `slider`, yang kunci,
direktori cache, dan view-nya perlu diperiksa), jalankan
`php artisan shieldon:doctor` sekali.

| Driver | Yang dilakukan pengunjung | Pihak ketiga |
|---|---|---|
| `image` (bawaan) | Mengetik karakter dari gambar yang digambar dengan GD. | Tidak ada. |
| `pow` | Tidak ada: browser bekerja sejenak lalu mengirimkan formulirnya sendiri. | Tidak ada. |
| `slider` | Menyeret potongan puzzle ke celah pada gambar yang digambar dengan GD (atau menggunakan tombol panah). | Tidak ada. |
| `recaptcha`, `recaptcha_v3` | Mencentang kotak centang Google, atau tidak melakukan apa-apa (v3 memberi skor di latar belakang). | Google. |
| `turnstile` | Biasanya tidak ada; Cloudflare yang memutuskan. | Cloudflare. |

- Driver `image` dan `slider` memerlukan ekstensi GD (`ext-gd`); tanpanya
  pengunjung pertama yang ditantang akan mendapat halaman galat.
- `recaptcha` dan `recaptcha_v3` membaca `RECAPTCHA_SITE_KEY` dan
  `RECAPTCHA_SECRET_KEY`; `turnstile` membaca `TURNSTILE_SITE_KEY` dan
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 detik) adalah batas waktu
  Shieldon menunggu jawaban dari layanan tersebut.
- Pada `recaptcha_v3`, pengunjung yang mendapat skor di bawah `min_score` (0.5)
  tidak memiliki puzzle cadangan dan akan terus melihat pesan gagal pemeriksaan
  ("the check failed") hingga masa blokir berakhir, jadi jangan mengandalkannya
  sendirian untuk halaman yang wajib bisa diakses orang.
- Skrip milik penyedia harus diizinkan oleh Content-Security-Policy Anda;
  halaman Shieldon menggunakan nonce dari `Vite::useCspNonce()` jika tersedia.

Untuk menambahkan driver milik Anda sendiri, lihat
[Memperluas Shieldon](extending.md).

## Rute tantangan

Formulir dikirim ke `captcha.route.path` (`shieldon/challenge`) dan
mengembalikan pengunjung ke halaman yang mereka minta. Rute ini berjalan di luar
grup middleware `web`: ia tidak memerlukan sesi maupun token CSRF, dan
middleware yang mengatur locale dari sesi atau pengguna tidak berjalan untuknya,
sehingga halaman yang ditampilkan setelah jawaban salah menggunakan locale
bawaan aplikasi.

`captcha.route.middleware` (`throttle:10,1`, 10 per menit) mencegah klien
membanjiri penyedia dengan permintaan verifikasi melalui rute ini, dan menjadi
penahan bagi pemecah otomatis berbasis skrip.

## Token yang di-host sendiri

Ketiga driver yang di-host sendiri tidak menyimpan sesi: formulir membawa token
yang terikat ke IP pengunjung, berlaku untuk satu kali percobaan, dan ditandai
terpakai di penyimpanan penghitung (counter store). Token ini ditandatangani
dengan `SHIELDON_CAPTCHA_SECRET` jika disetel, atau dengan kunci yang
diturunkan dari `APP_KEY`. Pada beberapa server, masing-masing server harus
memiliki kunci yang sama dan penyimpanan penghitung yang sama; lihat
[Menjalankan di beberapa server](several-servers.md).

## Proof of work

Proof of work (`pow`) bekerja dengan prinsip yang mirip dengan
[ALTCHA](https://altcha.org/): halaman mempublikasikan hash SHA-256 dari
sebuah salt acak dan angka rahasia, lalu skrip di browser mencoba berbagai
angka sampai menemukannya, kemudian mengirimkan formulir; server memeriksa
jawabannya dengan satu kali hash. Skrip disematkan langsung di dalam halaman,
termasuk pada halaman HTTP; tidak ada berkas eksternal, cookie, atau pelacakan.

- Yang dibuktikannya adalah bahwa klien menjalankan JavaScript; membakar CPU
  bukanlah tujuannya. Pemecah otomatis berbasis skrip (pencarian yang sama
  dalam kode native) hanya butuh beberapa milidetik per token, dan
  menyelesaikannya akan mencabut tantangan serta mengulang hitungan filter,
  sehingga klien semacam itu hanya tertahan oleh throttle rute tantangan
  (`captcha.route.middleware`, 10 per menit); eskalasi juga tidak menangkapnya.
  Untuk menghentikan scraper, perketat throttle tersebut atau gunakan `image`,
  `turnstile`, atau `recaptcha`.
- `max_number` mengatur tingkat kesulitannya, yaitu jumlah angka maksimum yang
  dicoba browser (1.000 hingga 10.000.000). Kasus terburuk pada nilai bawaan
  250.000: sekitar 0,3 detik di Chrome desktop (terukur), 1 hingga 1,5 detik di
  ponsel kelas menengah, dan sekitar 3 detik di ponsel kelas bawah yang lama
  (estimasi); rata-ratanya adalah separuh dari waktu tersebut. Menggandakan
  `max_number` akan menggandakan semua waktu tersebut.
- Jika memakai Content-Security-Policy, halaman harus meneruskan nonce-nya
  (`Vite::useCspNonce()`; `FormOptions` tanpa Laravel) atau skrip akan
  diblokir. CAPTCHA gambar tidak memerlukan skrip. Sebelum skrip berjalan,
  baris status memberi tahu apa yang harus dilakukan jika tidak berjalan:
  aktifkan JavaScript, atau hubungi pengelola situs jika pengaturannya
  memblokir pemeriksaan.
- Setelah percobaan gagal, halaman menunggu pengunjung menekan tombol alih-alih
  mengirim formulir sendiri. Di tab latar belakang skrip tetap bekerja, dalam
  potongan waktu yang lebih panjang.

## Teka-teki slider

Teka-teki slider (`slider`) mengikuti interaksi
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD memotong
celah berbentuk potongan puzzle dari sebuah gambar, dan pengunjung menyeret
potongan tersebut ke celahnya dengan mouse, jari, atau pena, atau menggerakkannya
dengan tombol panah (Shift untuk sepuluh piksel, Home dan End) lalu menekan
Enter atau tombol kirim. Melepaskan tarikan akan mengunci pegangan, menyatakan
jawaban sedang dikirim, lalu mengirimkan formulir sesaat kemudian; tidak ada
tanda lulus sebelum server memeriksanya. Setelah percobaan gagal, formulir
menunggu tombol ditekan, dan potongan tetap bisa digerakkan.

### Yang tidak dihentikan oleh slider

Keunggulannya dibanding `image` hanyalah kemudahan penggunaan di layar sentuh,
tidak lebih. Pahami dengan jelas apa yang tidak dapat dihentikannya:

- **Tebakan buta.** Skrip yang sama sekali tidak melihat gambar dan langsung
  mengirimkan sembarang nilai x dalam jangkauan akan berhasil pada
  (2 × tolerance + 1) / jumlah posisi percobaannya: sekitar 5% pada nilai
  bawaan (terukur: 5,4% dari 4.000 percobaan). Driver menolak pengaturan di atas
  6%. Setiap keberhasilan mencabut tantangan dan mengulang hitungan dari awal.
- **Menemukan celah.** Celah terlihat jelas pada gambar. Bayangan celah berubah
  di setiap render, yang menggagalkan perbandingan kelipatan tetap; namun
  normalized template matching (satu panggilan OpenCV), deteksi tepi, atau
  model visi masih dapat menemukannya. Umpan yang lebih samar dengan bentuk lain
  mungkin dipotong di sebelah kanannya (tidak pernah di sebelah kirinya, tempat
  pengunjung yang menyeret dari awal akan menemuinya lebih dulu): ini membuat
  manusia memperhatikan bentuknya dan tidak menambah perlindungan terhadap
  mesin, karena celah tergelap atau celah paling kiri tetaplah yang asli.
- **Seretan palsu.** Pemeriksaan seretan (minimal 300 ms, `min_duration`; jejak
  pointer yang bukan garis lurus dengan kecepatan konstan) dibuat oleh browser
  pengunjung, dan jawaban lewat keyboard tidak memiliki jejak sama sekali,
  sehingga bot dapat mengirim data apa saja yang lolos pemeriksaan. Pemeriksaan
  ini hanya menaikkan biaya pembuatan skrip, tidak lebih.

### Batas kesalahan

Yang menahan skrip adalah throttle rute tantangan (`captcha.route.middleware`,
10 per menit) dan **batas kesalahan (miss limit)**: setelah `max_misses` jawaban
salah (3), klien—yang dihitung sebagaimana filter menghitungnya (satu alamat
IPv4, atau jaringan IPv6 sepanjang `ipv6_prefix` bit)—harus menunggu hingga
`miss_window` detik (600) dan formulirnya menampilkan berapa menit lagi. Setiap
jawaban langsung memakai jatah percobaannya saat tiba, sebelum diperiksa,
sehingga jawaban yang dikirim serentak juga dihitung. Skrip penebak buta hanya
lolos sekitar satu kali dalam enam jendela waktu (terukur: 15,8% dari 3.000
jendela sepuluh menit). Hanya jawaban dengan token asli yang dihitung, sehingga
tidak ada yang bisa mengunci alamat lain. Untuk scraper, gunakan `turnstile`
atau `recaptcha`.

Biaya dari batas kesalahan: **semua orang di balik satu alamat dianggap satu
klien.** Pengunjung di balik NAT operator (CGNAT), di kantor, atau pada `/64`
sekolah berbagi kuota tersebut; ketika salah satu dari mereka salah tiga kali,
setiap pengunjung di sana yang ditantang harus menunggu hingga sepuluh menit.
Opsi pengaturannya: naikkan `max_misses`, perpendek `miss_window`, atur
`max_misses` ke `0` untuk mematikan batas ini (skrip buta lalu lolos sekitar
5,4% dari percobaannya, hanya ditahan oleh throttle rute), atau pilih driver
lain untuk situs yang banyak pengunjungnya berada di balik alamat bersama.

### Memeriksa jawaban

Hanya x yang dirahasiakan, dan nilainya tidak pernah meninggalkan server: token
membawa HMAC dari nilai tersebut, lalu server memeriksa nilai x yang dikirim
beserta piksel dalam rentang `tolerance` (4, dari 1 hingga 10), maksimal 9 HMAC.
Satu jawaban per token, benar atau salah.

### Ukuran, gambar, dan biaya

Gambar berukuran `width` kali `height` (320 kali 160; 200 hingga 640 kali 100
hingga 400 piksel) dan potongannya `piece_size` (50; 30 hingga 80). Setiap
`form()` menggambar dua gambar, disematkan inline sebagai URI `data:`. Terukur
pada kontainer uji kami (PHP 8.4, tanpa ekstensi coverage): sekitar 3,6 ms CPU
dibandingkan 1,0 ms untuk `image`, dengan ukuran halaman sekitar 30 KB (gambar
PNG 256 warna sekitar 9 KB, potongan sekitar 2,5 KB, dalam base64).

`backgrounds` menerima gambar milik Anda sendiri (jalur absolut ke berkas JPEG,
PNG, GIF, atau WebP maksimal 12 megapiksel; sekitar dua kali ukuran teka-teki
sudah sangat cukup), dipotong agar pas dan dikirim sebagai JPEG jika GD
mendukungnya. Penggunaan pertama gambar besar akan mendekodenya (PNG 12 MP: 95
hingga 145 ms dan 83 MB); salinan yang diperkecil menjadi dua kali ukuran
teka-teki disimpan di dalam proses dan di `cache_path`
(`storage/framework/cache/shieldon`; `null` menyimpannya di dalam proses saja),
dan setelahnya setiap halaman hanya memakan sekitar 6 ms pada proses yang sama
dan 17 ms (5 MB) pada proses baru.

### Direktori cache

- Hanya halaman yang disajikan yang menulis salinan: direktori dibuat oleh
  permintaan pertama, dengan mode bawaan dikurangi umask sebagaimana cache
  berkas Laravel membuat direktorinya, dan setiap salinan hanya dapat dibaca
  oleh pemiliknya. Perintah Artisan tidak pernah menulis di sana, sehingga
  perintah yang dijalankan sebagai root atau pengguna deploy tidak
  meninggalkan berkas yang tidak bisa dipakai oleh pengguna web server; worker
  Octane menyimpan salinannya di dalam proses. Pengguna web server harus dapat
  menulis ke direktori tersebut.
- Salinan hanya dipakai jika dimiliki oleh pengguna proses yang membaca dan
  memiliki ukuran yang telah disesuaikan; versi baru gambar, atau ukuran
  teka-teki baru, akan menimpa salinan lama berkas tersebut. Salinan gambar
  yang tidak lagi Anda gunakan akan tetap ada: kosongkan `cache_path` setelah
  mengubah `backgrounds`.
- Perintah doctor memberi tahu atas nama pengguna mana ia memeriksa direktori
  tersebut. Halaman System di panel (`GET /system`) berjalan sebagai pengguna
  web server dan memberi peringatan jika pengguna tersebut tidak dapat menulis
  ke direktori atau bukan pemiliknya. `php artisan shieldon:doctor`, saat
  dijalankan sebagai pengguna deploy atau root, hanya mencatat pemilik dan mode
  direktori, karena direktori yang dibuat oleh web server bukan miliknya;
  periksa di panel, atau jalankan sebagai pengguna web server
  (`sudo -u www-data php artisan shieldon:doctor`). Keduanya memperingatkan jika
  direktori tidak ada dan tidak dapat dibuat, serta jika tata letak atau view
  tantangan yang dipublikasikan melewatkan style milik slider.

### Style dan aksesibilitas

- Gambar ikut mengecil mengikuti halaman; skrip mengonversi piksel layar ke
  piksel gambar. Style-nya berada di tata letak tantangan Shieldon, yang
  mengambilnya dari driver mana pun yang mengimplementasikan `HasStyles`;
  halaman milik Anda sendiri memerlukan `$captcha->styles()` di dalam tag
  `<style>`-nya. Tata letak yang dipublikasikan harus mempertahankan
  `@stack('styles')`; lihat [Konfigurasi](configuration.md). Seperti pada `pow`,
  CSP memerlukan nonce, dan baris status memberi tahu apa yang harus dilakukan
  jika skrip diblokir.
- Aksesibilitas: pegangan berupa `role="slider"` dengan nilainya, petunjuk
  keyboard-nya dibacakan saat menerima fokus, dan setiap pergerakan keyboard
  mengaktifkan tombol formulir. Pengunjung yang tidak dapat melihat gambar tidak
  bisa menyelesaikannya: pertahankan tautan kontak di halaman tantangan
  (`pages.contact_url`), atau sediakan driver lain.

## Lihat juga

- [Cara kerja](how-it-works.md): pemblokiran sementara yang dicabut oleh
  CAPTCHA.
- [Tanpa Laravel](without-laravel.md): membangun driver dengan PHP biasa.
- [Memperluas Shieldon](extending.md): membuat driver milik Anda sendiri.
