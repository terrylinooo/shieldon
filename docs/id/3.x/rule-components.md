# Komponen aturan

[Semua dokumentasi](README.md)

Halaman **Rule components** pada panel mengatur urutan tahap inspeksi, mengaktifkan dan menonaktifkannya, menyimpan opsinya, dan membangun komponen baru tanpa kode. Halaman ini membahas asal urutan tahap, pengecekan urutan yang menilai setiap perubahan, bagaimana perubahan dari beberapa orang dijaga agar tidak saling menimpa, komponen yang Anda bangun di panel, dan uji coba (*dry run*) untuk menguji permintaan terhadap alur inspeksi. Untuk tahap-tahapnya sendiri, lihat [Cara kerja](how-it-works.md).

## Halaman komponen aturan

![Halaman Rule components: setiap tahap inspeksi tampil sebagai kartu sesuai urutan berjalannya, lengkap dengan apa yang diputuskan, biayanya pada satu permintaan, opsinya, sakelar, serta tombol naik dan turun.](../../images/panel-components.png)

Halaman ini (`components:view`) mencantumkan setiap tahap dalam alur inspeksi sebagai kartu, sesuai urutan berjalannya: apa yang diputuskan dan biayanya pada satu permintaan (diperiksa di memori, satu pencarian basis data, penulisan penghitung, atau pencarian DNS), opsinya (pengaturan yang dulunya berada di halaman Settings, disimpan dari kartu dengan `settings:update`), sebuah sakelar, serta tombol naik dan turun. Pembaca layar (*screen reader*) membacakan setiap perpindahan ("Request frequency moved to position 3 of 12"). Setiap perubahan berlaku mulai permintaan berikutnya dan dicatat di [log audit](admin-panel.md).

Empat izin mengatur halaman ini:

| Izin | Yang diperbolehkan |
|---|---|
| `components:view` | Melihat halaman, memeriksa urutan, dan menguji permintaan. |
| `components:create` | Membuat komponen. |
| `components:update` | Mengubah komponen, menyimpan urutan dan sakelar, serta mengembalikan alur inspeksi ke konfigurasi. |
| `components:delete` | Menghapus komponen. |

![Tab About pada halaman Rule components: cara kerja alur inspeksi, dan pengecekan urutan di sisi server yang melaporkan tidak ada yang perlu diperbaiki.](../../images/panel-components-about.png)

Tab **About** pada halaman ini menjelaskan cara kerja urutan dan mencantumkan temuan [pengecekan urutan](#pengecekan-urutan) pada urutan yang sedang disunting; tab tersebut menampilkan titik penanda jika ada galat atau peringatan.

## Dari mana urutan berasal

`shieldon.stages` tetap menjadi nilai bawaan, dan halaman ini hanya menyimpan apa yang Anda ubah di atasnya, ke dalam tiga pengaturan yang hanya diubah oleh halaman ini (endpoint Settings menolaknya):

- `pipeline.order`: urutan tahap, disimpan hanya jika sudah berbeda dari bawaan.
- `pipeline.enabled` dan `pipeline.disabled`: tahap yang dinyalakan atau dimatikan relatif terhadap bawaannya. Tahap yang tidak pernah Anda ubah sakelarnya tetap mengikuti konfigurasi.

Ketiganya digabungkan dengan konfigurasi pada setiap permintaan:

- Jika belum ada yang disimpan, tahap yang dikonfigurasi berjalan sesuai urutannya. Tahap milik Shieldon yang tidak tercantum di `shieldon.stages` tetap ditampilkan dalam keadaan nonaktif setelah tahap bawaan sebelumnya pada urutan standar; komponen yang dibuat di panel muncul sebelum filter pertama, dalam keadaan nonaktif.
- Urutan yang sudah disimpan tetap dipertahankan. Tahap yang ditambahkan setelahnya (class yang ditambahkan ke `shieldon.stages`, komponen baru) ditempatkan setelah tahap sebelumnya dalam urutan standar; tahap yang sudah hilang dikeluarkan dan dilaporkan oleh `shieldon:doctor` serta halaman ini sampai urutan disimpan ulang.
- Tahap di dalam `pipeline.disabled` berstatus nonaktif, tahap di `pipeline.enabled` berstatus aktif, dan tahap lainnya aktif apabila tercantum di `shieldon.stages`. Jadi menambahkan class ke `shieldon.stages`, atau menghapusnya, tetap berfungsi meskipun halaman sudah menyimpan suatu urutan, kecuali tahap tersebut pernah diubah sakelarnya di halaman ini.

Tahap yang dimatikan tidak pernah dibangun, sehingga konstruktornya tidak memakan biaya apa pun dan opsi yang rusak di dalamnya tidak dapat merusak permintaan.

### Kembali ke konfigurasi

Halaman ini menandai setiap sakelar yang diatur di sana ("Set here"). **Back to the configuration** (`components:update`, diaudit; API-nya adalah `DELETE /shieldon/api/components/pipeline`) menghapus ketiga pengaturan tersebut. Dialog konfirmasinya menyebutkan berapa banyak komponen buatan panel yang ikut dimatikan (sebuah komponen nonaktif kecuali dinyalakan di halaman tersebut), dan dinilai seperti sebuah urutan: reset yang membiarkan aturan tersimpan mati sementara pemblokiran aktif akan meminta kata sandi lagi.

`php artisan shieldon:pipeline --reset` melakukan hal yang sama dari server: perintah ini mencantumkan tahap yang dimatikan serta temuan pengecekan urutan setelahnya, lalu meminta konfirmasi; tanpa terminal (seperti skrip deploy) diperlukan `--force`. Perintah ini juga dicatat di log audit. Menjalankan `shieldon:pipeline` saja akan mencetak urutan yang sedang berlaku dan tahap mana yang diubah di halaman; begitu pula `shieldon:doctor` dan [halaman Sistem](admin-panel.md).

## Pengecekan urutan

Setiap urutan dinilai di server sebelum disimpan (begitu pula setiap perubahan pada komponen yang sedang aktif), dan halaman menampilkan temuannya selagi Anda menyunting. Urutan yang memiliki galat akan ditolak (422, beserta temuannya). Hanya tahap yang mendeklarasikan karakteristiknya ([`DescribedStage`](extending.md)) yang dinilai.

Sebagian aturan berlaku untuk tahap apa pun, berdasarkan apa yang dinyatakannya:

| Temuan | Jenis | Alasan |
|---|---|---|
| Tahap yang dapat mengizinkan berjalan di bawah sebuah filter | galat untuk tahap milik Shieldon, peringatan untuk komponen atau tahap aplikasi | Pengunjung yang diloloskannya sudah terhitung, dan bisa jadi sudah ditantang, terlebih dahulu. Sebuah komponen mungkin memang sengaja begitu (menghitung semua orang, lalu meloloskan API melewati pemeriksaan cookie). |
| Tahap yang menolak atau memberi tantangan (bukan filter, dan tidak dapat mengizinkan) berjalan di bawah sebuah filter | peringatan | Permintaan dihitung terlebih dahulu, dan filter mungkin menantang atau memblokirnya lebih dulu. |
| Pencarian DNS yang tidak dapat mengizinkan berjalan sebelum tahap lebih murah yang menolak | peringatan | Permintaan yang seharusnya langsung ditolak oleh tahap murah terlanjur memakan biaya pencarian DNS. |
| Semua tahap nonaktif | peringatan | Semua permintaan diloloskan. |

Aturan lain menjaga ekspektasi administrator terhadap tahap milik Shieldon sendiri, berdasarkan id-nya:

| Temuan | Jenis | Alasan |
|---|---|---|
| Aturan tersimpan (`rule_list`) berjalan di bawah tahap yang memblokir (bukan filter), selain aturan IP dan tahap yang dapat mengizinkan (baris berikutnya) | galat | Alamat yang diizinkan di halaman Rules masih bisa diblokir. |
| Tahap yang dapat mengizinkan, selain aturan IP, berjalan di atas aturan tersimpan | galat untuk crawler tepercaya, peringatan untuk komponen atau tahap aplikasi | Siapa pun yang diloloskannya melewati pemblokiran manual dan pemblokiran sementara. |
| Aturan IP (`ip`) berjalan di bawah tahap yang memblokir, selain aturan tersimpan | galat | Daftar izinnya tidak lagi menang. |
| Aturan tersimpan berjalan di atas aturan IP | peringatan | Pemblokiran mengalahkan daftar izin IP. |
| Komponen atau tahap aplikasi yang dapat mengizinkan berjalan di atas aturan IP | peringatan | Siapa pun yang diloloskannya melewati daftar tolak IP. |
| Tahap yang memblokir (bukan filter) dan tidak dapat mengizinkan, selain aturan IP, aturan tersimpan, dan tahap yang meminta pemblokiran, berjalan di atas crawler tepercaya | peringatan | Mesin pencari asli yang cocok dengan aturan itu diblokir sebelum sempat diverifikasi. |
| Tahap yang meminta pemblokiran (honeypot, probe pemindai) berjalan di atas tahap yang dapat mengizinkan, selain aturan IP dan aturan tersimpan | peringatan | Siapa pun yang seharusnya diloloskan tahap tersebut, seperti crawler tepercaya, justru diblokir. |
| Batas online berjalan tanpa filter frekuensi di atasnya | peringatan | Bot yang membuang cookie mengambil satu kursi pada setiap permintaan. |
| Aturan tersimpan nonaktif sementara pemblokiran sementara aktif | peringatan | Pemblokiran disimpan tetapi tidak ada yang menindaklanjutinya. |

Oleh karena itu, pertahankan [honeypot](honeypot.md) dan [probe pemindai](scanner-probes.md) di bawah aturan IP, aturan tersimpan, dan crawler tepercaya, sebagaimana urutan bawaannya.

### Perubahan yang melonggarkan firewall

Perubahan yang memunculkan temuan pelonggaran firewall akan meminta kata sandi lagi seperti perubahan sensitif lainnya (423 sampai diberikan): semua tahap dimatikan, aturan tersimpan dimatikan sementara pemblokiran sementara aktif, atau komponen maupun tahap aplikasi yang dapat mengizinkan diletakkan di atas aturan tersimpan atau aturan IP (siapa pun yang diloloskannya, melalui header atau user agent yang bisa dikirim siapa saja, akan melewati pemblokiran atau daftar tolak IP). Hal ini berlaku untuk menyimpan urutan, mengubah komponen yang aktif (putusan tolak diubah menjadi izinkan), serta reset. Ini menggunakan [jendela konfirmasi](panel-accounts.md) standar: dalam 15 menit setelah memasukkan kata sandi tidak ada permintaan ulang, dan kartu temuan tetap menyebutkan apa yang dilonggarkan oleh perubahan tersebut.

## Menyimpan secara bersamaan

Perubahan pada urutan dan komponen dilakukan satu per satu di bawah kunci cache (*cache lock*, `settings.cache_store`), dan setiap perubahan dinilai terhadap kondisi di dalam kunci tersebut, sehingga dua orang yang menyimpan bersamaan tidak dapat bersama-sama menghasilkan konfigurasi yang tidak akan diloloskan oleh pengecekan; pihak yang menunggu terlalu lama menerima 409 dan mencoba lagi. Kekuatan kunci bergantung pada penyimpanannya: penyimpanan tanpa kunci, atau driver `null` maupun `array`, tidak mengunci apa pun di antara dua permintaan, sedangkan `file` atau `apc` hanya mengunci pada satu server (`shieldon:doctor` memperingatkannya begitu komponen digunakan).

Halaman juga mengirimkan balik versi alur inspeksi yang dimuatnya (`version` pada `GET /shieldon/api/components`, berupa hash dari ketiga pengaturan dan komponen tersimpan) saat menyimpan, mereset, atau mengubah komponen: jika orang lain mengubah alur sejak saat itu, server menjawab 409, halaman memuat ulang alur terbaru, menyesuaikan suntingan Anda di atasnya, lalu Anda menyimpan lagi. Skrip yang memanggil API panel dapat mengabaikan `version` dan menimpa dengan perubahan terakhir.

`Shieldon::updateSettings()` dan `shieldon:migrate-config` menulis pengaturan secara langsung, tanpa pengecekan urutan dan tanpa kunci. `updateSettings()` juga menerima kunci `pipeline.*`, sehingga urutan yang ditulis lewat cara ini tidak dinilai; `migrate-config` tidak pernah menulisnya (perintah ini hanya memberi tahu class mana yang perlu ditambahkan ke `shieldon.stages`). Serahkan pengaturan urutan pada halaman panel dan `shieldon:pipeline`.

## Komponen yang dibuat di panel

Dengan izin `components:create`, bangun komponen tanpa kode: sebuah nama, tujuannya, satu hingga 20 kondisi, dan apakah permintaan harus memenuhi semua atau salah satu kondisi, lalu izinkan, tolak, atau beri tantangan. Sebuah kondisi membaca jalur, metode, header (dikirim, sama dengan, mengandung), user agent (mengandung, sama dengan), atau alamat (dalam rentang IPv4 atau IPv6), dan dapat dinegasikan.

### Cara jalur dicocokkan

- Jalur permintaan dibaca dengan dua cara, keduanya didekode satu kali: seperti cara router Laravel mencocokkannya (tanda `/` di akhir dipangkas, lalu didekode, sehingga `//` di awal, `.`, `..`, dan `/` yang di-encode tetap ada), dan jalur yang sudah di-resolve (*resolved*), dengan segmen tersebut diringkas. Jadi `/%61dmin` dan `/admin/` keduanya menjadi `/admin`, sedangkan `/x/../admin`, `//admin`, dan `/admin%2F` merupakan rute lain bagi router (rute *catch-all* menjawabnya) dan menjadi `/admin` saat di-resolve. Router lain mungkin membaca jalur secara berbeda; karena putusan izin memerlukan kedua pembacaan cocok, pendekatan ini memilih sisi yang aman. "Starts with" tidak pernah menganggap segmen kosong berada di bawah jalur tersebut, sehingga `/webhooks//x` tidak berada di bawah `/webhooks`.
- Komponen yang menolak atau memberi tantangan dianggap cocok apabila kondisinya terpenuhi pada salah satu dari kedua pembacaan, sehingga `/x/../admin` tetap diblokir oleh penolakan terhadap `/admin`; komponen yang mengizinkan hanya cocok jika kondisinya terpenuhi pada kedua pembacaan, sehingga `/x/../webhooks` atau `/webhooks/../admin` tidak bisa meminjam izin yang ditulis untuk `/webhooks`. Kondisi jalur yang dinegasikan mengikuti aturan yang sama: penolakan terhadap "POST dan bukan `/api`" tetap memblokir `POST /login/../api`.
- Jalur pada kondisi ditulis dalam bentuk ter-resolve (formulir menolak escape `%`, `//`, `.`, `..`, dan `/` di akhir).
- "Is" membandingkan keseluruhan jalur; "starts with" berhenti pada batas segmen, sehingga `/webhooks` cocok dengan `/webhooks` dan `/webhooks/github`, tetapi bukan `/webhooksevil`; karakter `*` pada pola mewakili deretan karakter apa pun, termasuk `/`.
- Metode `GET` juga cocok dengan `HEAD`, yang dirutekan sama oleh Laravel.

Tidak ada regular expression, sehingga kondisi tidak dapat dibuat lambat; sebuah pola maksimal memuat 8 tanda `*` dan dicocokkan paling buruk dalam waktu O(n·m) (panjang jalur dikali panjang pola, keduanya dibatasi).

### Menggunakan komponen

Permintaan yang diblokir komponen dicatat dengan alasan `custom_rule` beserta nama komponennya. Komponen baru berstatus nonaktif saat pertama dibuat: uji sebuah permintaan terlebih dahulu, lalu nyalakan dan simpan urutannya.

Komponen disimpan di tabel `shieldon_components` (maksimal 100) dan di-cache bersama pengaturan (`settings.cache_store`, `settings.cache_ttl`); setiap server membangun komponen satu kali per versi tabel, dan hanya komponen yang dinyalakan yang dibaca, sehingga situs yang tidak memakainya tidak menanggung beban apa pun.

Baris yang tidak lagi sesuai format (disunting manual di basis data) ditampilkan di halaman beserta keterangannya dan dapat dihapus di sana. Selama dimatikan tidak ada yang membacanya; selama dinyalakan setiap permintaan yang melewati middleware gagal dengan status 500, karena firewall menganut *fail closed* alih-alih melewati aturan, sampai baris tersebut dihapus di halaman; `shieldon:doctor` juga gagal karenanya sampai saat itu.

Komponen tidak dapat membaca query string maupun body permintaan (objek `Visitor` tidak menyimpan keduanya). Untuk hal yang tidak dapat diungkapkan oleh kondisi, tulis [tahap buatan Anda sendiri](extending.md).

## Menguji permintaan

Halaman ini menjalankan permintaan contoh (alamat, metode, jalur, user agent, header) melalui urutan tersimpan atau urutan yang sedang disunting, dan melaporkan tahap mana yang akan memutuskannya beserta alasannya. Hanya tahap yang diperiksa di memori yang berjalan: aturan tersimpan, crawler tepercaya, aturan reverse DNS, dan semua filter dilewati, sehingga uji coba tidak menghitung, menyimpan, ataupun melakukan pencarian apa pun.

## Lihat juga

- [Cara kerja](how-it-works.md): tahap-tahap dan putusannya.
- [Memperluas Shieldon](extending.md): tahap buatan Anda sendiri, yang juga tampil di halaman ini.
- [Batasan yang diketahui](known-limitations.md): REST API dan server MCP belum membaca atau mengubah alur inspeksi.
