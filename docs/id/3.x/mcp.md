# Agen AI dan MCP

[Semua dokumentasi](README.md)

Shieldon menyediakan server [MCP](https://modelcontextprotocol.io) (Model Context Protocol) di `{panel.path}/mcp` (`/shieldon/mcp`), sehingga agen AI seperti Claude Code, atau klien MCP lainnya, dapat melihat apa yang diblokir firewall beserta alasannya, dan—jika Anda mengizinkannya—memblokir atau membuka blokir suatu alamat maupun mengirim blokir ke firewall edge. Agen masuk menggunakan kunci API, kunci yang sama seperti [REST API](api.md), dan tidak dapat melakukan lebih dari cakupan kunci tersebut. Halaman ini membahas cara mengaktifkan server, membuat kunci untuk agen, tool yang tersedia, persetujuan, batasan keras, dan cara menghubungkan klien.

## Mengaktifkannya

Server ini dibangun di atas paket resmi [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`), yang disarankan Shieldon tetapi tidak diwajibkan:

```bash
composer require laravel/mcp
```

Dengan paket tersebut terpasang, endpoint akan tersedia; tanpanya, atau dengan `SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), rute `/mcp` tidak akan ada sama sekali. Jalankan `php artisan migrate` setelah memperbarui Shieldon: permintaan yang menunggu persetujuan disimpan di `shieldon_approvals`, dan tabel kunci mendapat dua kolom tambahan.

Rute ditentukan saat rute didaftarkan. Jika aplikasi meng-cache rute (`php artisan route:cache` atau `optimize`, seperti pada sebagian besar deployment), jalankan kembali perintah itu setelah memasang `laravel/mcp` atau mengubah `SHIELDON_MCP_ENABLED`; jika konfigurasi di-cache, jalankan `php artisan config:clear` (atau `config:cache`) terlebih dahulu setelah mengubah `.env`. Halaman Kunci API dan halaman Sistem di panel melaporkan status endpoint berdasarkan rute yang di-cache tersebut, sehingga tidak pernah menyatakan siap apabila rutenya belum ada ("tidak ada di cache route").

Seperti REST API, endpoint ini bersifat stateless: tanpa sesi, cookie, atau token CSRF, menggunakan kunci pada setiap permintaan (`Authorization: Bearer shd_...`), memakai batas laju per menit milik kunci tersebut, dan tidak tersedia dalam mode gate karena kunci tidak ada di sana. `shieldon.mcp.middleware` berjalan sebelum kunci diperiksa.

## Di dalam panel

Halaman **Kunci API** di panel memiliki kartu **Hubungkan agen AI (MCP)** (tombol di bagian atas halaman melompat langsung ke sana). Kartu ini menampilkan:

- URL endpoint instalasi ini, yang dibentuk dari alamat akses panel serta `shieldon.panel.path` (dan `shieldon.panel.domain`);
- apakah server sudah siap, dinonaktifkan dengan `SHIELDON_MCP_ENABLED=false`, menunggu `laravel/mcp` (beserta baris `composer require` yang perlu dijalankan), atau belum ada di rute yang di-cache;
- kunci yang disarankan (di bawah), tool beserta cakupan yang dibutuhkan masing-masing, serta perintah Claude Code dan blok `mcpServers` untuk disalin, dengan `shd_YOUR_KEY` sebagai pengganti kunci.

Tepat setelah kunci dibuat, perintah dan blok yang sama ditampilkan dengan kunci baru yang sudah terisi. Itu satu-satunya kesempatan: Shieldon hanya menyimpan hash kunci, sehingga setelah kartu ditutup, kunci tidak dapat ditampilkan lagi.

Tab **MCP** pada **Dokumentasi API** di panel (tautan di kanan atas, `api_keys:view`) merupakan referensinya: endpoint dan status ketersediaannya, transport (Streamable HTTP) dan header kunci, penyiapan klien, pengaman dan batasan keras, instruksi yang diberikan server kepada agen, serta setiap tool lengkap dengan judul, deskripsi, parameter (nama, tipe, wajib atau tidak, deskripsi), cakupan yang dibutuhkan, apakah tool menulis data, `dry_run`, dan persetujuan. Halaman ini dibangun dari definisi tool milik server itu sendiri (`Shieldon\Laravel\Enums\McpTool`, daftar yang didaftarkan server), sehingga daftar tool dan parameternya tetap ditampilkan bahkan sebelum `laravel/mcp` terpasang, sekaligus menyebutkan apa yang kurang. Daftar parameter memerlukan Laravel 12.41 atau lebih baru; tab ini memberi tahu jika berjalan pada Laravel yang lebih lama. Tab tampil dalam bahasa panel; teks yang dibaca agen tetap berbahasa Inggris.

## Membuat kunci untuk agen

Buat kunci di halaman [Kunci API](api.md) pada panel, seperti halnya untuk skrip:

1. Beri nama sesuai agen dan tempatnya berjalan ("Claude Code on Ada's laptop"), agar log audit dan halaman Persetujuan mencatat siapa yang meminta.
2. Centang hanya cakupan yang dibutuhkan tool yang Anda inginkan (di bawah). Izin lihat sudah tercentang sejak awal, sehingga kunci baru hanya membaca kecuali Anda memberinya lebih.
3. Biarkan **Penulisan memerlukan persetujuan manusia** tetap tercentang (nilai default). Blokir, buka blokir, dan sinkronisasi dari agen kemudian menunggu di halaman Persetujuan sampai ada yang menyetujuinya.
4. Buat masa berlakunya singkat, tambahkan alamat asal penggunaannya jika alamatnya tetap, dan atur **Blokir per jam** lebih rendah dari nilai default bila diinginkan.

Konfigurasi yang disarankan adalah kunci yang dapat membaca, ditambah `rules:create` (serta `rules:delete` atau `edge:sync` jika dibutuhkan) dengan persetujuan aktif: agen melakukan investigasi sendiri dan mengusulkan perubahan, lalu manusia yang memutuskan. Hapus centang persetujuan hanya untuk agen yang benar-benar Anda percaya untuk bertindak sendiri, dan bahkan saat itu batasan keras di bawah tetap berlaku.

Kunci yang penulisannya memerlukan persetujuan hanya bisa membaca di REST API: antrean persetujuan adalah milik server MCP, sehingga kunci yang sama tidak dapat mengakali persetujuan melalui `curl`. Upaya penulisan di sana akan ditolak dengan kode 403, `error.approval_required: true`, beserta pesan yang menjelaskannya.

## Tool

| Tool | Kegunaan | Cakupan |
|---|---|---|
| `get_dashboard` | Apa yang diblokir firewall dalam sehari terakhir dan beberapa hari terakhir, aturan yang tersimpan, serta konfigurasinya | `dashboard:view` |
| `search_logs` | Log firewall, terbaru lebih dulu, difilter berdasarkan alamat, tindakan, alasan, dan waktu, per halaman | `logs:view` |
| `list_rules` | Aturan izin dan blokir yang tersimpan, beserta kedaluwarsa dan statusnya di edge | `rules:view` |
| `check_ip` | Posisi suatu alamat saat ini, dan apakah suatu kunci boleh memblokirnya | `rules:view` |
| `explain_ip` | Mengapa suatu alamat diblokir: aturannya (oleh siapa atau filter mana, sejak kapan, hingga kapan) dan entri log terbarunya, dirangkum dalam satu kalimat | `rules:view`, `logs:view` |
| `get_edge_status` | Firewall edge, masalah penyiapannya, dan sinkronisasi terakhirnya (tidak pernah menampilkan kredensial) | `edge:view` |
| `ban_ip` | Memblokir alamat yang belum memiliki aturan, selama `seconds` atau permanen | `rules:create` |
| `unban_ip` | Mencabut blokir, dan mengatur ulang hitungan filter dari awal kecuali `reset_counters` bernilai `false` | `rules:delete` |
| `sync_edge` | Mengantrekan sinkronisasi blokir permanen ke firewall edge sekarang | `edge:sync` |

Server hanya menampilkan tool yang boleh digunakan oleh kunci tersebut, dan memeriksa cakupannya kembali pada setiap panggilan ketika izin akun pemiliknya berkurang. Tool-tool ini memanggil controller dan Core Action milik panel sendiri, sehingga agen membaca hal yang sama dengan yang ditampilkan panel dan setiap perubahan melewati pemeriksaan yang sama.

### Tool penulisan

Setiap tool penulisan menerima:

- `dry_run`: `true` menjawab apa yang akan dilakukan panggilan tersebut (`would`), apakah akan menunggu persetujuan, dan—untuk pemblokiran—berapa sisa blokir yang dimiliki kunci pada jam ini, tanpa mengubah apa pun. Tidak ada yang dicatat ke log untuk uji coba (dry run).
- `note`: alasannya, dengan kata-kata agen sendiri (maksimal 500 karakter), yang ditampilkan kepada orang yang menyetujuinya.

Jawabannya adalah `status: "done"` disertai apa yang telah dilakukan, atau—untuk kunci yang penulisannya memerlukan persetujuan—`status: "pending"` disertai ID permintaan dan waktu kedaluwarsanya: belum ada yang terjadi, dan agen tidak perlu meminta lagi.

Penolakan (batasan keras, alamat yang sudah memiliki aturan, tidak ada blokir untuk dicabut, tidak ada firewall edge yang aktif) menghasilkan galat tool dengan pesan yang dapat ditindaklanjuti agen.

## Persetujuan

![Halaman Persetujuan: permintaan tertunda dari kunci API agen AI, masing-masing menampilkan usulan perubahan, catatan agen, kunci yang digunakan, kapan dan dari mana permintaan berasal, kapan kedaluwarsa, serta tombol untuk menyetujui atau menolak.](../../images/panel-approvals.png)

Halaman Persetujuan pada panel (`approvals:view`) menampilkan apa yang diminta agen: perubahannya dalam kalimat jelas, catatan agen, kunci, kapan dan dari mana permintaan diajukan, serta kapan permintaan kedaluwarsa. Menyetujui permintaan (`approvals:update` serta izin perubahan itu sendiri, sehingga tidak ada yang dapat menyetujui hal yang tidak boleh dilakukannya sendiri) langsung menerapkan perubahan tersebut dan mencatatnya atas nama orang yang menyetujui; menolaknya tidak melakukan apa-apa. Setiap permintaan hanya diputuskan satu kali. Peran bawaan Operator dan Admin dapat menyetujui; Viewer dapat melihat daftarnya.

Tidak ada yang perlu memantau halaman ini terus-menerus: setiap permintaan langsung dikirim ke [saluran peringatan](alerts.md) saat masuk, dengan menyebutkan kunci, perubahan, alamat, dan catatan agen, disertai tautan ke halaman tersebut. Ini adalah peristiwa `approval_requested` yang aktif secara default; hapus dari `notifications.events` (di konfigurasi atau halaman Pengaturan) untuk menghentikannya. Peringatan ini tidak dibatasi (throttled), karena setiap permintaan menunggu keputusan. Tautannya berada di bawah `app.url`, jadi sertakan subdirektori apa pun tempat aplikasi disajikan. Setiap permintaan juga memicu `Shieldon\Laravel\Events\ApprovalRequested`, untuk listener Anda sendiri. Tanpa saluran yang dikonfigurasi, tidak ada yang terkirim dan permintaan bisa kedaluwarsa tanpa terlihat, jadi siapkan satu saluran sebelum membagikan kunci dengan persetujuan aktif.

Satu kunci maksimal dapat memiliki 50 permintaan yang menunggu sekaligus (satu permintaan yang diputuskan atau kedaluwarsa membebaskan tempatnya), dihitung di bawah lock sehingga permintaan yang dikirim bersamaan tidak dapat melewatinya. Lock berada di cache store pengaturan, yang harus dibagikan oleh setiap server: redis atau database (file hanya untuk satu host; jangan pernah array).

Sebelum permintaan yang disetujui dijalankan, pemeriksaan dilakukan sekali lagi: kunci harus masih ada, belum kedaluwarsa dan masih memegang cakupan, dan perubahannya harus masih memungkinkan, termasuk batasan keras. Jika tidak, permintaan ditandai gagal, tidak ada yang dilakukan, dan halaman menampilkan alasannya. Permintaan yang tidak diputuskan dalam `shieldon.mcp.approval_minutes` (1440, satu hari) akan kedaluwarsa. `shieldon:prune` menghapus permintaan yang sudah diputuskan atau kedaluwarsa lebih dari `shieldon.mcp.approval_retention_days` (30) hari yang lalu; log audit tetap menyimpan keputusannya.

## Batasan keras

Tidak ada kunci, cakupan, atau persetujuan yang bisa melewati batasan ini, baik di server MCP maupun di REST API. Kunci tidak pernah boleh memblokir:

- rentang privat atau cadangan (RFC 1918, loopback, link-local, dokumentasi, serta rentang keperluan khusus lainnya, IPv4 dan IPv6);
- alamat di dalam `shieldon.edge.never_block`: alamat server itu sendiri, load balancer-nya, kantor;
- alamat yang diizinkan, baik di daftar izin pada pengaturan maupun sebagai aturan izin;
- crawler tepercaya, yaitu crawler mesin pencari atau jejaring sosial yang diverifikasi melalui DNS (`TrustedBotRule`), apa pun nilai `edge.skip_trusted_bots`.

Jika daftar-daftar tersebut tidak dapat dibaca, setiap pemblokiran menggunakan kunci akan ditolak sampai daftar dapat dibaca kembali. Selain itu, setiap kunci maksimal melakukan `shieldon.api.bans_per_hour` (20) blokir per jam, atau jumlah yang diberikan kepadanya (0 hingga 1000; 0 berarti tidak boleh memblokir); jika terlampaui, pemblokiran ditolak sampai jam tersebut berakhir (429 dengan `Retry-After` pada REST API). Uji coba (dry run) tidak dihitung. Jika persetujuan aktif, setiap pemblokiran dihitung saat diajukan, baik nantinya disetujui, ditolak, maupun dibiarkan kedaluwarsa: batas ini juga membatasi seberapa banyak blokir yang dapat diusulkan agen. Manusia yang memblokir langsung di panel tidak tunduk pada batasan ini: mereka melihat sendiri apa yang mereka blokir.

`check_ip` memberi tahu agen sebelumnya apakah suatu alamat dilindungi (`never_banned_by_keys`), sehingga agen tidak perlu mencobanya.

## Log audit

Setiap perubahan yang dilakukan melalui server MCP dicatat dalam [log audit](admin-panel.md) sebagai tindakan yang dilakukan menggunakan kunci tersebut (ID publik, nama, dan akunnya): pemblokiran, buka blokir, atau sinkronisasi itu sendiri, setiap permintaan persetujuan (`approvals.request`), serta setiap pemblokiran yang ditolak oleh batasan keras (`rules.ban_refused`). Keputusan dicatat atas nama orang yang membuatnya (`approvals.approve`, `approvals.reject`, `approvals.approve_failed`), dan perubahan yang dilakukan oleh persetujuan menyebutkan permintaan asalnya.

## Menghubungkan klien

Endpoint ini berbicara menggunakan transport Streamable HTTP milik MCP. Gunakan HTTPS di luar mesin Anda sendiri: kunci dikirim di dalam header.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Atau di file `.mcp.json` proyek, membaca kunci dari variabel lingkungan agar tetap berada di luar repositori:

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Klien lain.** Klien MCP mana pun yang mendukung Streamable HTTP dan dapat mengirim header bekerja dengan cara yang sama: URL di atas dan `Authorization: Bearer shd_...`. Klien yang hanya mendukung stdio dapat menjangkaunya melalui bridge seperti `mcp-remote` (header diteruskan melalui variabel lingkungan, tanpa spasi setelah titik dua, karena sebagian klien memecah argumen pada spasi):

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Setelah itu tanyakan, misalnya: "Why was 203.0.113.7 blocked yesterday?" atau "Look at what was blocked in the last hour and propose bans for the worst offenders." Dengan persetujuan aktif, blokir yang diusulkan muncul di halaman Persetujuan untuk Anda setujui.

## Menjaga keamanan kunci

- Perlakukan kunci seperti kata sandi: simpan di variabel lingkungan atau secret store, jangan pernah di file yang di-commit. Awalan `shd_` memungkinkan pemindai rahasia mendeteksi kunci yang bocor; cabut di halaman Kunci API dan kunci langsung berhenti bekerja.
- Satu kunci untuk satu agen dan satu mesin, sehingga mencabut satu kunci hanya menghentikan agen tersebut dan log audit dapat membedakannya.
- Agen membaca teks yang tidak tepercaya (jalur log, user agent); dengan persetujuan aktif, prompt injection di dalam log paling banter hanya dapat mengusulkan perubahan yang kemudian dibaca oleh manusia.

## Lihat juga

- [REST API](api.md): kunci dan tindakan yang sama melalui HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog): bagaimana katalog tool dan dokumentasi API dibangun, bagi kontributor.
