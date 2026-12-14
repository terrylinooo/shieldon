# Limitazioni note

[Tutta la documentazione](README.md)

Cosa Shieldon 3.x non fa, oppure fa con un compromesso che conviene
conoscere prima di farvi affidamento.

- **I ban sono per indirizzo, i conteggi per rete.** I ban temporanei e
  l'escalation sono per singolo indirizzo IP, mentre i filtri conteggiano
  i client IPv6 per `/64` (`shieldon.ipv6_prefix`). Un client che ruota
  gli indirizzi all'interno della propria `/64` fa scattare subito di
  nuovo i filtri, poiché il conteggio è condiviso, ma ogni nuovo
  indirizzo riceve un proprio ban. Basare i ban sulla rete vieterebbe
  anche tutti coloro che la condividono, e un ban permanente su una `/64`
  è troppo drastico come comportamento predefinito.
- **Il firewall fallisce in modalità closed.** Se il database non è
  raggiungibile, le richieste che passano dal middleware falliscono invece
  di proseguire senza controlli (consulta [Installazione](installation.md)).
- **Le ricerche DNS bloccano un worker.** Le regole per crawler
  attendibili e rDNS bloccano un worker finché il resolver non risponde.
  `config/shieldon.php` spiega i budget e le cache che le limitano;
  mantieni basso il timeout del resolver (per esempio
  `options timeout:1 attempts:1` in `/etc/resolv.conf`, oppure un resolver
  locale con cache).
- **L'upsert MySQL utilizza `VALUES(column)`**, deprecato da MySQL
  8.0.20 ma ancora supportato, così MariaDB e MySQL 5.7 continuano a
  funzionare.
- **I componenti creati nel pannello** non possono leggere la query string
  o il body (un `Visitor` non contiene nessuno dei due).
- **La pipeline è solo da pannello.** L'API REST e il server MCP non
  leggono né modificano ancora la pipeline: usa la pagina
  [Componenti delle regole](rule-components.md) oppure `shieldon:pipeline`.
- **Shieldon non modifica mai il firewall del server stesso.** PHP non
  deve essere eseguito come root, quindi nftables e iptables vengono
  lasciati intatti per scelta progettuale. Per scartare i client vietati
  prima dell'esecuzione di PHP, usa i [firewall edge](edge-firewalls.md),
  oppure [fail2ban](fail2ban.md) su un singolo server raggiunto
  direttamente.

## Vedi anche

- [CHANGELOG.md](../../../CHANGELOG.md).
