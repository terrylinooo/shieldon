# Edge-Firewalls

[Gesamte Dokumentation](README.md)

Shieldon entscheidet, wer gesperrt wird; eine Edge-Firewall (Cloudflare,
AWS WAF, Google Cloud Armor, Azure WAF) kann diese Clients verwerfen,
noch bevor sie den Server erreichen. Diese Seite behandelt, was
übertragen wird und was niemals übertragen wird, die Einrichtung in
Laravel und auf der Seite Edge-Firewalls im Panel, Einrichtung und Limits
jedes Anbieters sowie das Auslesen der echten Client-Adresse hinter einer
Edge. Außerhalb von Laravel siehe [Ohne Laravel](without-laravel.md); zum
Design der Synchronisierung siehe [EDGE.md](../../3.x/design/EDGE.md).

- [Was übertragen wird](#was-übertragen-wird)
- [Was niemals übertragen wird](#was-niemals-übertragen-wird)
- [Wie die Synchronisierung funktioniert](#wie-die-synchronisierung-funktioniert)
- [Einrichtung](#einrichtung)
- [Die Seite Edge-Firewalls](#die-seite-edge-firewalls)
- [Anbieter](#anbieter)
- [Die echte Client-IP hinter einer Edge](#die-echte-client-ip-hinter-einer-edge)

## Was übertragen wird

- **Dauerhafte Sperren und manuelle Sperren**: jede manuelle Sperre (mit
  oder ohne Ablaufzeit), temporäre Sperren, die zu dauerhaften eskaliert
  wurden, sowie unbefristete Sperren, die eine Stage angefordert hat (etwa
  vom [Honeypot](honeypot.md) oder den [Scanner-Probes](scanner-probes.md)).
  Eine von einer Stage angeforderte Sperre mit Ablaufzeit wird nicht
  übertragen: Sie würde zu ständiger Fluktuation auf der Edge-Liste führen
  und könnte manuelle Sperren über die Obergrenze verdrängen.
- **Temporäre Sperren bleiben in der Anwendung.** Die Firewall fordert
  diese Besucher mit einem Challenge auf, und das Lösen des CAPTCHAs hebt
  die Sperre auf – was ein an der Edge abgewiesener Client niemals tun
  könnte.
- **Manuelle Sperren zuerst, dann die neuesten, bis zu einer Obergrenze**
  (`SHIELDON_EDGE_MAX_ENTRIES`, 1.000), sodass automatische Sperren
  niemals den Platz einer manuellen Sperre einnehmen. Ältere Sperren
  jenseits der Obergrenze verbleiben bei der Firewall, die sie weiterhin
  ablehnt. Halten Sie die Obergrenze innerhalb des Limits des jeweiligen
  Anbieters (siehe unter [Anbieter](#anbieter)).

## Was niemals übertragen wird

Ein Eintrag wird niemals übertragen, wenn er eine Adresse teilt mit:

- einem Bereich für besondere Zwecke: privat, Loopback, Link-Local,
  CGNAT, Dokumentation, Benchmarking, Multicast sowie reservierte Bereiche;
- `shieldon.edge.never_block`: Adressen und Bereiche, die Sie angeben,
  wie etwa die eigenen Adressen des Servers, seiner Load Balancer und des
  Büros;
- der aktiven IP-Zulassungsliste (Einstellungen und Konfiguration);
- einem Crawler, den `TrustedBotRule` verifiziert hat
  (`edge.skip_trusted_bots`, standardmäßig aktiv).

## Wie die Synchronisierung funktioniert

Jeder Durchlauf liest die Liste des Anbieters, vergleicht sie mit den
Sperren, die dort stehen sollten, und wendet die Differenz an. So
verschwinden aufgehobene und abgelaufene Sperren aus der Liste, und ein
fehlgeschlagener Durchlauf, ein Ausfall beim Anbieter oder eine manuelle
Bearbeitung wird beim nächsten Lauf korrigiert. Shieldon entfernt alles,
was es nicht selbst dort abgelegt hat – **geben Sie Shieldon daher eine
eigene Liste**, die von einer eigenen WAF-Regel blockiert wird. Ein
ausgefallener Anbieter verlangsamt niemals eine Anfrage: Nichts davon
läuft im Anfragepfad. Es wird kein Cloud-SDK benötigt.

## Einrichtung

Richten Sie die Anbieter im Panel auf der
[Seite Edge-Firewalls](#die-seite-edge-firewalls) ein (Anbieter
aktivieren, Felder ausfüllen, „Verbindung testen“, „Jetzt
synchronisieren“) oder nennen Sie die Anbieter und ihre Zugangsdaten in
`.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # oder "cloudflare,aws" (cloudflare, aws, google oder gcp, azure); leer schaltet die Synchronisierung aus
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Die Schlüssel der übrigen Anbieter folgen demselben Muster
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
und entsprechen eins zu eins den Feldern unter [Anbieter](#anbieter):
`shieldon.edge.providers.aws.region` ist `SHIELDON_EDGE_AWS_REGION`.
`config/shieldon.php` führt jeden Schlüssel auf. Ein Anbieter, der sich
nicht instanziieren lässt, wird zusammen mit dem fehlerhaften
Konfigurationsschlüssel genannt (`shieldon.edge.providers.cloudflare.list_id`),
während die anderen weiterhin synchronisieren. `never_block` akzeptiert
einzelne Adressen und CIDR-Bereiche.

Prüfen Sie die Einrichtung und lassen Sie sich anzeigen, was ein Lauf
ändern würde:

```bash
php artisan shieldon:doctor --edge          # fragt jeden Anbieter nach seiner Liste
php artisan shieldon:edge-sync --dry-run    # was eine Synchronisierung ändern würde
```

`--edge` prüft Zugangsdaten und Berechtigungen, ohne etwas zu verändern;
der Doctor prüft außerdem, ob jeder aufgeführte Anbieter instanziiert
werden kann, sowie Ausnahmen, Obergrenze, Dry-Run, Queue und letzten Lauf.

Planen Sie anschließend die Synchronisierung – einmalig für alle Ihre
Server:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // bei Verwendung eines Trusted-Proxy-Presets
```

`onOneServer()` benötigt einen Standard-Cache-Store, den sich alle Server
teilen; siehe [Betrieb auf mehreren Servern](several-servers.md).

### Der Sync-Befehl und der gequeuete Sync

- `php artisan shieldon:edge-sync [--dry-run]` gleicht jeden aufgeführten
  Anbieter ab, gibt eine Zeile pro Anbieter aus (`+added -removed`,
  gehalten, ausgelassen, über der Obergrenze; `-v` listet die Änderungen
  auf) und beendet sich mit Code 1, wenn einer fehlgeschlagen ist.
- Mit `edge.sync_on_change` (standardmäßig aktiv) stellt jede dauerhafte
  Sperre, jede Aufhebung einer dauerhaften Sperre, jede Freigabe, jede
  Änderung an der Zulassungsliste in den Einstellungen (`rules.ip.allow`),
  jede Eskalation und jedes Bereinigen, das Regeln entfernt hat, nach
  `edge.delay` Sekunden (10) eine Synchronisierung in die Queue; eine
  Welle von Sperren erzeugt genau einen Job. Der Job wird niemals
  wiederholt: Der Zeitplan gleicht ohnehin ab. Eine ausgefallene Queue
  wird an den Exception-Handler gemeldet und lässt niemals die
  sperrende Anfrage fehlschlagen. Betreiben Sie einen Queue-Worker: Auf
  der `sync`-Verbindung wartet die sperrende Anfrage auf den Anbieter.
- Der Befehl und der Job belegen einen Cache-Lock (`edge.lock_store`,
  30 Minuten), sodass sie niemals gleichzeitig laufen (auf mehreren
  Servern nur, wenn `lock_store` ein gemeinsam genutzter Store ist: redis,
  memcached, database oder dynamodb; `shieldon:doctor` warnt bei file und
  array). Ein belegter Lock lässt den Befehl den Lauf überspringen
  (Exit 0) und den Job einen neuen 30 Sekunden später einreihen (sofern
  inzwischen keine Sperre einen eingereiht hat).
- `edge.dry_run` sorgt dafür, dass jeder Lauf wie `--dry-run` nur meldet,
  was er ändern würde.
- Aufrufe an die Anbieter laufen über Laravels HTTP-Client (sodass
  `Http::fake()` in Tests funktioniert), ohne Weiterleitungen zu folgen,
  innerhalb von `edge.timeout` Sekunden (10).
- Jeder Lauf wird protokolliert (`shieldon_edge_syncs`,
  `shieldon_edge_entries`; ein Dry-Run nicht). Das Dashboard des Panels
  zeigt den letzten Lauf jedes Anbieters, und jede dauerhafte Sperre auf
  der Seite Regeln gibt an, ob sie an der Edge aktiv ist, teilweise aktiv
  ist, auf den nächsten Lauf wartet oder ausgeschlossen wird und warum
  (eine Ausnahme oder ein Anbieter, der sie nicht aufnehmen kann – etwa
  eine IPv6-Sperre ohne AWS-IPv6-Set). `GET {panel.path}/api/edge`
  liefert dieselben Angaben.

## Die Seite Edge-Firewalls

![Die Seite Edge-Firewalls: Tabs für Übersicht und jeden Anbieter, die Tabelle Synchronisierungsstatus mit Cloudflare und AWS als synchronisiert samt Links auf deren gehaltene Adressen sowie die Tabelle Edge-Netzwerkbereiche.](../../images/panel-edge.png)

Die Seite **Edge-Firewalls** des Panels (`edge:view` zum Anzeigen,
`settings:update` zum Speichern) konfiguriert dieselben Schlüssel ohne
Deployment: den Schalter jedes Anbieters (`edge.drivers`), `dry_run`,
`sync_on_change`, `skip_trusted_bots`, `max_entries`, `never_block` sowie
jedes Feld jedes Anbieters (`edge.providers.<provider>.<field>`). `delay`,
`timeout`, `lock_store` und `queue` werden ausschließlich aus der
Konfiguration gelesen. Es gelten dieselben Regeln wie auf der
Einstellungsseite:

- Ein dort gespeicherter Wert ersetzt ab dem nächsten Sync den Wert aus
  `config/shieldon.php` und `.env` ohne Deployment; „Konfigurationswert
  verwenden“ verwirft ihn und stellt diesen wieder her. Jedes Feld zeigt
  an, woher sein Wert stammt. Mit `sync_on_change` reiht die Änderung
  selbst eine Synchronisierung ein.
- Das Aktivieren eines Anbieters wird verweigert, wenn er nicht
  instanziiert werden kann (ein fehlendes oder fehlerhaft formatiertes
  Feld), mit der Meldung direkt am Feld.
- Zugangsdaten (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) sind
  Write-only: Sie werden ausschließlich mit `APP_KEY` verschlüsselt
  gespeichert, niemals an den Browser zurückgesendet, niemals geloggt und
  erscheinen in keiner Meldung. Zu sehen, ob ein Wert gesetzt ist und
  woher er stammt, erfordert `edge_credentials:view`; eine Änderung
  erfordert `edge_credentials:update` sowie eine aktuelle
  [Passwortbestätigung](panel-accounts.md). Die Seite bietet Eingeben oder
  Ersetzen, Leeren (keine Zugangsdaten, selbst wenn `.env` welche
  enthält) und Konfigurationswert verwenden. Der Google-Schlüssel muss das
  JSON selbst sein (eingefügt oder aus seiner Datei geladen); ein Pfad zur
  Schlüsseldatei wird nur aus `config/shieldon.php` gelesen, damit das
  Panel den Server keine Dateien lesen lassen kann.
- Nach einer Rotation von `APP_KEY` lassen sich gespeicherte Zugangsdaten
  nicht mehr entschlüsseln, sofern der alte Schlüssel nicht in
  `APP_PREVIOUS_KEYS` steht: Die betroffenen Anbieter melden „stored
  encrypted with another key“, und `shieldon:doctor` nennt die
  Einstellungen, die neu eingegeben werden müssen.
- **Verbindung testen** (`edge:test`, 10 pro Minute) instanziiert den
  Anbieter aus den gespeicherten Einstellungen – unabhängig davon, ob er
  aktiviert ist – und liest seine Liste aus: die Anzahl der gehaltenen
  Einträge oder die sichere Meldung des Anbieters. **Jetzt
  synchronisieren** (`edge:sync`, 6 pro Minute) reiht sofort eine
  Synchronisierung ein, genau wie eine Sperre, sodass `dry_run` und der
  Lock greifen; auf der `sync`-Verbindung läuft sie, bevor die Seite eine
  Antwort erhält.
- Das Trusted-Proxy-Preset (`shieldon.trusted_proxies.preset`) wird
  schreibgeschützt angezeigt: Es wird einmal pro Prozess eingelesen, und
  eine falsche Edge würde jedem Besucher die eigene Adresse der Edge
  zuweisen.

Jede Änderung auf der Seite wird im [Audit-Log](admin-panel.md)
festgehalten.

### Was jeder Anbieter hält

![Die von Cloudflare blockierten Adressen: der Zeitpunkt der Synchronisierung, auf dem die Liste basiert, ein Formular zum Sperren und Übertragen einer Adresse sowie die gehaltenen Einträge mit Markierung „Bei nächster Synchronisierung entfernt“ samt Links zur Seite Regeln, plus Tabs für wartende und ausgeschlossene Sperren.](../../images/panel-edge-blocklist.png)

„Adressen anzeigen“ im Synchronisierungsstatus listet für jeden
aktivierten Anbieter auf, was er nach seinem letzten Sync hielt. Dies wird
aus der protokollierten Synchronisierung gelesen und auf dem Server
durchsucht und paginiert, niemals live vom Anbieter – sodass ein Anbieter
mit zehntausenden Einträgen niemals auf einmal übertragen wird. Einträge
werden in Textreihenfolge ihrer Adresse sortiert (festgelegt, damit Seiten
stabil bleiben, allerdings mischen sich IPv4 und IPv6); die Suche findet
Teile einer Adresse, und eine vollständige Adresse wird zunächst in die
kanonische Schreibweise überführt (`2001:0DB8::1` findet `2001:db8::1/128`).
Es gibt drei Tabs:

- **Gehalten**: die Einträge, die der Anbieter nach dem auf der Seite
  angezeigten Sync-Zeitpunkt hielt, jeweils mit der zugehörigen dauerhaften
  Sperre (Grund, seit wann, Link auf die Seite Regeln) und was der nächste
  Sync damit tut: behalten oder „Bei nächster Synchronisierung entfernt“
  mit Begründung (keine dauerhafte Sperre mehr, eine Ausnahme wie
  `never_block` oder jenseits der Obergrenze).
- **Wartend**: dauerhafte Sperren, die der Anbieter noch nicht hält.
- **Ausgeschlossen**: dauerhafte Sperren, die der nächste Sync auslässt,
  samt der jeweiligen Ausnahme.

Ihre dauerhaften Sperren bleiben die einzige Quelle dessen, was
übertragen wird; Änderungen dort sind daher Änderungen an diesen Sperren:

- **Adresse hinzufügen** (`edge:create`) sperrt eine Adresse dauerhaft,
  genau wie die Seite Regeln. Regeln speichern einzelne Adressen, sodass
  ein Bereich abgelehnt wird (halten Sie einen Bereich mit `never_block`
  von der Edge fern); eine Adresse, für die bereits eine Regel existiert,
  antwortet mit 409 und muss auf der Seite Regeln geändert werden.
- **Entfernen** (`edge:delete`) fragt für einen Eintrag oder eine Auswahl
  von bis zu 100 zunächst nach dem Vorgehen: Sperre aufheben (und die
  Filterzähler beginnen wie auf der Seite Regeln von vorn) oder die Sperre
  auf der Website behalten und die Adressen zu `never_block` hinzufügen.
  Die Laufzeiteinstellung enthält dann die aktive Liste einschließlich
  der Konfiguration, sodass eine spätere Änderung von `never_block` in
  `config/shieldon.php` erst nach „Konfigurationswert verwenden“ greift;
  der Dialog weist darauf hin.

Beide Aktionen werden in der Datenbank gespeichert, über die üblichen
Ereignisse (`IpBanned`, `IpUnbanned`, `SettingsUpdated`) gemeldet, im
Audit-Log protokolliert und reihen bei aktivem `sync_on_change` eine
Synchronisierung ein; bis diese gelaufen ist, erscheint der Eintrag als
wartend oder „Bei nächster Synchronisierung entfernt“. Diese Änderungen
sind auf 30 pro Minute begrenzt.

### Edge-Netzwerkbereiche

Die Karte **Edge-Netzwerkbereiche** zeigt die Bereiche, denen jedes
[Trusted-Proxy-Preset](#die-echte-client-ip-hinter-einer-edge) vertraut,
so wie jeder Server sie liest (die Kopie in der Datenbank oder die mit
Shieldon ausgelieferten Bereiche): ob es das verwendete Preset ist, woher
sie stammen (mitgeliefert, an einem Datum aktualisiert oder an einem Datum
von einem Administrator bearbeitet, samt Quell-URL), wie viele IPv4- und
IPv6-Bereiche enthalten sind und – falls zutreffend – warum eine
gespeicherte Kopie nicht verwendet werden kann. Die Liste jeder Edge
lässt sich durchsuchen und blättern, prüft, ob eine Adresse enthalten ist,
und bearbeitet diese Datenbankkopie:

- **Bereiche hinzufügen** (`edge:create`): Neben der Präfixbreite, auf die
  die Liste eines Anbieters begrenzt ist (kein `0.0.0.0/0`, nichts
  Breiteres als die Edge selbst verwendet), werden private, Loopback-,
  Dokumentations- oder sonstige Spezialbereiche abgelehnt, da keine Edge
  von dort aus verbindet und ein Vertrauen jedem erlauben würde, seine
  eigene Client-IP frei anzugeben. Ein eigener Load Balancer gehört in
  `shieldon.trusted_proxies.proxies`.
- **Entfernen** (`edge:delete`) fragt vorab nach, und mindestens ein
  Bereich muss bestehen bleiben.
- **Aktualisieren** (`edge:update`, 6 pro Minute) ruft die veröffentlichte
  Liste von Cloudflare oder AWS ab (Azures Datei ändert wöchentlich ihren
  Pfad: verwenden Sie `shieldon:edge-ranges azure --file`; Google
  veröffentlicht keine).
- **Zurücksetzen** (`edge:update`) löscht die Kopie, sodass wieder die
  mitgelieferten Bereiche gelten; die Option wird immer angeboten, wenn
  eine Kopie gespeichert ist – einschließlich einer unlesbaren Kopie,
  damit eine defekte Kopie aus dem Panel entfernt werden kann.

Eine Bearbeitung erfolgt auf Basis der aktiven Bereiche und wird im
Ganzen mit ihrem Datum gespeichert. Eine Aktualisierung ersetzt die Liste
vollständig durch die des Anbieters, einschließlich eigener Änderungen;
die Seite weist darauf hin. Jede Änderung wird in die Datenbank und in
den Einstellungs-Cache-Store geschrieben, sodass jeder Server sie
innerhalb einer Minute ohne Deployment übernimmt. Hinzufügen, Entfernen
und Zurücksetzen sind auf 30 pro Minute begrenzt.

## Anbieter

Die Anbieternamen lauten `cloudflare`, `aws`, `google` (oder `gcp`) und
`azure`. Jeder Abschnitt nennt die Einrichtung mit minimalen Rechten, die
Felder und die Limits, innerhalb derer `max_entries` bleiben sollte. Wie
jeder Treiber mit der API seines Anbieters kommuniziert, steht in
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Eine kontoübergreifende **IP-Liste**, genutzt von einer **WAF-Custom-Rule**
in jeder Zone, die die Clients verwerfen soll.

1. Erstellen Sie im Konto eine benutzerdefinierte Liste vom Typ IP
   (Manage Account > Configurations > Lists), zum Beispiel
   `shieldon_bans`. Verwenden Sie sie für nichts anderes: Die
   Synchronisierung entfernt alles, was sie nicht selbst eingetragen hat.
2. Fügen Sie der Zone eine WAF-Custom-Rule hinzu, Ausdruck
   `ip.src in $shieldon_bans`, Aktion Block
   ([Listen in Ausdrücken verwenden](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Erstellen Sie ein API-Token mit ausschließlich der Berechtigung
   **Account Filter Lists Edit** für dieses Konto
   ([Berechtigungen der Items-Endpunkte](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Konfigurieren Sie `cloudflare_api_token`, `cloudflare_account_id` und
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; jeweils 32
   Hexadezimalzeichen für die IDs; die Listen-ID steht in der URL der
   Liste im Dashboard oder kommt von `GET /accounts/{account_id}/rules/lists`).

Limits ([Custom Lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[Verfügbarkeit](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Eine IP-Liste akzeptiert IPv4-Adressen und -Bereiche von `/8` bis `/32`
  sowie IPv6-Adressen und -Bereiche von `/12` bis `/128`; breitere
  Bereiche werden abgelehnt.
- Listeneinträge über alle benutzerdefinierten Listen hinweg: 10.000 in
  Free, Pro und Business, 500.000 in Enterprise; eine benutzerdefinierte
  Liste in Free. Setzen Sie `max_entries` unterhalb Ihres Tariflimits
  abzüglich dessen, was andere Listen belegen.
- Höchstens 1.000.000 Eintragsänderungen und höchstens 30.000
  API-Anfragen, die Einträge ändern, innerhalb von 12 Stunden. Jeder
  Batch ist eine Anfrage, halten Sie die Batch-Größe daher hoch: Mit dem
  Standardwert von 1.000 und einem Lauf alle fünf Minuten liegt keines
  der beiden Limits in der Nähe, eine Batch-Größe von 1 könnte jedoch das
  Anfragelimit erreichen.
- Cloudflare dokumentiert kein Maximum an Einträgen pro Anfrage; die
  Batch-Größe (standardmäßig 1.000, höchstens 10.000) ist eine eigene
  Wahl des Treibers.

### AWS WAF

Zwei **IP-Sets**, eines für `IPV4` und eines für `IPV6` (ein IP-Set
nimmt nur eine Adressversion auf), jeweils referenziert durch ein
IP-Set-Reference-Statement in einer Block-Regel der Web-ACL. Ein Treiber
pflegt beide, sodass keine Sperre als nicht unterstützt gemeldet wird;
geben Sie ihm nur ein Set, werden Sperren der anderen Version als
`unsupported` ausgelassen.

1. Erstellen Sie die IP-Sets in der Region der Web-ACL (für CloudFront
   Scope `CLOUDFRONT` in `us-east-1`), zum Beispiel `shieldon-v4` (IPv4)
   und `shieldon-v6` (IPv6), leer. Verwenden Sie sie für nichts anderes.
2. Fügen Sie der Web-ACL eine Regel hinzu: „IP set“-Match auf jedes Set,
   Aktion Block (oder eine Regel mit einem OR-Statement über beide).
3. Erstellen Sie für die Synchronisierung eine IAM-Identität mit
   ausschließlich dieser Policy (die beiden ARNs stehen auf der Seite des
   jeweiligen IP-Sets):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Mit `aws_scope` `CLOUDFRONT` sind die Sets global, ihre ARNs lauten
   daher `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([Actions, Resources und Condition Keys für AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Konfigurieren Sie `aws_access_key_id`, `aws_secret_access_key`,
   `aws_region`, `aws_ipv4_set_name` mit `aws_ipv4_set_id`,
   `aws_ipv6_set_name` mit `aws_ipv6_set_id` sowie `aws_scope`
   (`REGIONAL`, Standard, oder `CLOUDFRONT`) (`SHIELDON_EDGE_AWS_*`). Bei
   temporären Zugangsdaten auch `aws_session_token`; diese laufen ab,
   sodass der Prozess, der die Synchronisierung ausführt, sie erneuern
   muss.

Die kommerziellen und GovCloud-Regionen (`us-gov-*`) werden unterstützt
([AWS-WAF-Endpunkte](https://docs.aws.amazon.com/general/latest/gr/waf.html));
China (`cn-*`) und isolierte Regionen (`*-iso*-*`) werden als
Einstellungsfehler von `aws_region` abgelehnt. Adressen werden in
CIDR-Notation übertragen (`192.0.2.44/32`); jeder Bereich außer `/0` wird
akzeptiert.

Limits ([AWS-WAF-Quotas](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10.000 Adressen in CIDR-Notation pro IP-Set (fest; der Treiber weigert
sich, mehr zu schreiben, halten Sie `max_entries` also innerhalb von
10.000 pro Version); standardmäßig 100 IP-Sets pro Konto und Region; ein
Aufruf pro Sekunde für eine Update-Aktion und fünf pro Sekunde für eine
Get-Aktion pro Konto und Region, was die Batch-Größe von 10.000
(Standard und Maximum) problemlos einhält.

### Google Cloud Armor

Eine Sicherheitsrichtlinien-Regel von Cloud Armor fasst nur zehn Bereiche
([Quotas](https://docs.cloud.google.com/armor/quotas)), daher gehen
Sperren an Network-Security-**Adressgruppen**, auf die eine Deny-Regel
verweist. Eine Gruppe ist entweder IPv4 oder IPv6, was bei der Erstellung
ebenso festgelegt wird wie ihre Kapazität
([Übersicht](https://docs.cloud.google.com/armor/docs/address-groups-overview));
der Treiber pflegt daher zwei Gruppen, eine pro Version (eine davon kann
weggelassen werden). Adressgruppen erfordern **Cloud Armor Enterprise**
und funktionieren nur mit globalen Backend-Sicherheitsrichtlinien. Der
Treiber meldet sich mit dem Schlüssel des Dienstkontos an, wofür PHPs
`openssl`-Erweiterung erforderlich ist.

Einrichtung ([Adressgruppen konfigurieren](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Aktivieren Sie die Network Security API (`networksecurity.googleapis.com`).
2. Erstellen Sie die Gruppen, zum Beispiel:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Fügen Sie der Backend-Sicherheitsrichtlinie eine Deny-Regel hinzu,
   Ausdruck
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Erstellen Sie ein Dienstkonto samt JSON-Schlüssel und gewähren Sie ihm
   auf Projektebene eine benutzerdefinierte Rolle mit ausschließlich
   `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` und
   `networksecurity.operations.get` (den Berechtigungen, die die
   Referenzen von
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   und
   [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems)
   sowie das Auslesen der gestarteten Operationen verlangen). Die
   vordefinierte Rolle Compute Network Admin funktioniert ebenfalls,
   gewährt aber deutlich mehr Rechte.
5. Konfigurieren Sie `google_credentials` (den JSON-Schlüssel selbst oder
   den Pfad zur Datei, die ihn enthält und nur für die Synchronisierung
   lesbar ist), `google_ipv4_group` und/oder `google_ipv6_group` sowie
   optional `google_project_id` (standardmäßig die `project_id` des
   Schlüssels) und `google_location` (`global`)
   (`SHIELDON_EDGE_GOOGLE_*`).

Limits ([Quotas](https://docs.cloud.google.com/armor/quotas)): Eine Gruppe
nimmt bis zu ihrer bei Erstellung festgelegten Kapazität auf, höchstens
150.000 IPv4- oder 50.000 IPv6-Bereiche; ein Aufruf ändert höchstens
50.000 IPv4- oder 20.000 IPv6-Bereiche, sodass die Batch-Größe
(standardmäßig 1.000) maximal 20.000 beträgt. Die Kapazität aller
projektbezogenen Gruppen zählt außerdem gegen eine Projekt- und
Organisationsquote, ein IPv6-Bereich dabei dreifach. Halten Sie
`max_entries` innerhalb der Kapazität der Gruppen; darüber hinaus lehnt
Google die Änderung ab, und das Ergebnis meldet dies.

### Azure WAF

Benutzerdefinierte Regeln mit einer `IPMatch`-Bedingung in einer
WAF-Richtlinie für **Front Door** oder **Application Gateway**. Der
Treiber verwaltet die Regeln namens `{prefix}1`, `{prefix}2`, …
(standardmäßig `ShieldonBans1`, …) mit den Prioritäten ab
`azure_first_priority` aufwärts (standardmäßig 90 bis 99) und lässt jede
andere Regel und Einstellung der Richtlinie unverändert. Eine Regel fasst
höchstens 600 Bereiche, sodass die Sperren auf so viele Regeln wie nötig
aufgeteilt werden, bis hin zu `azure_max_rules` (standardmäßig 10).

1. Erstellen (oder wählen) Sie die mit dem Front-Door-Endpunkt oder dem
   Application Gateway verknüpfte WAF-Richtlinie. Halten Sie die
   Prioritäten `azure_first_priority` bis
   `azure_first_priority + azure_max_rules - 1` frei: Die Synchronisierung
   verweigert den Lauf, solange eine andere Regel eine dieser Prioritäten
   belegt.
2. Registrieren Sie eine App in Entra ID, erstellen Sie ein
   Client-Geheimnis dafür und weisen Sie ihrem Service Principal
   ausschließlich auf der Richtlinie eine benutzerdefinierte Rolle zu mit:
   - Front Door:
     `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` und
     `/write`;
   - Application Gateway:
     `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     und `/write`
   ([Netzwerkberechtigungen](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Konfigurieren Sie `azure_tenant_id`, `azure_client_id`,
   `azure_client_secret`, `azure_subscription_id`, `azure_resource_group`,
   `azure_policy_name`, `azure_policy_type` (`front_door`, Standard, oder
   `application_gateway`) sowie optional `azure_rule_prefix`,
   `azure_first_priority`, `azure_max_rules`, `azure_values_per_rule`,
   `azure_match_variable` und `azure_ipv6` (siehe unten)
   (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php` listet die aus `.env`
   gelesenen Werte auf).

Die Adresse, die eine Regel vergleicht:

- Front Door kennt `SocketAddr` – die Adresse, die sich mit Front Door
  verbunden hat – und `RemoteAddr`, die ursprüngliche Client-Adresse,
  üblicherweise aus `X-Forwarded-For`, die der Client selbst schreiben kann
  ([IP-Einschränkungsregeln](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` ist der TCP-Peer, den Front Door als `X-Azure-SocketIP`
  weiterreicht und als rechtesten Eintrag an `X-Forwarded-For` anhängt;
  `RemoteAddr` entspricht `X-Azure-ClientIP`, das laut Microsoft „von einem
  Benutzer beliebig überschrieben werden kann“
  ([Front-Door-HTTP-Header](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  Der Treiber verwendet standardmäßig `SocketAddr`, eine Adresse, die ein
  gesperrter Client nicht verändern kann. `azure_match_variable` muss mit
  dem Header übereinstimmen, aus dem Shieldon die Client-IP liest: Lesen
  Sie bei `SocketAddr` immer `X-Azure-SocketIP` (oder den rechtesten
  Eintrag in `X-Forwarded-For`), niemals `X-Azure-ClientIP` – andernfalls
  sperrt Shieldon eine vom Client angegebene Adresse und die Edge-Regel
  vergleicht eine andere (ein gefälschter `X-Forwarded-For`-Header könnte
  sogar die Adresse einer anderen Person blockieren lassen). Das
  Trusted-Proxy-Preset `azure` liest `X-Azure-SocketIP`. Setzen Sie
  `RemoteAddr` nur dann, wenn vor Front Door ein vertrauenswürdiger Proxy
  steht und Shieldon die von ihm weitergeleitete Adresse liest.
- Regeln des Application Gateway vergleichen `RemoteAddr`, die Adresse der
  Verbindung, und dessen `IPMatch` akzeptiert ausschließlich IPv4
  ([Benutzerdefinierte Regeln](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  IPv6-Sperren werden als `unsupported` ausgelassen.
- Die Front-Door-Referenzen geben nicht an, ob `IPMatch` IPv6 akzeptiert,
  sodass IPv6-Sperren auch dort ausgelassen werden, sofern `azure_ipv6`
  nicht gesetzt ist; testen Sie dies vorab an Ihrer Richtlinie, da ein
  abgelehnter Schreibvorgang auch die IPv4-Sperren stoppt.

Limits ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 benutzerdefinierte Regeln pro Richtlinie bei beiden, geteilt mit
Ihren eigenen Regeln; 600 IP-Bereiche pro benutzerdefinierter Regel
(Front Door Classic) bzw. pro Match-Bedingung (Front Door Standard und
Premium); 540 IP-Bereiche pro Match-Bedingung beim Application Gateway,
600 mit CRS 3.2 oder DRS. `azure_values_per_rule` ist standardmäßig 600
bei Front Door und 540 beim Application Gateway (höchstens 600), und die
Prioritäten beim Application Gateway reichen von 1 bis 100. Der Treiber
weigert sich, mehr als `azure_max_rules × azure_values_per_rule` Einträge
zu schreiben (standardmäßig 6.000 bzw. 5.400); halten Sie `max_entries`
darunter.

## Die echte Client-IP hinter einer Edge

Hinter einer Edge kommt die Verbindung von der Edge: Jede Sperre würde
die Adresse der Edge selbst treffen. Setzen Sie
`SHIELDON_TRUSTED_PROXY_PRESET` (`shieldon.trusted_proxies.preset`) auf
die Edge, dann liest Shieldon den Client aus dem Header der Edge – aber
nur dann, wenn die Verbindung aus den veröffentlichten Bereichen der Edge
(oder den in `shieldon.trusted_proxies.proxies` genannten Proxys) stammt,
indem `X-Forwarded-For` von rechts durchlaufen wird. Immer nur ein Preset
gleichzeitig: Die Edges senden unterschiedliche Header.

| Preset | Header | Vertraute Bereiche | Quellen |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Cloudflares IP-Bereiche | [HTTP-Header](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP-List-API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFronts Origin-seitige Server (`CLOUDFRONT_ORIGIN_FACING`) | [Custom-Origin-Verhalten](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json-Syntax](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (oder `gcp`) | `X-Forwarded-For`, abzüglich der eigenen Adresse des Load Balancers | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [Externer Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | das Service-Tag `AzureFrontDoor.Backend` | [Front-Door-Header](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [Origin-Sicherheit](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [Service-Tags-Download](https://www.microsoft.com/download/details.aspx?id=56519) |

- Googles Load Balancer hängt `client, load-balancer` an
  `X-Forwarded-For` an, sodass das Preset nach jedem Hop aus Googles
  Bereichen genau einen Eintrag überspringt – und nur dann; ein eigener
  Reverse-Proxy vor PHP verschiebt die Client-Adresse nicht.
- `X-Azure-SocketIP` ist die Adresse, die `SocketAddr`-Regeln von Front
  Door vergleichen; der vom Client beschreibbare `X-Azure-ClientIP` wird
  niemals gelesen.
- Ein AWS Application Load Balancer hat keine veröffentlichten Bereiche:
  Fügen Sie seine Subnetze zu `proxies` hinzu. Hinter CloudFront und
  einem ALB vertraut das Preset beiden.
- Die Bereiche werden mit Shieldon samt ihrem Veröffentlichungsdatum
  ausgeliefert. `php artisan shieldon:edge-ranges [preset]` ruft die
  Listen von Cloudflare und AWS ab (oder liest Azures Service-Tags-Datei
  mit `--file`, da Microsoft sie hinter einer Download-Seite
  veröffentlicht) und speichert sie in der Datenbank (als Zeile der
  Tabelle `shieldon_files`), die anschließend Vorrang vor den
  mitgelieferten Daten hat. Jeder Server liest diese eine Kopie, führen
  Sie den Befehl also wöchentlich auf einem Server aus. Eine Anfrage liest
  die Kopie aus dem Einstellungs-Cache-Store (bei einem Miss aus der
  Tabelle, dann einmal pro `cache_ttl`), und eine Aktualisierung schreibt
  sie sofort in den Cache; ein langlebiger Worker hält sie eine Minute
  lang im Speicher. Während einer Anfrage wird nichts extern abgerufen.
  Google dokumentiert seine Bereiche nur im Fließtext, sodass sie sich
  erst mit einem Shieldon-Release ändern.
- `shieldon:doctor` warnt, wenn die verwendeten Bereiche älter als 90 Tage
  sind oder die gespeicherte Kopie nicht gelesen oder verwendet werden
  kann. Das Panel zeigt dieselbe Kopie an und bearbeitet sie
  ([Edge-Netzwerkbereiche](#edge-netzwerkbereiche)); eine spätere
  Aktualisierung überschreibt diese Änderungen.

Dies gilt ausschließlich für Shieldons eigenen `Visitor`. Laravels
`TrustProxies` und `Request::ip()` bleiben unberührt; konfigurieren Sie
diese daher für den Rest der Anwendung ebenfalls (für Cloudflare vertrauen
Sie dessen Bereichen und lesen `CF-Connecting-IP` oder verwenden ein
Paket, das dies übernimmt). Mit einem Load Balancer zwischen der Edge
und PHP siehe [Betrieb auf mehreren Servern](several-servers.md).

## Siehe auch

- [fail2ban](fail2ban.md): Blockieren auf einem einzelnen, direkt
  erreichbaren Server ohne Edge.
- [EDGE.md](../../3.x/design/EDGE.md): das Design der Synchronisierung, für
  Mitwirkende.
- [Artisan-Befehle](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
