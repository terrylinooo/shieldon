# Panel admin

[Semua dokumentasi](README.md)

Panel admin menampilkan apa yang diblokir Shieldon serta memungkinkan Anda mengubah aturan, batas, dan firewall edge tanpa perlu deploy ulang. Halaman ini membahas tur singkat halaman-halaman panel, diikuti log audit, halaman Sistem, dan logo Anda sendiri. Pembahasan mengenai masuk, akun, peran, dan autentikasi dua faktor tersedia di [Akun panel](panel-accounts.md).

## Lokasi panel

Panel berada di `/shieldon` (`shieldon.panel.path`, `SHIELDON_PANEL_PATH`), pada host aplikasi Anda sendiri kecuali `shieldon.panel.domain` menentukan domain lain. Tidak ada bagian panel yang dapat dibuka tanpa masuk terlebih dahulu, di lingkungan apa pun.

- API JSON-nya berjalan di bawah `shieldon.panel.middleware` (`web`), sehingga menggunakan sesi Anda dan memeriksa token CSRF. Middleware tersebut wajib memulai sesi dan memeriksa token CSRF sebagaimana dilakukan `web`: tanpa pemeriksaan token, situs lain dapat memblokir alamat atas nama Anda.
- Setiap respons panel melarang penampilannya di dalam frame (`X-Frame-Options` dan CSP `frame-ancestors`).
- `shieldon.panel.path` tidak boleh kosong (jika kosong, panel akan mengambil alih beranda aplikasi); atur `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) ke `false` untuk menonaktifkan panel. Jika rute di-cache, jalankan `php artisan route:cache` lagi setelah mengaktifkan atau menonaktifkannya.
- File build panel diterbitkan oleh `shieldon:install`; terbitkan ulang setelah setiap pembaruan versi (lihat [Instalasi](installation.md)).

Panel ini hanya memiliki satu tema terang; tampilannya tetap terang meskipun sistem menggunakan mode gelap.

## Halaman-halaman panel

| Halaman | Izin | Yang ditampilkan |
|---|---|---|
| Dasbor | `dashboard:view` | Permintaan yang ditolak, diberi tantangan, dan dimasukkan ke antrean selama `panel.dashboard_days` hari terakhir (7; 1 hingga 90), permintaan yang diblokir per hari, aturan aktif, konfigurasi, serta sinkronisasi terakhir firewall edge. |
| Aturan | `rules:view` | Aturan izin dan blokir yang tersimpan, beserta status setiap blokir di edge; tambah, ubah, dan cabut aturan. |
| Log | `logs:view` | Permintaan yang dihentikan firewall, difilter berdasarkan alamat IP, tindakan, alasan, dan waktu. |
| [Komponen aturan](rule-components.md) | `components:view` | Tahap pemeriksaan secara berurutan, opsi dan sakelarnya, komponen yang dibangun di dalam panel, serta uji coba (dry run). |
| [Firewall edge](edge-firewalls.md) | `edge:view` | Penyedia layanan, pengaturan dan sinkronisasi terakhirnya, alamat yang tersimpan di masing-masing penyedia, serta rentang jaringan edge. |
| [Pengaturan](configuration.md) | `settings:view` | Pengaturan runtime dan logo Anda sendiri. |
| [Sistem](#halaman-sistem) | `system:view` | Bagaimana instalasi dikonfigurasi dan apakah kondisinya sehat. |
| [Pengguna](panel-accounts.md) | `users:view` | Akun-akun panel, peran, dan izinnya. |
| [Log audit](#log-audit) | `audit:view` | Siapa mengubah apa. |
| [Persetujuan](mcp.md) | `approvals:view` | Apa yang diminta agen AI untuk diubah. |
| [Kunci API](api.md) | `api_keys:view` | Kunci untuk REST API dan server MCP. |

![Dasbor panel admin Shieldon: permintaan yang ditolak, diberi tantangan, dan dimasukkan ke antrean dalam 7 hari terakhir, permintaan yang diblokir per hari, aturan aktif, serta konfigurasi.](../../images/panel-dashboard.png)

![Halaman Aturan: formulir untuk menambahkan izin atau blokir bagi suatu alamat IP, serta daftar aturan tersimpan beserta status setiap blokir di edge.](../../images/panel-rules.png)

![Halaman Log: filter berdasarkan alamat IP, tindakan, alasan, dan waktu, serta daftar permintaan yang dihentikan oleh firewall.](../../images/panel-logs.png)

Server memeriksa izin pada setiap panggilan API; panel hanya menyembunyikan fitur yang tidak boleh digunakan oleh suatu akun.

## Menu akun

Akun yang sedang masuk berada di bagian bawah menu: tombolnya membuka menu yang berisi **Akun** Anda (kata sandi dan autentikasi dua faktor), **Kunci API** (dengan izin `api_keys:view`), bahasa (English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia, atau العربية dengan tata letak kanan-ke-kiri; mengikuti lokal aplikasi hingga Anda memilih salah satu, yang kemudian diingat oleh browser ini), dan **Keluar**. Tautan **Dokumentasi API** di kanan atas (dengan izin `api_keys:view`) membuka referensi [REST API](api.md) dan [MCP](mcp.md).

Dalam mode gate, menu menampilkan pengguna aplikasi dan hanya menyediakan pilihan bahasa; lihat [Menggunakan pengguna aplikasi Anda sebagai gantinya](panel-accounts.md).

## Log audit

Setiap perubahan yang dilakukan di panel masuk ke log audit (tabel `shieldon_audit`): aturan, pengaturan dan kredensial edge, komponen aturan dan urutan pipeline, daftar blokir serta rentang edge, sinkronisasi yang diminta secara manual, logo, akun, peran dan izin, kewajiban dua faktor, serta kata sandi dan faktor kedua masing-masing orang. Hal berikut juga dicatat:

- setiap proses masuk dan konfirmasi perubahan sensitif (beserta faktor kedua yang digunakan: kode aplikasi autentikator, atau kode pemulihan beserta jumlah yang tersisa);
- setiap kegagalan kata sandi atau kode (beserta nama pengguna yang dicoba, dan kode yang salah saat menyiapkan faktor kedua) serta proses keluar;
- perubahan oleh `shieldon:admin`, `shieldon:ban`, `shieldon:unban`, dan `shieldon:pipeline --reset`, dicatat sebagai "artisan" beserta nama perintahnya;
- setiap kunci API yang dibuat atau dicabut, setiap perubahan yang dilakukan dengan kunci tersebut, serta setiap kunci yang ditolak (lihat [REST API](api.md)), dan setiap permintaan persetujuan beserta keputusannya (lihat [Agen AI dan MCP](mcp.md)).

Setiap entri mencatat siapa pelakunya (akun panel, kunci API dan akun pemiliknya, atau dalam mode gate berupa email, nama, atau ID pengguna aplikasi), apa tindakannya, alamat atau akun yang menjadi sasaran, nilai sebelum dan sesudah, serta alamat dan browser asal permintaan. Perubahan tanpa pelaku manusia atau kunci di baliknya (blokir oleh filter, facade yang dipanggil dari kode aplikasi Anda, perintah terjadwal) tidak dicatat.

Rahasia tidak pernah dicatat: tidak ada kata sandi, kode verifikasi, rahasia TOTP, atau kode pemulihan, dan kredensial edge hanya dicatat berdasarkan key-nya sebagai disetel, dikosongkan, atau dikembalikan ke konfigurasi. Nama akun disalin ke dalam entri, sehingga tetap terbaca meskipun akunnya dihapus nanti.

![Halaman Log audit: filter berdasarkan pelaku, area, peristiwa, dan waktu, serta entri untuk proses masuk dan aturan yang ditambahkan atau diubah oleh akun panel maupun shieldon:ban di baris perintah, beserta alamat dan browser asalnya.](../../images/panel-audit.png)

Halaman Log audit (untuk akun dengan `audit:view`: secara default Pemilik dan Admin) menampilkan entri dari yang terbaru, dapat difilter berdasarkan pelaku, area, peristiwa, dan waktu; masing-masing dapat dibuka untuk melihat detail perubahannya. Log ini mencantumkan peran dan izin setiap akun serta alamat tempat pengguna masuk, termasuk detail akun yang disembunyikan oleh halaman Pengguna, jadi berikan `audit:view` dengan mempertimbangkan hal tersebut. Menyimpan akun atau kewajiban dua faktor tanpa ada perubahan tidak menambahkan entri. `shieldon:prune` menghapus entri yang lebih lama dari `shieldon.audit.retention_days` (365 hari; `null` menyimpan semuanya), atau `--audit-days`.

## Halaman sistem

Halaman Sistem (`system:view`: secara default Pemilik dan Admin) menunjukkan bagaimana instalasi dikonfigurasi dan apakah kondisinya sehat, sehingga Anda tidak perlu membuka `.env` atau menjalankan artisan untuk mengetahuinya:

![Halaman Sistem: kartu instalasi dengan versi Shieldon, PHP, dan Laravel, lingkungan produksi, mode debug nonaktif, status kunci aplikasi, jalur panel, mode masuk, dan status cache, yang menampilkan variabel lingkungan dan kunci konfigurasi untuk setiap pengaturan.](../../images/panel-system.png)

- **Instalasi:** versi Shieldon, PHP, dan Laravel, `APP_ENV`, mode debug, apakah `APP_KEY` sudah diatur, jalur panel, domain dan mode masuknya, serta apakah konfigurasi dan rute sedang di-cache. Saat di-cache, perubahan pada `.env` baru berlaku setelah `php artisan config:cache` (atau `config:clear`), dan mengaktifkan atau menonaktifkan panel, REST API, atau server MCP baru berlaku setelah `php artisan route:cache` (atau `optimize`); halaman ini memberi tahu hal tersebut.
- **Fitur:** setiap sakelar dengan nilainya saat ini dan variabel lingkungan yang mengaturnya: firewall, log beserta masa simpannya, REST API, server MCP (dinonaktifkan dengan `SHIELDON_MCP_ENABLED=false`, `laravel/mcp` terpasang atau tidak, belum masuk di rute yang di-cache, URL-nya), driver CAPTCHA, preset proxy tepercaya, setiap firewall edge (tidak digunakan, siap, atau pengaturan kurang) beserta mode uji cobanya (dry run), setiap saluran peringatan, kewajiban dua faktor, serta store antrean dan cache. Nilai yang disimpan melalui panel ditandai demikian, disertai tautan ke halaman Pengaturan, Firewall edge, atau Pengguna tempat nilai itu diubah.
- **Tempat data disimpan:** store dan tabel yang digunakan, serta apakah setiap server berbagi store/tabel tersebut; lihat [Berjalan di beberapa server](several-servers.md).
- **Variabel lingkungan:** setiap variabel yang dibaca oleh `config/shieldon.php`, diambil langsung dari file-nya (salinan terbitan Anda atau bawaan paket), beserta kunci konfigurasi dan nilai yang sedang berlaku.
- **Pemeriksaan kesehatan:** pemeriksaan milik `shieldon:doctor` dijalankan setiap kali halaman dibuka, dengan status baik, peringatan, gagal, atau dilewati beserta baris detailnya. Pemeriksaan ini tidak melakukan panggilan jaringan; tombol **Jalankan pemeriksaan jaringan** (dengan izin `edge:test`, maksimal tiga kali per menit) juga meminta daftar ke setiap firewall edge, seperti yang dilakukan `shieldon:doctor --edge`. Urutan pipeline yang sedang berlaku dan tahap yang diubah oleh halaman Komponen aturan juga tercantum di sini.

Halaman ini hanya bersifat baca. Kredensial, `APP_KEY`, token, URL webhook, alamat peringatan, atau URL yang mengandung kata sandi hanya ditampilkan sebagai "diatur" atau "belum diatur", dan teks yang dikutip dari luar (pesan exception, galat penyedia layanan) disaring dari nilai rahasia yang tersimpan di konfigurasi serta kredensial yang disimpan di halaman Firewall edge, sehingga galat penyedia yang mengutip rahasia akan menampilkan `[hidden]`. Kalimat milik doctor sendiri, dan pesan bawaan Shieldon untuk pengaturan yang tidak sesuai (yang hanya menyebut kunci `shieldon.*`-nya dan tidak pernah mengutip kredensial), tidak pernah diubah. [REST API](api.md) menyediakan laporan yang sama di `GET /system`, tanpa pemeriksaan jaringan.

## Logo Anda sendiri

Logo Shieldon di kiri atas dapat diganti dari halaman Pengaturan (`settings:update`): pilih file PNG, JPEG, WebP, atau SVG hingga 256 KB, periksa pratinjaunya, lalu simpan. "Pulihkan logo default" mengembalikan logo yang diatur di `config/shieldon.php`, atau logo bawaan Shieldon jika tidak ada.

Logo disimpan di tabel `shieldon_files`, sehingga setiap server menampilkan logo yang sama, dan digambar setinggi 40 piksel di dalam kotaknya sendiri di kiri atas, di atas menu dan setinggi bilah atas, diskalakan agar pas tanpa pernah diregangkan; teks alt-nya adalah nama aplikasi (`app.name`). Logo bawaan Shieldon berupa file vektor yang digambar dalam kotak yang sama dan disertakan bersama file build panel, demikian pula favicon perisai dan gajahnya.

Untuk mengaturnya saat deploy saja, berikan URL atau jalur di bawah `public/` ke `shieldon.panel.logo` (atau `SHIELDON_PANEL_LOGO`); logo yang diunggah lewat panel lebih diprioritaskan daripada pengaturan ini.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Unggahan dinilai berdasarkan isinya, bukan nama file atau tipe yang dikirim browser, dan format selain yang diizinkan akan ditolak. SVG yang berisi skrip, event handler, deklarasi, atau dokumen tertanam juga ditolak, dan logo hanya pernah ditampilkan melalui `<img>`, tempat SVG tidak dapat menjalankan skrip. Logo disajikan dari alamat panel sendiri (`/shieldon/logo`) dengan `Content-Type`-nya, `X-Content-Type-Options: nosniff`, dan Content-Security-Policy yang mengisolasi (sandboxing), sehingga Content-Security-Policy milik Anda sendiri hanya memerlukan `img-src 'self'` untuknya; pratinjau sebelum menyimpan menggunakan URL `blob:`.

## Lihat juga

- [Akun panel](panel-accounts.md): masuk, peran, autentikasi dua faktor, dan mode gate.
- [REST API](api.md) dan [Agen AI dan MCP](mcp.md): tindakan panel untuk skrip dan agen.
