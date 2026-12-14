# Bekannte Einschränkungen

[Gesamte Dokumentation](README.md)

Was Shieldon 3.x nicht tut oder nur mit einem Kompromiss umsetzt, den Sie
kennen sollten, bevor Sie sich darauf verlassen.

- **Sperren gelten pro Adresse, Zählungen pro Netz.** Temporäre Sperren
  und Eskalation beziehen sich auf die einzelne IP-Adresse, während die
  Filter IPv6-Clients pro `/64` (`shieldon.ipv6_prefix`) zählen. Ein
  Client, der Adressen innerhalb seines `/64`-Netzes rotiert, löst die
  Filter sofort wieder aus, da der Zähler geteilt wird, aber jede neue
  Adresse erhält eine eigene Sperre. Sperren an das gesamte Netz zu
  knüpfen würde auch alle anderen Nutzer darin aussperren, und eine
  dauerhafte Sperre auf ein `/64`-Netz ist als Standard zu grob.
- **Die Firewall arbeitet nach dem Fail-Closed-Prinzip.** Fällt die
  Datenbank aus, schlagen Anfragen durch die Middleware fehl, statt
  ungeprüft durchgelassen zu werden (siehe [Installation](installation.md)).
- **DNS-Abfragen blockieren einen Worker.** Die Regeln für
  vertrauenswürdige Crawler und rDNS blockieren einen Worker, bis der
  Resolver antwortet. `config/shieldon.php` erläutert die Budgets und
  Caches, die sie begrenzen; halten Sie das Timeout des Resolvers kurz
  (etwa `options timeout:1 attempts:1` in `/etc/resolv.conf` oder einen
  lokalen Caching-Resolver).
- **Das MySQL-Upsert verwendet `VALUES(column)`**, das seit MySQL 8.0.20
  als veraltet gilt, aber weiterhin unterstützt wird, sodass MariaDB und
  MySQL 5.7 weiterhin funktionieren.
- **Im Panel erstellte Komponenten** können weder den Query-String noch
  den Request-Body lesen (ein `Visitor` hält keines von beiden).
- **Die Pipeline lässt sich nur im Panel verwalten.** Die REST-API und
  der MCP-Server lesen oder ändern die Pipeline noch nicht: Verwenden Sie
  die Seite [Regelkomponenten](rule-components.md) oder `shieldon:pipeline`.
- **Shieldon verändert niemals die eigene Firewall des Servers.** PHP darf
  nicht als root laufen, daher bleiben nftables und iptables bewusst
  unberührt. Um gesperrte Clients vor der Ausführung von PHP zu
  verwerfen, verwenden Sie die [Edge-Firewalls](edge-firewalls.md) oder
  [fail2ban](fail2ban.md) auf einem einzelnen, direkt erreichbaren
  Server.

## Siehe auch

- [CHANGELOG.md](../../../CHANGELOG.md).
