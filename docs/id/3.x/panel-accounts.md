# Akun panel

[Semua dokumentasi](README.md)

Panel admin memiliki akunnya sendiri, terpisah dari pengguna aplikasi Anda. Halaman ini membahas cara membuat akun, masuk, peran dan izin, autentikasi dua faktor, konfirmasi yang diminta sebelum perubahan sensitif, serta cara mengizinkan pengguna aplikasi Anda sendiri masuk melalui gate sebagai gantinya.

## Membuat akun

Setiap akun memiliki nama pengguna, kata sandi minimal 12 karakter (di-hash menggunakan `Hash` Laravel), nama tampilan, peran, dan serangkaian izin. Akun pertama adalah Pemilik (Owner), dan hanya dapat dibuat dari server:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Membuat akun (Pemilik kecuali `--role` bernilai `admin`, `operator`, atau `viewer`). |
| `password {username} [--password-stdin]` | Mengatur kata sandi baru; akun dikeluarkan dari semua sesi di mana saja. |
| `delete {username} [--force]` | Menghapus akun; Pemilik terakhir tetap dipertahankan. |
| `list` | Daftar akun, peran, faktor kedua, dan waktu masuk terakhirnya. |
| `reset-2fa {username}` | Menonaktifkan faktor kedua suatu akun, misalnya saat ponsel hilang. |

Kata sandi dibaca dari prompt tersembunyi atau dari standar input, tidak pernah dari argumen perintah, dan tidak pernah dicetak ulang atau dicatat ke log. Setelah Pemilik pertama dibuat, Pemilik dapat menambahkan akun lainnya melalui halaman Pengguna di panel.

## Masuk

![Halaman login: logo Shieldon di atas kartu putih berisi kolom nama pengguna, kata sandi, dan tombol Masuk.](../../images/panel-login.png)

Halaman login berada di `{panel.path}/login` (`/shieldon/login`). Upaya masuk yang gagal hanya menyatakan bahwa kredensial tidak cocok, baik nama penggunanya ada maupun tidak; percobaan masuk dibatasi per nama pengguna dan alamat serta per alamat. Berhasil masuk memberi sesi ID baru, menyimpan akun di kunci sesi milik Shieldon sendiri (pengguna `Auth` aplikasi Anda tidak tersentuh), dan berakhir setelah `shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`) menit tidak aktif, atau langsung berakhir saat kata sandi diubah. Keluar dilakukan melalui permintaan POST.

Setiap upaya masuk, baik gagal maupun berhasil, dicatat dalam [log audit](admin-panel.md).

## Peran dan izin

Setiap izin adalah sebuah tindakan pada suatu area panel: `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit`, dan `system`, dengan tindakan `view`, `create`, `update`, `delete`, serta `logs:export`, `edge:sync`, `edge:test`. Peran mencentang izin bawaannya; setiap kotak tetap dapat diubah per akun, kecuali bahwa Pemilik memegang semua izin dan hanya Pemilik yang memegang izin `users`.

| Peran | Bawaan |
|---|---|
| Owner (Pemilik) | Semuanya, dan satu-satunya peran yang mengelola akun. |
| Admin | Semuanya kecuali pengelolaan akun (termasuk halaman Sistem dan log audit). |
| Operator | Aturan, log, firewall edge, kunci API, dan persetujuan; dapat melihat dasbor, pengaturan, komponen aturan, serta status apakah kredensial sudah diatur. |
| Viewer (Pengamat) | Melihat dasbor, aturan, log, firewall edge, pengaturan, komponen aturan, dan persetujuan, serta status apakah kredensial sudah diatur; tidak dapat mengubah apa pun. |

Server memeriksa izin pada setiap panggilan API; panel hanya menyembunyikan fitur yang tidak boleh digunakan akun tersebut. Kredensial edge bersifat tulis-saja: panel hanya menampilkan apakah kredensial sudah diatur, tidak pernah menampilkan nilainya. Pemilik terakhir tidak dapat dihapus maupun diubah ke peran lain.

`audit:view` menampilkan peran, izin, dan alamat tempat masuk setiap akun (lihat [Log audit](admin-panel.md)), bahkan bagi akun tanpa `users:view`.

![Halaman Pengguna: tabel akun dengan peran masing-masing pengguna, status autentikasi dua faktor, waktu masuk terakhir dan tindakannya, serta kartu untuk memilih peran mana saja yang wajib menggunakan autentikasi dua faktor.](../../images/panel-users.png)

## Autentikasi dua faktor

![Halaman Akun: ringkasan akun yang sedang masuk, formulir ubah kata sandi, dan kartu autentikasi dua faktor beserta status saat ini dan tombol penyiapan.](../../images/panel-account.png)

Di halaman Akun, setiap pengguna dapat mengubah kata sandinya dan mengaktifkan faktor kedua: kode TOTP dari aplikasi autentikator (RFC 6238: 30 detik, 6 digit) yang disiapkan dari kode QR di halaman tersebut, ditambah 10 kode pemulihan sekali pakai yang hanya ditampilkan satu kali. Rahasia dienkripsi dengan app key Anda, kode pemulihan disimpan dalam bentuk hash, dan setiap kode hanya diterima satu kali.

Di halaman Pengguna, seorang Pemilik dapat mewajibkan faktor kedua untuk peran tertentu (akun dengan peran tersebut akan diminta menyiapkannya tepat setelah memasukkan kata sandi) dan mereset faktor kedua akun lain. `shieldon:admin reset-2fa` melakukan hal yang sama dari server.

## Mengonfirmasi perubahan sensitif

Mengubah akun atau izin, kredensial edge, dan faktor kedua, membuat kunci API, serta [perubahan pipeline yang melonggarkan firewall](rule-components.md) akan meminta kata sandi (atau kode) lagi apabila terakhir kali diberikan lebih dari 15 menit sebelumnya. Sebelum diberikan, server merespons dengan status 423. Hal ini berlaku untuk akun bawaan Shieldon; dalam mode gate, hal tersebut diserahkan kepada aplikasi Anda (di bawah).

## Menggunakan pengguna aplikasi Anda sebagai gantinya

Atur `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) agar pengguna aplikasi Anda yang sudah masuk dapat mengakses panel melalui gate `viewShieldon`, tanpa halaman login atau akun bawaan Shieldon, untuk single sign-on. Sebelum Anda mendefinisikan gate tersebut, gate akan menolak semua orang. Definisikan di metode `boot()` milik service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Siapa pun yang diizinkan oleh gate memegang seluruh izin kecuali izin terkait akun. Setiap izin diberikan secara otomatis kecuali Anda mendefinisikan gate bernama `shieldon:<area>:<action>` untuk izin tersebut; hanya izin yang memiliki gate-nya yang akan mengikuti aturan gate itu:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

Dalam mode gate, panel tidak meminta kata sandi lagi sebelum perubahan sensitif (mode sudo menjadi tanggung jawab aplikasi, sama seperti faktor kedua). Untuk mempertahankannya, lindungi izin-izin tersebut dengan gate yang mensyaratkan konfirmasi terbaru melalui rute `password.confirm` aplikasi Anda:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Untuk mengarahkan tamu ke halaman login aplikasi alih-alih menampilkan 403, tambahkan middleware autentikasi Anda (`auth`) ke `shieldon.panel.middleware`, khusus pada mode gate saja; pada mode `shieldon`, biarkan tidak ditambahkan agar halaman login aplikasi tidak mendahului halaman login panel itu sendiri.

Menu akun menampilkan pengguna aplikasi berdasarkan namanya (`name`, `username`, atau `email`-nya) dan hanya menyediakan pilihan bahasa: akun, kata sandi, faktor kedua, dan proses keluar merupakan milik aplikasi Anda, dan panel tidak memiliki sesi sendiri untuk diakhiri. Halaman Pengguna dan Akun dinonaktifkan. Kunci API, REST API, server MCP, dan Dokumentasi API terikat pada akun bawaan panel, sehingga tidak tersedia dalam mode gate.

`php artisan shieldon:doctor` memeriksa mode yang digunakan, memberi peringatan jika belum ada Pemilik sama sekali, dan melaporkan gagal dalam mode gate apabila `viewShieldon` belum didefinisikan.

## Lihat juga

- [Panel admin](admin-panel.md).
- [Perintah Artisan](artisan.md): `shieldon:admin`.
