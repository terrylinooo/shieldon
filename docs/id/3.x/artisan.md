# Perintah Artisan dan facade

[Semua dokumentasi](README.md)

Semua yang dilakukan panel juga dapat dilakukan langsung dari server. Halaman ini mencantumkan perintah Artisan milik Shieldon, facade `Shieldon` untuk kode Anda sendiri, serta event yang dikirimkan oleh Shieldon.

## Perintah

| Perintah | |
|---|---|
| `shieldon:install [--force]` | Menerbitkan file konfigurasi dan file panel; menawarkan untuk menjalankan migrasi serta membuat Pemilik pertama. `--force` menimpa file konfigurasi yang pernah diterbitkan sebelumnya. |
| `shieldon:admin {task} [username]` | Mengelola akun panel: `create`, `password`, `delete`, `list`, `reset-2fa`. Lihat [Akun panel](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Memeriksa penyiapan; `--edge` juga meminta daftar ke setiap penyedia edge. Halaman Sistem pada panel menjalankan pemeriksaan yang sama. |
| `shieldon:ban {ip} [--seconds=]` | Memblokir suatu alamat, secara permanen atau sementara. CAPTCHA tidak dapat mencabut blokir ini. |
| `shieldon:unban {ip} [--keep-counters]` | Mencabut blokir dan memulai ulang hitungan alamat tersebut (`--keep-counters` mempertahankan hitungannya, sehingga klien yang masih melewati batas tetap diberi tantangan). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Menampilkan daftar aturan izin dan blokir yang tersimpan, dari yang terbaru (`--type`: `allow`, `deny`, atau `temporary_deny`; 50 per halaman). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Menghapus aturan yang kedaluwarsa, log lama, entri log audit lama, dan permintaan persetujuan lama; jadwalkan setiap hari. |
| `shieldon:migrate-config {path} [--dry-run]` | Mengonversi `config.json` dari versi 2.x menjadi pengaturan baru. Lihat [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Membuat file perangkap honeypot, menampilkan daftar perangkapnya (`--json`: daftar jalurnya, untuk build tanpa Vite), atau memeriksa apakah tidak ada rute yang menjawab salah satu perangkap. Lihat [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Mencetak urutan pemeriksaan yang sedang berlaku serta tahap yang diubah dari halaman Komponen aturan; `--reset` mengembalikannya ke `shieldon.stages`, setelah meminta konfirmasi (`--force` tanpa terminal). Lihat [Komponen aturan](rule-components.md). |
| `shieldon:alert-test` | Mengirim peringatan uji ke setiap saluran dan melaporkan hasil masing-masing. Lihat [Peringatan](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Mengirim blokir permanen ke firewall edge; jadwalkan perintah ini. Lihat [Firewall edge](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Memperbarui rentang IP yang diterbitkan oleh edge untuk preset proxy tepercaya, di database yang dibaca setiap server; jadwalkan setiap minggu. `--file` membaca file yang diunduh dari penyedia (service tags milik Azure); `--path` menulis file ke dalam suatu direktori sebagai gantinya, untuk PHP biasa. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban`, dan `shieldon:pipeline --reset` dicatat dalam [log audit](admin-panel.md).

## Facade

Tindakan yang sama dari kode:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

Facade ini juga memiliki `unban($ip, resetCounters: false)`, `allow($ip, seconds: ...)` untuk izin yang memiliki masa berlaku, `revokeAllow($ip)`, `resetCounters($ip)`, `settings()` (pengaturan yang sedang berlaku), `updateSettings($values, forget: [...])` untuk mengembalikan kunci ke nilai konfigurasinya, dan `prune($logDays)`.

`updateSettings()` menulis pengaturan secara langsung, tanpa [pemeriksaan urutan](rule-components.md) untuk kunci `pipeline.*`; serahkan pengaturan urutan pada panel dan `shieldon:pipeline`.

## Event

Setiap tindakan memicu sebuah event (`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) melalui event dispatcher Laravel, sehingga Anda dapat mendengarkannya seperti event lainnya. [fail2ban](fail2ban.md) menampilkan contoh listener yang mencatat setiap blokir permanen. Permintaan persetujuan agen memicu `Shieldon\Laravel\Events\ApprovalRequested`.

## Lihat juga

- [Instalasi](installation.md): perintah yang perlu dijalankan dan dijadwalkan.
- [Pengembangan lanjutan](extending.md).
