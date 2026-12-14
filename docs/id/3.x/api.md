# REST API

[Semua dokumentasi](README.md)

Sebuah REST API di bawah `{panel.path}/api/v1` (`/shieldon/api/v1`) memungkinkan skrip dan agen membaca serta mengubah hal-hal yang ditangani panel. Halaman ini membahas pembuatan kunci, cara memanggil API, paginasi dan galat, batasannya, dokumen OpenAPI, serta dokumentasi API di dalam panel. Agen AI juga dapat menggunakan kunci yang sama melalui [server MCP](mcp.md).

## Cakupan API

API dapat membaca dan mengubah dasbor, aturan, log, firewall edge (status, sinkronisasi, uji koneksi, daftar blokir), pengaturan yang sedang berlaku (hanya-baca), log audit, serta laporan [halaman Sistem](admin-panel.md) (`GET /system`, hanya-baca, tanpa pemeriksaan jaringan). API ini menggunakan kunci API, tidak pernah menggunakan sesi: tanpa cookie, tanpa token CSRF.

Akun, kunci API, pengaturan, dan kredensial edge hanya dapat diubah melalui panel. Di sana, mengubah pengaturan memerlukan `settings:update`; mengelola akun, membuat kunci, mengubah kredensial edge, serta perubahan pipeline yang melonggarkan perlindungan juga meminta konfirmasi kata sandi (atau kode) lagi ([mode sudo](panel-accounts.md)). Pipeline dan komponen aturan belum tersedia di API.

Atur `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) untuk menonaktifkan API; jika rute di-cache, jalankan `php artisan route:cache` lagi. `shieldon.api.middleware` berjalan sebelum kunci diperiksa. Kunci terikat pada akun bawaan panel, sehingga dalam mode gate, API dan halaman Kunci API tidak tersedia.

## Kunci

![Halaman Kunci API: tombol untuk menghubungkan agen AI atau membuat kunci, tabel kunci beserta akun, cakupan dan batasannya, masa berlaku dan penggunaan terakhir, serta kartu endpoint server MCP.](../../images/panel-api-keys.png)

Buat kunci di halaman Kunci API pada panel (`api_keys:create`; meminta kata sandi Anda lagi setelah 15 menit). Berikan nama, masa berlaku (90 hari kecuali Anda memilih yang lain, `shieldon.api.key_days`, maksimal `shieldon.api.max_key_days`, 365; hanya Pemilik yang dapat membuat kunci yang tidak pernah berakhir), secara opsional alamat atau rentang CIDR asal penggunaannya serta batas laju per menitnya sendiri (maksimal `shieldon.api.max_rate_limit`, 1.000), lalu centang cakupannya. Hanya izin yang Anda pegang sendiri yang dapat dicentang, dan sejak awal hanya izin lihat (`view`) yang tercentang, sehingga kunci hanya bisa membaca kecuali Anda memberinya izin lebih. Kunci yang dibuat untuk agen juga dapat diatur agar penulisannya memerlukan persetujuan manusia; lihat [Agen AI dan MCP](mcp.md).

Kunci ditampilkan satu kali saja, disertai tombol salin: `shd_` diikuti ID kunci, lalu rahasianya. Shieldon hanya menyimpan hash SHA-256 dari rahasia tersebut, sehingga kunci yang hilang tidak dapat dilihat kembali; buat kunci baru dan cabut yang lama. Awalan `shd_` memudahkan pemindai rahasia mendeteksi kunci yang bocor (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Sebuah kunci tidak pernah bisa melakukan lebih dari akun pemiliknya: izin akun dibaca pada setiap permintaan, sehingga kunci langsung kehilangan cakupan begitu akunnya kehilangan izin tersebut. Kunci yang tidak pernah berakhir akan berhenti bekerja begitu akunnya bukan lagi Pemilik. Menghapus akun ikut mencabut seluruh kuncinya. Halaman ini mencantumkan setiap kunci beserta akunnya, cakupannya (dan sisa cakupan yang masih aktif ketika akunnya kehilangan sebagian izin), masa berlaku, dan penggunaan terakhir (waktu dan alamat); mencabut kunci (`api_keys:delete`) akan langsung menghentikannya.

Pembuatan, pencabutan, dan setiap perubahan yang dilakukan dengan kunci dicatat ke dalam [log audit](admin-panel.md), di bawah nama kunci beserta akunnya; demikian pula kunci yang ditolak (rahasia salah, kedaluwarsa, berasal dari alamat yang tidak diizinkan, atau kunci tanpa masa berakhir yang akunnya bukan lagi Pemilik).

## Memanggil API

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Paginasi dan galat

Daftar menerima `page` dan `per_page` (maksimal 100) dan mengembalikan `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`. Setiap galat memiliki satu bentuk yang sama, apa pun penyebabnya:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Status | Kapan |
|---|---|---|
| `unauthenticated` | 401 | Tanpa kunci, atau kunci ditolak. |
| `forbidden` | 403 | Kunci tidak memiliki `permission` yang disebutkan dalam respons. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Disertai header `Allow` yang menyebutkan metode yang diterima jalur tersebut. |
| `conflict` | 409 | Alamat tersebut sudah memiliki aturan. |
| `invalid` | 422 | Disertai `fields`. |
| `throttled` | 429 | Disertai `retry_after`. |
| `server_error` | 500 | Exception tidak pernah ditampilkan. |

## Batasan

- Setiap kunci dapat mengirim `shieldon.api.rate_limit` (60) permintaan per menit kecuali diberi batasnya sendiri; respons menyertakan `X-RateLimit-Limit` dan `X-RateLimit-Remaining`.
- Alamat yang mengirim 20 kunci tertolak dalam satu menit akan ditolak sepanjang sisa menit tersebut.
- Pemblokiran yang dibuat dengan kunci tunduk pada [batasan keras](mcp.md) milik server MCP: ditolak dengan `invalid` dan `refusal` yang menjelaskan alasannya (`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`), atau `throttled` dengan `refusal: "limit"` jika melewati batas blokir per jam milik kunci tersebut (`shieldon.api.bans_per_hour`, 20, kecuali kunci diberi batasnya sendiri).
- Kunci yang penulisannya memerlukan persetujuan manusia hanya bisa membaca di sini: upaya penulisan apa pun akan menghasilkan `forbidden` dengan `approval_required: true` (lakukan melalui server MCP, atau gunakan kunci tanpa persetujuan).

## Dokumen OpenAPI

Dokumen OpenAPI 3.1 disajikan di `/shieldon/api/v1/openapi.json` (menggunakan kunci) dan disimpan di [openapi.json](../../3.x/openapi.json); setiap operasi menyebutkan izinnya pada `x-shieldon-permission`.

## Di dalam panel

![Halaman Dokumentasi API: tab REST API dengan URL dasar instalasi ini, tombol unduh OpenAPI, header autentikasi, dan parameter paginasi.](../../images/panel-api-docs.png)

Tautan **Dokumentasi API** di kanan atas panel (untuk akun dengan `api_keys:view`) membuka dokumen yang sama, dibaca langsung di panel: tab **REST API**-nya menampilkan URL dasar instalasi ini dan status aktif API, cara melakukan autentikasi, bentuk galat dan paginasi, lalu setiap endpoint per tag beserta cakupan yang dibutuhkan, parameter, body, dan responsnya, serta contoh curl dengan `shd_YOUR_KEY` sebagai pengganti kunci, ditambah tombol **Unduh openapi.json**. Tidak ada apa pun di halaman ini yang mengirim permintaan. Halaman tampil dalam bahasa panel; dokumen yang diunduh tetap berbahasa Inggris. Panel membacanya dari `GET {panel.path}/api/docs/openapi.json` menggunakan sesinya, dibangun oleh `OpenApi::document()` yang sama dengan salinan milik API dan salinan di repositori, dengan URL instalasi ini sebagai servernya. Tab **MCP** dijelaskan di [Agen AI dan MCP](mcp.md).

## Lihat juga

- [Agen AI dan MCP](mcp.md): kunci yang sama, untuk agen AI.
- [Akun panel](panel-accounts.md): izin yang menjadi sumber cakupan kunci.
