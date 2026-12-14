# Cara kerja

[Semua dokumentasi](README.md)

Halaman ini menjelaskan apa yang dilakukan Shieldon terhadap sebuah permintaan: istilah yang digunakan, lapisan pertahanan yang diterapkan, alur inspeksi yang dilalui setiap permintaan, putusan yang dapat dihasilkan, aturan dan filter yang menghasilkan putusan tersebut, serta pemblokiran yang menyusul. Halaman-halaman yang ditautkan dari sini membahas setiap bagian secara lengkap.

## Istilah

| Istilah | Arti |
|---|---|
| Tahap (*Stage*) | Satu langkah dalam alur inspeksi: berupa aturan atau filter. |
| Aturan (*Rule*) | Tahap yang memutuskan berdasarkan ciri permintaan (alamat, user agent, header, jalur). |
| Filter | Tahap yang memutuskan berdasarkan perilaku klien dari waktu ke waktu (jumlah permintaannya). |
| Komponen (*Component*) | Tahap sebagaimana ditampilkan pada halaman [Komponen aturan](rule-components.md) di panel; juga tahap yang dibuat di halaman tersebut tanpa kode. |
| Putusan (*Verdict*) | Keputusan yang dihasilkan suatu tahap: `allow` (izinkan), `deny` (tolak), `challenge` (tantangan), atau `queue` (antre). |
| Diblokir (*Blocked*) | Permintaan yang mendapat putusan selain `allow`. Permintaan yang diblokir akan dicatat di log. |
| Crawler tepercaya (*Trusted crawler*) | Crawler mesin pencari (Google, Bing, dan lainnya) yang diverifikasi melalui DNS. |
| Pemblokiran sementara (*Temporary ban*) | Pemblokiran yang dimulai ketika suatu tahap (biasanya filter) memberikan tantangan kepada pengunjung; berakhir setelah jangka waktu tertentu, atau ketika pengunjung menyelesaikan CAPTCHA. |
| Pemblokiran permanen (*Permanent ban*) | Pemblokiran yang tidak pernah berakhir sendiri dan tidak dapat diangkat oleh CAPTCHA: pemblokiran hasil eskalasi, pemblokiran manual tanpa kedaluwarsa, atau pemblokiran yang diminta oleh suatu tahap tanpa kedaluwarsa. Pemblokiran ini, beserta pemblokiran manual dengan kedaluwarsa, didorong ke [edge firewall](edge-firewalls.md). |
| Pemblokiran manual (*Manual ban*) | Pemblokiran yang dibuat di panel, melalui Artisan, facade, API, atau agen AI, dengan atau tanpa kedaluwarsa. CAPTCHA tidak dapat mengangkatnya. |
| Pemblokiran permintaan tahap (*Stage-requested ban*) | Pemblokiran yang diminta oleh suatu tahap saat menolak permintaan, seperti honeypot: secara bawaan selama satu hari, atau tanpa kedaluwarsa. |

## Lapisan pertahanan

![Lapisan Shieldon: permintaan melewati daftar blokir edge (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) yang menjatuhkan klien terblokir, lalu lapisan server opsional yang menjalankan fail2ban, kemudian middleware firewall aplikasi PHP Anda dan alur inspeksi yang mengembalikan allow, deny 403, challenge CAPTCHA, atau queue 503; pemblokiran yang kedaluwarsa tetap di aplikasi sedangkan pemblokiran permanen (melalui eskalasi, mati secara bawaan) dan pemblokiran manual didorong ke edge dan ditulis ke log untuk fail2ban.](../../images/layers.svg)

Shieldon bertahan secara berlapis. Dari luar ke dalam, sebuah permintaan akan bertemu dengan:

- **Edge.** Cloudflare, AWS WAF, Google Cloud Armor, atau Azure WAF, di depan server. Pemblokiran permanen didorong ke sana, sehingga klien yang diblokir langsung dijatuhkan sebelum membebani server Anda. Di balik edge, Shieldon membaca alamat asli klien dari header edge tersebut. Lihat [Edge firewall](edge-firewalls.md).
- **Server** (opsional). fail2ban, di antara edge dan aplikasi. Shieldon tidak pernah mengubah firewall milik server secara langsung, tetapi beberapa baris kode Anda sendiri dapat menulis setiap pemblokiran permanen ke log yang dibaca fail2ban, sehingga firewall server menjatuhkan klien sebelum PHP dijalankan. Ini cocok untuk server tunggal yang diakses langsung oleh pengunjung; di balik edge, server hanya melihat alamat edge. Lihat [fail2ban](fail2ban.md).
- **Aplikasi.** Shieldon berjalan di depan kode Anda. Aturannya menilai dari tampilan permintaan, filternya menilai dari perilaku klien; klien yang mencurigakan mendapat CAPTCHA dan pemblokiran sementara, dan klien yang terus membandel dapat diblokir selamanya.

## Alur inspeksi

![Cara permintaan bergerak melalui alur inspeksi: tahap-tahap berjalan berurutan, aturan IP dan aturan tersimpan terlebih dahulu, lalu crawler tepercaya, honeypot, probe pemindai dan aturan lainnya, kemudian filter; tahap pertama yang mengembalikan putusan menjadi penentu; allow meloloskan permintaan ke aplikasi, deny menjawab 403, challenge menampilkan CAPTCHA dan memulai pemblokiran sementara, queue menjawab 503; permintaan yang tidak diputuskan tahap mana pun akan diizinkan.](../../images/pipeline.svg)

Setiap permintaan menjadi sebuah objek `Visitor` (IP, user agent, header, sesi, metode, jalur). `Firewall` menjalankannya melalui alur inspeksi: tahap-tahap yang diaktifkan, secara berurutan (`shieldon.stages`, atau urutan yang disimpan pada halaman [Komponen aturan](rule-components.md) di panel). Tahap pertama yang mengembalikan putusan akan menjadi penentu; pengunjung yang melewati semua tahap akan diizinkan.

Urutan bawaan di `config/shieldon.php`:

| Tahap | Aktif secara bawaan | Dasar keputusannya |
|---|---|---|
| `IpRule` | Ya | Daftar izin dan daftar tolak IP dalam konfigurasi dan pengaturan. |
| `RuleListRule` | Ya | Izin dan pemblokiran yang tersimpan di basis data. |
| `TrustedBotRule` | Ya | Crawler tepercaya: mesin pencari, diverifikasi melalui DNS. |
| `HoneypotRule` | Ya (tidak melakukan apa pun sampai berkas perangkap tersedia) | Permintaan ke [URL umpan](honeypot.md). |
| `ProbeRule` | Ya | Jalur yang dicoba oleh [pemindai kerentanan](scanner-probes.md). |
| `UserAgentRule` | Ya | User agent. |
| `HeaderRule` | Ya (daftarnya berawal kosong) | Header permintaan. |
| `RdnsRule` | Tidak | Nama reverse DNS klien. |
| `FrequencyFilter` | Ya | Seberapa banyak permintaan yang dikirim klien. |
| `CookieFilter` | Tidak | Apakah klien menjalankan skrip [cookie JavaScript](javascript-cookie.md). |
| `RefererFilter` | Tidak | Permintaan tanpa `Referer`. |
| `MultiSessionFilter` | Tidak | Jumlah sesi per klien. |
| `SessionLimitFilter` | Tidak | Pengunjung yang sedang online secara bersamaan. |

Pertahankan aturan sebelum filter: IP yang diizinkan atau crawler tepercaya akan melewati setiap tahap setelah aturannya. Tahap yang dimatikan tidak pernah dibangun (*instantiated*), sehingga tidak memakan biaya apa pun. Permintaan yang tidak diputuskan oleh tahap mana pun mendapatkan `Verdict::undecided()`, yaitu izin; lihat [Memperluas Shieldon](extending.md) sebelum membandingkan putusan di dalam kode Anda sendiri.

## Putusan

| Putusan | Apa yang diterima pengunjung |
|---|---|
| `allow` | Aplikasi Anda. |
| `deny` | Halaman penolakan 403. |
| `challenge` | Halaman 403 berisi [CAPTCHA](captcha.md). Menyelesaikannya akan mengangkat pemblokiran sementara pengunjung, mengatur ulang penghitungnya, dan mengembalikannya ke halaman yang diminta. |
| `queue` | Halaman 503 yang menyatakan situs sedang sibuk (batas online). |

Klien yang mengharapkan JSON akan menerima `{"message", "action"}` sebagai gantinya, disertai `retry_after` dan header `Retry-After` ketika blokir memiliki akhir, atau `position` antrean. `Retry-After` juga dikirim bersama halaman 403 secara sengaja: pemblokiran sementara memiliki akhir, dan header inilah yang sudah umum dibaca klien untuk "coba lagi nanti". Bagi pengunjung yang baru saja memicu filter, nilainya adalah durasi pemblokiran sementara, bukan jendela waktu filter.

Kode alasan internal (seperti `minutely_limit`) tidak pernah ditampilkan kecuali Anda mengaktifkan `pages.show_reason`: berguna untuk tim dukungan, tetapi memberi tahu scraper batas mana yang terkena. Halaman-halaman tersebut adalah tampilan Blade yang dapat Anda publikasikan; lihat [Konfigurasi](configuration.md).

## Aturan

**Aturan** memutuskan berdasarkan ciri permintaan:

- `IpRule`: alamat IPv4 dan IPv6 serta rentang CIDR. Daftar izin selalu menang; `deny_all` menolak semua pihak yang tidak diizinkan.
- `RuleListRule`: izin dan pemblokiran yang tersimpan di basis data (izin dan pemblokiran manual, pemblokiran sementara, pemblokiran yang diminta oleh tahap).
- `TrustedBotRule`: Google, Bing, Yahoo, Yandex, Facebook, dan Twitter, serta crawler apa pun yang Anda tambahkan, diverifikasi dengan reverse dan forward DNS. Crawler tepercaya diizinkan; peniru yang memakai user agent mereka akan ditolak. Setiap hasil diingat per alamat, dan alamat baru diverifikasi dalam batas kuota pencarian (*lookup budget*) per klien dan secara keseluruhan (`rules.trusted_bots`), sehingga banjir crawler palsu tidak dapat menahan seluruh worker pada pencarian DNS.
- `HoneypotRule`: memblokir klien yang meminta URL umpan; lihat [Honeypot](honeypot.md).
- `ProbeRule`: menolak jalur yang dicoba pemindai kerentanan, seperti `/.env` atau `/wp-login.php`, dan memblokir klien yang terus mencoba; lihat [Probe pemindai](scanner-probes.md).
- `UserAgentRule`: potongan user agent yang ditolak (crawler SEO dan pengarsip secara bawaan), serta opsi menolak user agent kosong.
- `HeaderRule`: nilai header yang ditolak, dan header yang dikirim setiap browser yang wajib dimiliki oleh permintaan.
- `RdnsRule`: menolak nama host di bawah domain yang Anda daftarkan, serta opsi menolak klien tanpa nama host atau yang nama host-nya tidak meresolvasi kembali ke IP-nya. Tahap ini melakukan pencarian DNS pada setiap permintaan (di-cache per alamat) tanpa kuota pencarian, jadi aktifkan hanya di balik sesuatu yang membatasinya, seperti CDN atau rate limit proxy.

`config/shieldon.php` mendokumentasikan opsi masing-masing aturan di bawah `rules`.

## Filter

**Filter** menghitung apa yang dilakukan setiap klien, dan memberikan tantangan kepada klien yang melampaui batas:

- `FrequencyFilter`: permintaan per detik, menit, jam, dan hari (5, 60, 1.000, dan 5.000 secara bawaan; `null` mematikan batas tersebut).
- `CookieFilter`: cookie yang disetel oleh JavaScript; lihat [Cookie JavaScript](javascript-cookie.md).
- `RefererFilter`: permintaan tanpa `Referer`.
- `MultiSessionFilter`: sesi berbeda per klien. Memerlukan middleware sesi berjalan sebelum milik Shieldon.
- `SessionLimitFilter`: pengunjung online secara bersamaan. Alih-alih tantangan, pengunjung yang melampaui batas akan diantrekan (503). Pengunjung dihitung berdasarkan sesi, sehingga bot yang membuang cookie sesinya akan mengambil kursi baru di setiap permintaan: pertahankan filter frekuensi di depannya.

Satu klien diidentifikasi sebagai satu alamat IPv4 atau satu IPv6 `/64` (`shieldon.ipv6_prefix`). Hitungannya disimpan dalam penyimpanan cache penghitung (`shieldon.counters.cache_store`), yang harus dibagikan oleh semua worker.

## Pemblokiran

- **Pemblokiran sementara.** Pengunjung yang diberi tantangan oleh suatu tahap (biasanya filter) diblokir selama `bans.temporary_seconds` (satu jam) dan melihat halaman CAPTCHA pada setiap permintaan sampai mereka menyelesaikannya atau masa blokirnya habis. Nilai `null` menonaktifkannya: tantangan hanya berlangsung selama jendela waktu filter yang terpicu.
- **Eskalasi** (mati secara bawaan, seperti di 2.x). Pengunjung terblokir yang terus mengirim permintaan secara beruntun dalam waktu singkat akan diblokir selamanya: `bans.escalation.attempts` (10) permintaan, masing-masing paling lama `within` (5) detik setelah permintaan sebelumnya; jeda lebih lama dari `reset_after` (1.800) detik mengulang hitungan dari awal. Fitur ini memakan satu penulisan basis data per permintaan dari pengunjung yang terblokir. Aktifkan dengan hati-hati: pemblokiran permanen tidak pernah kedaluwarsa, dan pengguna asli juga bisa memicunya (seseorang yang memuat ulang halaman tantangan, aplikasi single-page yang mengirim beberapa permintaan per tampilan, banyak pengguna di balik satu IP bersama, crawler media sosial yang mengambil tautan berkali-kali).
- **Pemblokiran manual** dibuat di halaman Rules pada panel, dengan [`shieldon:ban`](artisan.md), [facade](artisan.md), [REST API](api.md), atau [agen AI](mcp.md). CAPTCHA tidak dapat mengangkatnya.
- **Pemblokiran yang diminta oleh tahap.** [Honeypot](honeypot.md) dan [probe pemindai](scanner-probes.md) memblokir klien secara langsung, secara bawaan selama satu hari; [tahap buatan Anda sendiri](extending.md) juga dapat melakukannya.

Pemblokiran dibaca oleh tahap `RuleListRule`. Tanpanya, pemblokiran sementara tetap tersimpan tetapi tidak ada yang menindaklanjutinya, jadi atur `bans.temporary_seconds` ke `null` juga. Pemblokiran permanen dapat didorong ke [edge firewall](edge-firewalls.md) dan ke [fail2ban](fail2ban.md).

## Lihat juga

- [Komponen aturan](rule-components.md): mengatur ulang urutan tahap, mengaktifkan/menonaktifkannya, dan membuat komponen Anda sendiri di panel.
- [Konfigurasi](configuration.md): setiap opsi aturan, filter, dan pemblokiran.
- [Batasan yang diketahui](known-limitations.md).
