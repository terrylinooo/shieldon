# Betrieb auf mehreren Servern

[Gesamte Dokumentation](README.md)

Shieldon läuft auf einem einzelnen Server genauso wie auf mehreren
Anwendungsservern, VMs oder Containern hinter einem Load Balancer –
vorausgesetzt, sie teilen sich den unten aufgeführten Zustand. Diese
Seite listet auf, welcher Zustand wo liegt, was gemeinsam genutzt werden
muss, was bei fehlender Freigabe bricht und wie Queue-Worker, Scheduler
und Trusted Proxys über mehrere Server hinweg betrieben werden.

Ein einzelner Server benötigt nichts davon: Dort funktionieren die
Standardwerte, und `php artisan shieldon:doctor` warnt lediglich (schlägt
niemals fehl) vor dem, was kaputtgehen würde, sobald ein zweiter Server
hinzukommt.

## Kurzfassung

Hinter einem Load Balancer muss jeder Server dieselbe Datenbank, denselben
Cache-Store mit atomaren Locks (`redis`, `memcached`, `database` oder
`dynamodb`) für Zähler, Einstellungs-Cache und Edge-Sync-Lock sowie
denselben `APP_KEY` verwenden. Andernfalls zählt jeder Server für sich
allein, und ein Client, der seine Anfragen über mehrere Server verteilt,
rutscht unter den Limits durch. Führen Sie geplante Befehle mit
`->onOneServer()` aus.

Einstellungen, die Pipeline-Reihenfolge und im Panel erstellte Komponenten
werden in `settings.cache_store` zwischengespeichert und bei Änderungen
aktualisiert: Bei einem von allen Servern geteilten Store sieht bereits
die nächste Anfrage die Änderung; bei einem Cache pro Server (`file`,
`array`) oder während eines Rolling Deployments mit noch laufendem altem
Code kann ein Server um bis zu ein `settings.cache_ttl` hinterherhinken.

## Welcher Zustand wo liegt

| Zustand | Ort (Laravel) | Geteilt durch |
|---|---|---|
| Regeln (Sperren, Freigaben, temporäre Sperren und deren Eskalationsversuche) | Datenbank, `shieldon_rules` | die Datenbank |
| Protokolle | Datenbank, `shieldon_logs` (geschrieben durch einen Queue-Job) | die Datenbank |
| Im Panel bearbeitete Einstellungen, Pipeline-Reihenfolge und Schalter | Datenbank, `shieldon_settings`, gecacht in `shieldon.settings.cache_store` | die Datenbank; der Cache-Store, damit Änderungen jeden Server sofort erreichen |
| Im Panel erstellte Komponenten | Datenbank, `shieldon_components`, gecacht wie die Einstellungen | die Datenbank; der Cache-Store |
| Panel-Konten, Audit-Log, API-Schlüssel, auf Freigabe wartende Anfragen | Datenbank, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | die Datenbank |
| Panel-Logo, aktualisierte Edge-Bereiche | Datenbank, `shieldon_files` (die Bereiche gecacht wie die Einstellungen) | die Datenbank |
| Edge-Sync-Status (letzter Lauf, gehaltene Einträge) | Datenbank, `shieldon_edge_syncs`, `shieldon_edge_entries` | die Datenbank |
| Filterzähler (Frequenz, Cookie, Referer, Multi-Session), vor einer Sperre gezählte Probes, Session-Limit-Pools, verbrauchte CAPTCHA-Token, Fehlerlimit des Sliders, Lookup-Budgets vertrauenswürdiger Crawler, Benachrichtigungs-Drosselung | Cache-Store `shieldon.counters.cache_store` (`CounterStore`) | der Cache-Store |
| DNS-Antworten für die Regeln zu vertrauenswürdigen Crawlern und rDNS | Cache-Store `shieldon.dns.cache_store` | nichts nötig: ein Cache pro Server schlägt lediglich erneut nach |
| Edge-Sync-Lock | Cache-Store `shieldon.edge.lock_store` | der Cache-Store |
| Locks für Pipeline-Änderungen und Freigabeanfragen | Cache-Store `shieldon.settings.cache_store` | der Cache-Store |
| Session-ID (die Filter Multi-Session und Session-Limit zählen anhand dieser) | das Session-Cookie des Besuchers, verschlüsselt mit `APP_KEY`; die Zähler liegen im Zählerspeicher | derselbe `APP_KEY` auf jedem Server (beliebiger Session-Treiber) |
| CAPTCHA-Token | das Formular des Besuchers, signiert mit `APP_KEY` (oder `SHIELDON_CAPTCHA_SECRET`) | derselbe Schlüssel auf jedem Server |
| Skalierte Kopien von Slider-Hintergründen | `shieldon.captcha.drivers.slider.cache_path`, auf der eigenen Platte jedes Servers | nichts nötig: jeder Server dekodiert ein Bild einmalig |
| Honeypot-Fallen-Datei | `shieldon.honeypot.file`, mit der App eingecheckt; ihre Routen im Routen-Cache | das Deployment: Jeder Server erhält dieselbe Datei und führt damit `route:cache` aus |

Die [Systemseite](admin-panel.md) des Panels zeigt die ersten Zeilen
dieser Tabelle für die jeweilige Installation unter „Where data is kept“:
den Cache-Store der Zähler und Einstellungen samt Treiber,
Datenbankverbindung und Tabelle für Regeln, Protokolle und Einstellungen
bzw. die statt Shieldons Store gebundene Klasse sowie ob jeder Server
sie teilt (`file` wird als „one server only“ markiert, `array` als „counts
nothing“). Die [REST-API](api.md) liefert diese Angaben unter `storage`
in `GET /system`.

Die Image-, Proof-of-Work- und Slider-CAPTCHAs speichern nichts in der
Session: Ihre Token sind für die IP des Besuchers signiert und werden im
Zählerspeicher als verwendet markiert, sodass ein von einem Server
ausgestelltes Token von einem anderen nur akzeptiert wird, wenn jeder
Server denselben `APP_KEY` (oder das `secret` des Treibers unter
`shieldon.captcha.drivers`) und denselben Zählerspeicher besitzt. Auch
das Fehlerlimit des Sliders und seine Token liegen im Zählerspeicher und
funktionieren daher über alle Server hinweg, die ihn teilen. reCAPTCHA
und Turnstile werden beim jeweiligen Anbieter verifiziert.

Das Zeichnen eines CAPTCHAs kostet auf jeder Challenge-Seite CPU-Zeit,
gemessen im Test-Container (PHP 8.4, ohne Coverage-Erweiterung): rund
1,0 ms für das Bild-CAPTCHA, rund 3,6 ms für den Slider (zwei Bilder, eine
Seite von etwa 30 KB), nichts für Proof of Work, dessen Arbeit im
Browser stattfindet. Ein eigenes Slider-Hintergrundbild der Website wird
einmal pro Server dekodiert (ein 12-MP-PNG benötigt 95 bis 145 ms und
83 MB), danach wird eine skalierte Kopie aus `slider.cache_path`
(`storage/framework/cache/shieldon`, auf der eigenen Platte jedes Servers)
gelesen. Siehe [CAPTCHA-Treiber](captcha.md).

## Was gemeinsam genutzt werden muss

- **Eine Datenbank** für jeden Server (die Standardverbindung oder
  `SHIELDON_DB_CONNECTION`). Führen Sie die Migrationen einmalig aus.
- **Ein Cache-Store mit atomaren Locks** für die Zähler, den
  Einstellungs-Cache und den Edge-Sync-Lock: `redis`, `memcached` oder
  `database` (sowie `dynamodb`). Laravels
  [atomare Locks](https://laravel.com/docs/12.x/cache#atomic-locks) und
  `onOneServer()` setzen voraus, dass jeder Server mit demselben zentralen
  Cache-Server spricht. Richten Sie `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` und `shieldon.edge.lock_store` darauf
  aus oder lassen Sie sie `null` und machen ihn zum Standard-Store
  (`CACHE_STORE`).
- **Derselbe `APP_KEY`** (und `SHIELDON_CAPTCHA_SECRET`, falls gesetzt)
  auf jedem Server. Die Session-Filter (`MultiSessionFilter`,
  `SessionLimitFilter`) zählen anhand der Session-ID im Cookie des
  Besuchers, niemals anhand des Session-Inhalts, und Laravel behält eine
  gültige ID aus dem Cookie auf jedem Server bei, der sie entschlüsseln
  kann – selbst wenn der Session-Treiber dieses Servers keine Daten dafür
  vorhält. Sie benötigen also den gemeinsamen Zählerspeicher und einen
  einheitlichen `APP_KEY`, keinen gemeinsamen Session-Treiber und keine
  Sticky Sessions; Ihre Anwendung benötigt für ihre eigenen Daten
  möglicherweise dennoch einen gemeinsamen Session-Treiber. Derselbe
  Schlüssel entschlüsselt auch die im Panel gespeicherten
  Edge-Zugangsdaten.

## Was bei fehlender Freigabe bricht

- **Zähler im `file`- (oder `array`-)Store.** Jeder Server zählt für sich
  allein. Ein Angreifer, der Anfragen auf N Server verteilt, sendet das
  N-Fache des Limits, bevor ein Filter anschlägt; ein bereits auf einem
  Server verbrauchtes CAPTCHA-Token wird auf einem anderen erneut
  akzeptiert, und jeder Server verbraucht sein eigenes Lookup-Budget für
  vertrauenswürdige Crawler. `array` ist noch schlimmer: Er vergisst nach
  jeder Anfrage, sodass selbst auf einem einzigen Server nichts greift.
- **Einstellungen gecacht im `file`-Store.** Eine im Panel vorgenommene
  Änderung wird in den Cache des Servers geschrieben, der sie bearbeitet
  hat; die übrigen behalten die alten Einstellungen, bis ihr Eintrag
  abläuft (`shieldon.settings.cache_ttl`, standardmäßig eine Stunde).
  Setzen Sie `cache_ttl` auf `0`, um stattdessen bei jeder Anfrage die
  Tabelle auszulesen, oder teilen Sie den Store. Die Locks für
  Pipeline-Änderungen und Freigabeanfragen greifen jeweils nur auf einem
  Server.
- **Der Edge-Lock im `file`- oder `array`-Store.** Zwei Server (oder bei
  `array` zwei Prozesse) können gleichzeitig synchronisieren. Die
  Synchronisierung konvergiert trotzdem, einige Anbieter lehnen
  gleichzeitige Änderungen jedoch ab (Cloudflare erlaubt nur eine
  Bulk-Operation auf einmal; AWS WAF und Azure prüfen ein Lock-Token).
- **Ein anderer `APP_KEY` auf jedem Server.** Ein Server, der das
  Session-Cookie nicht entschlüsseln kann, startet eine neue Session, die
  der Multi-Session-Filter als weitere Session und das Session-Limit als
  weiteren Platz zählt: Echte Besucher werden herausgefordert oder in die
  Warteschlange gestellt. Ein auf einem Server signiertes CAPTCHA-Token
  wird auf einem anderen abgelehnt.

`php artisan shieldon:doctor` warnt vor jedem der oben genannten Stores;
er kann jedoch nicht erkennen, ob jeder Server denselben `APP_KEY`
besitzt.

## Queue-Worker

Protokolle, Benachrichtigungen und die Edge-Synchronisierung nach einer
Sperre sind gequeuete Jobs. Betreiben Sie Worker auf beliebig vielen
Servern, alle auf derselben Queue-Verbindung (`redis`, `database`,
`sqs`, …): Jeder Job läuft genau einmal auf dem Worker, der ihn
übernimmt. `SendAlertSummaries` und `SyncEdgeFirewall` beanspruchen ihre
Arbeit im gemeinsamen Zähler- bzw. Lock-Store, sodass niemals zwei Worker
dieselbe Zusammenfassung versenden oder gleichzeitig synchronisieren. Auf
der `sync`-Verbindung läuft die Arbeit während der Anfrage auf dem
Server, der sie entgegengenommen hat.

## Zeitplanung (Scheduling)

Führen Sie Laravels Scheduler (`php artisan schedule:run` jede Minute) auf
jedem Server oder auf einem einzelnen aus. Bei mehreren Servern
kennzeichnen Sie Aufgaben, die auf die gemeinsame Datenbank oder einen
Anbieter zugreifen, sodass sie einmal pro Cluster laufen.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
setzt voraus, dass der Standard-Cache-Store `database`, `memcached`,
`dynamodb` oder `redis` ist und von jedem Server geteilt wird (oder
`Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` belegt zusätzlich selbst den Edge-Lock, sodass ein
  trotzdem gestarteter zweiter Lauf überspringt (Exit 0); `onOneServer()`
  verhindert den Start von vornherein.
- `shieldon:edge-ranges` speichert die Bereiche in der Datenbank (Tabelle
  `shieldon_files`), wo jeder Server dieselbe Kopie liest; es genügt
  also, wenn ein Server sie aktualisiert. Jeder Server sieht eine
  Aktualisierung sofort, wenn der Einstellungs-Cache-Store geteilt wird,
  andernfalls sobald seine gecachte Kopie abläuft (`cache_ttl`); ein
  langlebiger Worker (Octane) liest den Cache höchstens einmal pro Minute
  neu ein. Lediglich `--path`, das eine Datei für reines PHP schreibt,
  gilt pro Server: Führen Sie dies auf jedem Server aus oder legen Sie das
  Verzeichnis auf gemeinsamen Speicher.

## Trusted Proxys hinter einem Load Balancer und einer Edge

Die Adresse des Clients muss jeden Hop überstehen:

- **Nur ein Load Balancer.** Konfigurieren Sie Laravels `TrustProxies`
  mit den Adressen oder dem Subnetz des Load Balancers; Shieldon liest
  `Request::ip()`.
- **Eine Edge (Cloudflare, CloudFront, Google, Azure Front Door) vor einem
  Load Balancer.** Setzen Sie `SHIELDON_TRUSTED_PROXY_PRESET` auf die
  Edge und tragen Sie das Subnetz des Load Balancers in
  `shieldon.trusted_proxies.proxies` ein: Shieldon vertraut dann den
  Bereichen der Edge und Ihrem Load Balancer und durchläuft
  `X-Forwarded-For` von rechts an beiden vorbei. Siehe
  [Edge-Firewalls](edge-firewalls.md).
- Konfigurieren Sie `TrustProxies` auch für den Rest der Anwendung und
  machen Sie die Server ausschließlich über den Load Balancer erreichbar,
  sonst kann sich ein Client direkt verbinden und in den Headern eine
  beliebige Adresse angeben.
- Tragen Sie die Adressen der Server, des Load Balancers und des
  NAT-Gateways in `shieldon.edge.never_block` sowie in die
  IP-Zulassungsliste ein, damit sie niemals an die Edge übertragen oder
  gesperrt werden.

## Ohne Laravel

Für eine reine PHP-Website gelten dieselben Regeln:

- Halten Sie Regeln, Protokolle, Einstellungen und den Edge-Sync-Status
  über die PDO-Stores in einer gemeinsamen Datenbank (`PdoRuleRepository`,
  `PdoLogRepository`, `PdoSettingsRepository`, `PdoEdgeStateRepository`).
- Halten Sie die Zähler in einem Store, den alle Server teilen:
  `PdoCounterStore` in derselben Datenbank (atomar) oder
  `SimpleCacheCounterStore` auf einem gemeinsamen PSR-16-Cache wie Redis
  (Read-then-write, sodass konkurrierende Anfragen eine Zählung verlieren
  können). Ein Cache pro Server (APCu, Dateien) zählt auf jedem Server
  separat, wie oben beschrieben.
- Geben Sie `ImageCaptcha`, `ProofOfWorkCaptcha` oder `SliderCaptcha` auf
  jedem Server dasselbe Secret.
- Führen Sie `EdgeSync` und `PruneExpired` per Cron auf einem Server aus
  oder schützen Sie sie mit einem eigenen Lock.
- `EdgeRanges::load($edge, $directory)` liest Dateien auf der lokalen
  Platte: Aktualisieren Sie sie auf jedem Server (`EdgeRanges::write()`)
  oder legen Sie das Verzeichnis auf gemeinsamen Speicher. Mit
  `EdgeRanges::toArray()` und `fromArray()` können Sie die aktualisierten
  Bereiche stattdessen in einem eigenen Store ablegen.

## Siehe auch

- [Installation](installation.md).
- [Ohne Laravel](without-laravel.md).
