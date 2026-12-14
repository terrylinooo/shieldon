# Limitations connues

[Toute la documentation](README.md)

Ce que Shieldon 3.x ne fait pas, ou fait avec un compromis que vous devez
connaître avant de vous y fier.

- **Les bannissements sont par adresse, les compteurs par réseau.** Les
  bannissements temporaires et l'escalade s'appliquent par adresse IP, tandis
  que les filtres comptent les clients IPv6 par `/64` (`shieldon.ipv6_prefix`).
  Un client qui change d'adresse au sein de son `/64` déclenche de nouveau les
  filtres immédiatement, puisque le compteur est partagé, mais chaque nouvelle
  adresse reçoit son propre bannissement. Indexer les bannissements sur le
  réseau bannirait aussi toutes les personnes qui le partagent, et un
  bannissement permanent sur un `/64` est trop radical pour être un comportement
  par défaut.
- **Le pare-feu échoue en mode fermé (fail-closed).** Si la base de données est
  hors service, les requêtes traversant le middleware échouent au lieu de
  passer sans vérification (consultez [Installation](installation.md)).
- **Les résolutions DNS bloquent un worker.** Les règles de robots de confiance
  et de rDNS bloquent un worker jusqu'à ce que le résolveur réponde.
  `config/shieldon.php` explique les budgets et les caches qui les bornent ;
  gardez le délai d'expiration du résolveur court (par exemple
  `options timeout:1 attempts:1` dans `/etc/resolv.conf`, ou un résolveur local
  avec cache).
- **L'upsert MySQL utilise `VALUES(column)`**, déprécié depuis MySQL 8.0.20
  mais toujours pris en charge, afin que MariaDB et MySQL 5.7 continuent de
  fonctionner.
- **Les composants créés dans le panneau** ne peuvent pas lire la chaîne de
  requête ni le corps (un `Visitor` ne contient ni l'un ni l'autre).
- **Le pipeline est réservé au panneau.** L'API REST et le serveur MCP ne
  lisent ni ne modifient encore le pipeline : utilisez la page
  [Composants de règles](rule-components.md) ou `shieldon:pipeline`.
- **Shieldon ne modifie jamais le pare-feu du serveur lui-même.** PHP ne doit
  pas s'exécuter en tant que root ; nftables et iptables sont donc laissés
  intacts par conception. Pour rejeter les clients bannis avant l'exécution de
  PHP, utilisez les [pare-feux périphériques](edge-firewalls.md), ou
  [fail2ban](fail2ban.md) sur un serveur unique atteint directement.

## Voir aussi

- [CHANGELOG.md](../../../CHANGELOG.md).
