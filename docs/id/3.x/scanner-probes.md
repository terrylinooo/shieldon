# Probe pemindai

[Semua dokumentasi](README.md)

Pemindai kerentanan selalu mencoba jalur yang sama di setiap situs: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, atau nama web shell. Tahap `ProbeRule` menolak permintaan tersebut dan memblokir klien yang terus mencoba. Halaman ini membahas pemblokiran tersebut, katalog jalurnya, cara memilih grup dan menulis pola, mengapa rute Anda sendiri selalu menang, serta bagaimana tahap ini melihat permintaan yang tidak ditangani rute mana pun. Di luar Laravel, lihat [Tanpa Laravel](without-laravel.md).

## Apa yang dilakukannya

`ProbeRule` menolak permintaan ke jalur probe dengan metode HTTP apa pun, mencatatnya dengan alasan `scan_probe`, dan memblokir klien setelah melakukan sebanyak `probes.ban_after` permintaan semacam itu dalam `probes.ban_window` detik (secara bawaan 3 kali dalam 10 menit) selama `probes.ban_seconds` (satu hari; `0` atau `null` berarti selamanya, yang juga mendorongnya ke [edge firewall](edge-firewalls.md)). Setiap probe tetap ditolak dalam kondisi apa pun: hitungan tersebut hanya memberi kelonggaran bagi orang yang tidak sengaja mengikuti satu tautan usang, sedangkan pemindai mencoba puluhan kali.

- Hitungan disimpan di penyimpanan penghitung, sehingga ikut dibagikan ke seluruh server Anda apabila penyimpanannya memang terbagi (driver `array` melupakannya setelah setiap permintaan, sehingga tidak ada yang terblokir selama `ban_after` di atas 1; perintah doctor memperingatkannya).
- Tahap ini menjumlahkan jendela waktu saat ini dan jendela sebelumnya, sehingga pemindai yang mengatur jeda probe-nya di tepi jendela tetap terhitung.
- Tahap ini menghitung klien IPv6 berdasarkan jaringannya (`ipv6_prefix`, `/64` secara bawaan), seperti halnya filter frekuensi; setiap alamat yang tertangkap hitungan akan diblokir.
- Permintaan yang datang bersamaan hanya menyimpan satu pemblokiran.
- Pemblokiran ini memicu [peringatan](alerts.md) sebagai `probe_ban`, yang nonaktif secara bawaan di `notifications.events`, karena probe merupakan kebisingan latar belakang yang wajar pada setiap situs publik.

## Katalog

Jalur-jalur tersebut dikelompokkan dalam grup, disimpan di `Shieldon\Core\Probes\DefaultCatalogue`, dan diperbarui bersama paket:

| Grup | Contoh |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, pada kedalaman mana pun |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (bukan `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` pada kedalaman mana pun; `/pma/`, `/adminer/` dari root |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | jalur Drupal, Joomla, Magento, TYPO3, dan CMS lainnya |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` dari root |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` beserta arsipnya, `backup.zip`, `site.tar.gz`, `*.php.bak` dan salinan editor lainnya; `/backup/`, `/backups/` dari root |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | jalur router, gateway VPN, Exchange, Tomcat, WebLogic, dan Solr |
| `php_files` | URL `.php`, `.asp`, `.aspx`, atau `.jsp` apa pun; mati secara bawaan, untuk aplikasi yang tidak menyajikannya |

Pola yang berupa kata biasa (`backups`, `adminer`, `actuator`) hanya cocok dari root, sehingga `/settings/backups` tetap menjadi milik Anda.

## Memilih grup dan pola

Di `config/shieldon.php`:

| Kunci | Isi |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Pertahankan agar pembaruan membawa jalur baru yang mulai dicoba pemindai sejak rilis terakhir; ganti jika Anda ingin memakai daftar sendiri sepenuhnya. |
| `probes.extra` | Grup milik Anda sendiri, atau pola tambahan yang digabung ke grup bernama sama. |
| `probes.disabled_groups` | Grup yang dimatikan. |
| `probes.enabled_groups` | Grup dari `DefaultCatalogue::OFF` yang dinyalakan. |
| `probes.patterns` | Pola milik Anda sendiri. |
| `probes.exceptions` | Jalur yang tidak pernah dianggap probe: jalur yang disajikan situs Anda tanpa rute, atau pernah disajikan dulu (situs yang bermigrasi dari WordPress masih mempertahankan tautan lama ke `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | Pengaturan pemblokiran. |
| `probes.ban_cross_site` | Apakah permintaan yang dibuat untuk situs lain juga memicu pemblokiran; lihat [Hit yang tidak memicu pemblokiran](#hit-yang-tidak-memicu-pemblokiran). |
| `probes.catch_unrouted` | Apakah middleware global `CatchProbes` dijalankan; lihat [di bawah](#menjangkau-probe-yang-tidak-ditangani-rute). |

`DefaultCatalogue::OFF` mencantumkan grup yang mati kecuali Anda menyalakannya (`php_files`), dan kedua pengaturan grup hanya menyimpan perubahan Anda dari daftar tersebut. Grup yang ditambahkan oleh rilis berikutnya otomatis aktif, kecuali rilis tersebut menyertakannya di `OFF` karena berisiko menyentuh jalur yang biasa disajikan aplikasi normal; dalam kedua kasus, pilihan yang sudah Anda simpan tetap dipertahankan.

Pada halaman [Komponen aturan](rule-components.md) di panel, kartu tahap ini dapat mematikan dan menyalakan grup, menerima pola dan pengecualian Anda sendiri, mengatur pemblokiran, menampilkan pola setiap grup, serta menguji sebuah jalur terhadap opsi tersimpan lengkap dengan rute yang menanganinya jika ada (serta apakah rute tersebut hanya mencari jalur di data, lihat di bawah); kartu ini juga memberi tahu bila tahap sedang nonaktif, yang berarti tidak menolak apa pun. Pengaturan panel menimpa konfigurasi, seperti di bagian lainnya.

## Menulis pola

Pola ditulis dengan gaya yang sama seperti katalog, tanpa regular expression:

| Pola | Yang dicocokkan |
|---|---|
| `/wp-login.php` | Jalur tersebut persis, dari root. |
| `/wp-admin/` | Tanda `/` di akhir: jalur tersebut dan semua di bawahnya. |
| `/*.sql` | `*` mewakili karakter apa pun dalam satu segmen. |
| `**/.env` | Segmen pertama `**` cocok di kedalaman mana pun: `/.env`, `/api/.env`, dan `/laravel/core/.env` semuanya cocok. |

Huruf besar/kecil diabaikan. Sebuah pola membutuhkan setidaknya 3 karakter selain `*` dan `/`, dan paling banyak 8 tanda bintang, sehingga tidak ada pola yang bisa menangkap semua jalur. Pola tidak boleh mengakhiri sebuah segmen dengan titik, yang memang tidak dipertahankan oleh jalur pembanding.

Jalur dibandingkan dalam bentuk sudah didekode dan di-resolve, `\` dibaca sebagai `/`, setiap segmen dipotong pada byte NUL dan dibersihkan dari titik serta spasi di akhir, sehingga `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV`, dan `/.env.` semuanya menjadi `/.env`.

## Rute aplikasi Anda selalu menang

Jalur yang dijawab oleh rute Anda tidak pernah menjadi probe, apa pun isi polanya: aplikasi yang menyajikan `/info.php` tetap memilikinya.

- Rute yang menjawab jalur apa saja tidak dihitung: rute fallback, *catch-all* (hanya berisi parameter yang salah satunya menerima `/`, seperti `/{any}` dengan `->where('any', '.*')` atau `->where('page', '.+\.html')`), serta perangkap honeypot.
- Rute yang mencari jalur secara dinamis (*lookup route*) dihitung selama ia benar-benar menyajikan jalur tersebut, dan berhenti dihitung ketika menjawab 404: yaitu rute yang hanya berisi parameter (`/{user}/{repo}`, `/{slug}`), atau awalan dengan parameter yang menerima `/` (`storage/{path}` yang menyajikan disk lokal, `/docs/{path}`). Jadi `/{slug}` tetap mempertahankan `/backup` jika halamannya memang ada dan menolaknya jika tidak ada, dan `/storage/exports/data.sql` tetap bisa diunduh selama berkasnya ada. Ini tetap berlaku ketika middleware `shieldon` dipasang di rute tersebut atau secara global: firewall meloloskan permintaan, rute menjawab 404, lalu tahap probe saja yang memeriksa ulang (tidak ada tahap lain yang menghitung permintaan dua kali), kecuali jika ada tahap yang sudah meloloskan permintaan secara mutlak (daftar izin, crawler tepercaya).
- Apakah suatu parameter menerima `/` dideteksi dengan mencocokkan polanya terhadap jalur sampel, sehingga pola yang tidak lazim bisa terlewat; berikan segmen tetap pada rute semacam itu, atau daftarkan jalurnya sebagai pengecualian.
- Pencarian rute menggunakan skema dan host yang dilihat aplikasi (rute domain, rute `https`, host yang diteruskan proxy tepercaya) dan tidak pernah melakukan binding model rute, sehingga permintaan yang sedang berjalan tetap menjaga modelnya.
- Jalur yang hanya dijawab rute untuk metode HTTP lain (status 405) juga tidak ditangkap.

`shieldon:doctor` mencantumkan jalur katalog yang ditangani oleh rute tetap Anda, sehingga Anda bisa menentukan apakah rute itu disengaja (tambahkan jalurnya ke `probes.exceptions`) atau menyajikan sesuatu yang tidak seharusnya.

### Aplikasi single-page dan rute catch-all

Aplikasi single-page, atau rute catch-all, mengarahkan semua jalur ke satu handler, sehingga bagi tahap ini tidak ada jalur probe yang menjadi "milik Anda", dan tahap ini menolak semuanya sebelum handler dijalankan. Setiap permintaan yang masuk ke rute tersebut membaca pengaturan dan mencocokkan jalurnya dengan katalog (keduanya dibangun sekali per container) sebelum handler berjalan. Jika front end Anda merutekan jalur yang tercantum dalam suatu pola (halaman `/backups`, layar `/adminer`), tambahkan jalur itu ke `probes.exceptions`, atau matikan grupnya; penguji jalur di panel memberi tahu pola mana yang menangkap suatu jalur.

## Menjangkau probe yang tidak ditangani rute

![Bagaimana probe pemindai mencapai firewall: 404 tanpa rute ditangkap oleh middleware global CatchProbes, rute catch-all seperti fallback atau /{any} dengan where('any', '.*') dihentikan pada RouteMatched sebelum handler-nya berjalan, rute lookup baru diperiksa saat menjawab 404 (menjalankan ulang tahap probe saja jika firewall sudah berjalan), dan rute aplikasi tetap selalu menang.](../../images/probes.svg)

Sebagian besar probe tidak cocok dengan rute mana pun, sehingga middleware `shieldon` yang berjalan di rute tidak pernah melihatnya. Service provider menambahkan `CatchProbes` di akhir middleware global (`probes.catch_unrouted`, aktif secara bawaan), dan mendengarkan event `RouteMatched` milik router:

- Ketika router memilih rute fallback atau catch-all untuk sebuah probe, firewall langsung menjawab sebelum handler rute berjalan, sehingga handler tidak pernah melihatnya.
- Di luar itu middleware membiarkan permintaan lewat dan baru bertindak saat terjadi 404. Kemudian ia mengompilasi katalog (sekali per container: per permintaan di bawah Octane juga, seperti halnya alur inspeksi) dan, jika berupa probe, menjalankan firewall terhadap permintaan tersebut.

Permintaan yang ditangani oleh rute tetap milik Anda, termasuk halaman beranda, hanya memakan satu pembacaan status dan tidak lebih; firewall tetap hanya berjalan sekali per permintaan bagaimana pun keduanya ditempatkan. Permintaan yang header `Host`-nya ditolak oleh Symfony (bukan nama host yang sah, atau bukan salah satu trusted host Anda) tetap diperiksa dan dicatat ke log; tidak ada rute Anda yang dianggap menyajikannya.

Perintah doctor memperingatkan bila tidak ada mekanisme yang membuat tahap ini melihat permintaan tersebut: `CatchProbes` terhapus dari middleware global, atau `catch_unrouted` dimatikan tanpa memasang middleware `shieldon` di sana. Halaman yang di-cache di depan aplikasi (CDN, berkas statis yang disajikan web server) tidak pernah mencapai PHP; begitu pula probe yang sudah dijawab langsung oleh web server, seperti `/.git/config` di bawah aturan yang menolak dotfile.

## Hit yang tidak memicu pemblokiran

Selebihnya bekerja sama seperti [honeypot](honeypot.md):

- Alamat internal ditolak tetapi tidak pernah diblokir.
- Pemblokiran manual tetap berlaku sebagaimana adanya.
- Klien yang mengklaim user agent crawler tepercaya tanpa berhasil diverifikasi diblokir paling lama 10 menit.
- Permintaan browser yang dibuat untuk situs lain (tag `<img>` di halaman orang lain yang mengarah ke `/.env`) ditolak tetapi tidak diblokir kecuali Anda mengaktifkan `probes.ban_cross_site`; lihat [Memblokir permintaan yang dibuat untuk situs lain](cross-site-bans.md) untuk mengetahui apa saja yang ditangkap dan tidak ditangkap oleh opsi ini.

Pertahankan tahap ini di bawah aturan IP, aturan tersimpan, dan crawler tepercaya, seperti urutan bawaannya; izinkan pemindai keamanan milik Anda sendiri sebelum mengarahkannya ke situs.

## Lihat juga

- [Honeypot](honeypot.md).
- [Memblokir permintaan yang dibuat untuk situs lain](cross-site-bans.md).
- [Komponen aturan](rule-components.md): kartu tahap ini dan penguji jalurnya.
