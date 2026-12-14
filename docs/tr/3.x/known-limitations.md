# Bilinen sınırlamalar

[Tüm dokümantasyon](README.md)

Shieldon 3.x'in yapmadıkları veya güvenmeden önce bilmeniz gereken bir
ödünleşimle yaptıkları.

- **Yasaklamalar adres başına, sayımlar ağ başınadır.** Geçici
  yasaklamalar ve kademeli yükseltme IP adresi başına uygulanırken,
  filtreler IPv6 istemcilerini `/64` (`shieldon.ipv6_prefix`) başına
  sayar. Kendi `/64` ağı içinde adres döndüren bir istemci, sayım
  paylaşıldığı için filtreleri hemen yeniden tetikler; ancak her yeni
  adres kendi yasağını alır. Yasaklamaları ağa bağlamak o ağı paylaşan
  herkesi de yasaklardı ve bir `/64` üzerinde kalıcı bir yasaklama
  varsayılan olmak için fazlasıyla kabadır.
- **Güvenlik duvarı kapalı başarısız olur (fail closed).** Veritabanı
  çökmüşse, ara katman yazılımından geçen istekler denetlenmeden geçmek
  yerine başarısız olur ([Kurulum](installation.md) sayfasına bakın).
- **DNS aramaları bir işçiyi engeller.** Güvenilir tarayıcı ve rDNS
  kuralları, çözümleyici yanıt verene kadar bir işçiyi bloke eder.
  `config/shieldon.php` bunları sınırlayan bütçeleri ve önbellekleri
  açıklar; çözümleyicinin zaman aşımını kısa tutun (örneğin
  `/etc/resolv.conf` içinde `options timeout:1 attempts:1` veya yerel bir
  önbellekleme çözümleyicisi).
- **MySQL ekle-güncelle (upsert) işlemi `VALUES(column)` kullanır**; bu
  ifade MySQL 8.0.20'den beri kullanımdan kaldırılmıştır ancak hâlâ
  desteklenmektedir, böylece MariaDB ve MySQL 5.7 çalışmaya devam eder.
- **Panelde oluşturulan bileşenler** sorgu dizesini (query string) veya
  gövdeyi (body) okuyamaz (bir `Visitor` ikisini de tutmaz).
- **Ardışık düzen (pipeline) yalnızca paneldendir.** REST API ve MCP
  sunucusu henüz ardışık düzeni okumaz veya değiştirmez:
  [Kural bileşenleri](rule-components.md) sayfasını veya
  `shieldon:pipeline` komutunu kullanın.
- **Shieldon sunucunun kendi güvenlik duvarını hiçbir zaman değiştirmez.**
  PHP root olarak çalışmamalıdır; bu nedenle nftables ve iptables
  tasarım gereği kendi hâline bırakılır. Yasaklı istemcileri PHP
  çalışmadan önce düşürmek için [uç güvenlik duvarlarını](edge-firewalls.md)
  veya doğrudan erişilen tek bir sunucuda [fail2ban](fail2ban.md) kullanın.

## Ayrıca bakınız

- [CHANGELOG.md](../../../CHANGELOG.md).
