# Cookie JavaScript

[Semua dokumentasi](README.md)

`CookieFilter` menantang klien yang tidak menjalankan JavaScript. Halaman ini
membahas cara mengaktifkannya, skrip yang menyetel cookie, permintaan mana saja
yang membawanya (AJAX, aplikasi satu halaman / single-page app, host lain,
klien API), dan apa yang tidak dapat dihentikan oleh filter ini. Filter ini
nonaktif secara bawaan.

## Mengaktifkannya

1. Hapus komentar pada `Filters\CookieFilter::class` di `stages` pada
   `config/shieldon.php` (atau aktifkan di halaman
   [Komponen aturan](rule-components.md) pada panel).
2. Letakkan komponen berikut di dalam `<head>` pada tata letak yang digunakan
   setiap halaman yang dilindungi, sebelum `@vite` dan skrip Anda sendiri:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Komponen ini mencetak satu skrip inline yang menyetel cookie selama 30 hari:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

Browser kemudian mengirim cookie tersebut pada setiap permintaan ke host yang
sama, termasuk panggilan `fetch` dan XHR dari halaman, sehingga semuanya
lolos. Permintaan tanpa cookie dihitung per klien: sebanyak
`filters.cookie.limit` (5) permintaan dalam `filters.cookie.window` detik (satu
jam) akan lolos, karena kunjungan pertama belum memiliki cookie; permintaan
berikutnya akan ditantang, dan klien diblokir seperti pengunjung lain yang
ditantang.

## AJAX dan API

Yang menentukan adalah apakah klien menjalankan skrip tersebut, bukan apakah
permintaannya berupa AJAX:

| Permintaan | Memiliki cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire dari halaman yang mencetak skrip | Ya, pada host yang sama. |
| Aplikasi satu halaman (SPA) yang HTML-nya tidak dirender oleh Laravel, pada host yang sama | Hanya jika aplikasi menyetel cookie-nya sendiri (di bawah). |
| Front-end di host lain (`app.example.com` memanggil `api.example.com`) | Tidak: cookie hanya disetel untuk host halaman tersebut. |
| curl, aplikasi seluler, webhook, server lain, klien API | Tidak. |

Klien tanpa cookie akan ditantang setelah mencapai `limit` permintaan; klien
yang meminta JSON mendapat respons 403 `{"message", "action": "challenge"}`,
yang tidak dapat diselesaikan oleh klien API. Oleh karena itu, jauhkan rute
untuk klien semacam itu dari middleware `shieldon`: menambahkannya ke grup
`web` sudah mengecualikan `routes/api.php`. Semua stage berlaku untuk setiap
rute tempat middleware berjalan, sehingga filter ini tidak dapat dimatikan
hanya untuk sebagian rute saja.

## Front-end yang tidak dirender oleh Blade

Front-end yang tidak dirender oleh Blade menyetel cookie yang sama sebelum
permintaan pertamanya, menggunakan nama dan nilai dari `filters.cookie.name`
dan `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Yang tidak dihentikan oleh filter ini

Cookie ini tidak membawa rahasia dan tidak bisa memakai `HttpOnly`, karena
JavaScript yang menulisnya. Bot yang menyetelnya secara manual akan lolos:
filter ini hanya menyaring klien yang tidak menjalankan skrip sama sekali, dan
filter frekuensi tetap menghitung semua pengunjung.

Tanpa Laravel, cetak `$cookieFilter->script($nonce)` alih-alih komponen Blade.

## Lihat juga

- [Cara kerja](how-it-works.md): filter lainnya.
- [Driver CAPTCHA](captcha.md): apa yang dilihat klien saat ditantang.
