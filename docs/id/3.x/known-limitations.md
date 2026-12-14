# Keterbatasan yang diketahui

[Semua dokumentasi](README.md)

Hal-hal yang tidak dilakukan Shieldon 3.x, atau dilakukan dengan kompromi yang
perlu Anda ketahui sebelum mengandalkannya.

- **Pemblokiran berlaku per alamat, hitungan berlaku per jaringan.** Pemblokiran
  sementara dan eskalasi berlaku per alamat IP, sedangkan filter menghitung
  klien IPv6 per `/64` (`shieldon.ipv6_prefix`). Klien yang merotasi alamat
  di dalam `/64`-nya akan langsung memicu filter lagi, karena hitungannya
  dipakai bersama, tetapi setiap alamat baru mendapat pemblokirannya sendiri.
  Mengikat pemblokiran pada jaringan juga akan memblokir semua orang yang
  berbagi jaringan itu, dan pemblokiran permanen pada `/64` terlalu tumpul
  untuk dijadikan bawaan.
- **Firewall menerapkan fail-closed.** Jika basis data mati, permintaan yang
  melewati middleware akan gagal alih-alih lolos tanpa diperiksa (lihat
  [Instalasi](installation.md)).
- **Lookup DNS memblokir worker.** Aturan crawler tepercaya dan rDNS memblokir
  worker hingga resolver menjawab. `config/shieldon.php` menjelaskan anggaran
  dan cache yang membatasinya; jaga agar timeout resolver tetap singkat
  (misalnya `options timeout:1 attempts:1` di `/etc/resolv.conf`, atau gunakan
  resolver caching lokal).
- **Upsert MySQL menggunakan `VALUES(column)`**, yang sudah usang sejak MySQL
  8.0.20 tetapi masih didukung, agar MariaDB dan MySQL 5.7 tetap berjalan.
- **Komponen yang dibuat di panel** tidak dapat membaca query string maupun
  body (`Visitor` tidak menyimpan keduanya).
- **Pipeline hanya dapat diakses lewat panel.** REST API dan server MCP belum
  membaca atau mengubah pipeline: gunakan halaman
  [Komponen aturan](rule-components.md) atau `shieldon:pipeline`.
- **Shieldon tidak pernah mengubah firewall milik server sendiri.** PHP tidak
  boleh berjalan sebagai root, sehingga nftables dan iptables dibiarkan
  terpisah secara sengaja. Untuk menjatuhkan klien yang diblokir sebelum PHP
  berjalan, gunakan [edge firewall](edge-firewalls.md), atau
  [fail2ban](fail2ban.md) pada satu server yang diakses langsung.

## Lihat juga

- [CHANGELOG.md](../../../CHANGELOG.md).
