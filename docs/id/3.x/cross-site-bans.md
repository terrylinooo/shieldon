# Memblokir permintaan yang dibuat untuk situs lain

[Semua dokumentasi](README.md)

[Honeypot](honeypot.md) dan [pemeriksaan pemindai](scanner-probes.md)
memblokir klien karena meminta URL yang tidak pernah diminta oleh pengunjung
situs Anda. Halaman ini menjelaskan mengapa permintaan yang dibuat browser
untuk situs lain ditolak tetapi tidak diblokir secara bawaan, apa yang
ditangkap oleh sakelar yang ikut memblokir permintaan tersebut, dan apa
risikonya.

## Risikonya

Kedua jenis URL tersebut bersifat publik, sehingga siapa saja dapat menaruhnya
di sebuah halaman: sebuah `<img src="https://your-site/.env">` di forum akan
membuat browser setiap pembaca memintanya, dari alamat pembaca tersebut.
Memblokir permintaan semacam itu memungkinkan halaman mana pun memblokir
pengunjung Anda.

## Apa yang dikirim browser

Browser menyatakan asal permintaan melalui `Sec-Fetch-Site`:

| Nilai | Permintaan |
|---|---|
| `same-origin` | Dari halaman Anda sendiri. |
| `none` | Alamat yang diketik langsung, atau bookmark. |
| `same-site` | Dari origin lain pada situs yang sama (subdomain saudara). |
| `cross-site` | Dari situs lain mana pun. |

Secara bawaan, permintaan yang dibuat untuk situs atau origin lain
(`cross-site` atau `same-site`) ditolak dan dicatat, tetapi tidak memblokir
siapa pun. Setiap stage memiliki sakelar untuk memblokir permintaan tersebut
juga: `honeypot.ban_cross_site` dan `probes.ban_cross_site` (*Ban requests
made for other sites* pada kartu stage di halaman
[Komponen aturan](rule-components.md)), yang keduanya mati secara bawaan.

## Sakelarnya

- **Mati** (bawaan): tidak ada orang yang bisa membuat pengunjung Anda
  diblokir dengan menyematkan URL tersebut. Namun, header ini bergantung pada
  pengakuan klien, sehingga pemindai yang mengirim `Sec-Fetch-Site: cross-site`
  pada setiap permintaan akan ditolak setiap kali tetapi tidak pernah diblokir.
- **Nyala**: pemindai tersebut diblokir, begitu pula setiap pengunjung yang
  browsernya dibuat oleh suatu halaman untuk meminta URL tersebut (melalui
  gambar, link ping, prefetch, atau tautan yang diikuti), di situs mana pun,
  selama halaman tersebut masih ada.

Sakelar ini hanya menangkap pemindai naif yang memalsukan `cross-site`.
Pemindai yang mengirim nilai seperti alamat yang diketik langsung
(`Sec-Fetch-Site: none` dengan `Sec-Fetch-Dest: document`) ditolak dan
dicatat setiap kali tetapi tidak pernah diblokir, bagaimanapun pengaturan
sakelar tersebut: seseorang yang menempelkan URL secara manual mengirim header
yang sama.

## Mengapa ada dua sakelar

Sakelar tersebut dipisahkan karena taruhannya berbeda. Jalur pemeriksaan
pemindai (probe) diketahui semua orang, sehingga halaman mana pun dapat
menyematkannya. Jebakan honeypot tersembunyi di dalam skrip Anda, dan sebuah
halaman harus membaca bundel Anda untuk menemukannya terlebih dahulu; menyalakan
sakelar honeypot biayanya jauh lebih rendah. Biarkan sakelar pemeriksaan
pemindai tetap mati kecuali pemindai semacam itu mengganggu Anda lebih besar
daripada risiko tersebut.

Browser yang terlalu lama untuk mengirim `Sec-Fetch-*` (Safari sebelum 2023)
tetap akan diblokir dalam kedua kondisi, seperti pemindai.

## Lihat juga

- [Honeypot](honeypot.md): permintaan lain yang ditolak honeypot tanpa
  pemblokiran.
- [Pemeriksaan pemindai](scanner-probes.md).
