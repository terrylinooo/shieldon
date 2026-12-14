# Honeypot

[Gesamte Dokumentation](README.md)

Scanner extrahieren API-Endpunkte aus den Skripten einer Website und probieren sie aus. Der Honeypot liefert ihnen gezielt Fundstellen: Köder-URLs, die wie Zahlungs-, Bestell- und Konto-Endpunkte aussehen, in Ihrem gebauten JavaScript versteckt sind und niemals von einem Menschen aufgerufen werden. Diese Seite beschreibt, was beim Aufruf einer solchen URL geschieht, welche Anfragen ohne Sperre abgelehnt werden, wie Sie die Fallen mit dem Vite-Plugin einrichten und wie sie dauerhaft funktionsfähig bleiben. Außerhalb von Laravel siehe [Ohne Laravel](without-laravel.md).

![Der Honeypot: shieldon:honeypot generate schreibt Köderpfade nach shieldon-honeypot.json; das Vite-Plugin verteilt Ködercode in den gebauten JavaScript-Chunks; ein Scanner, der einen Köder aufruft, wird abgelehnt und gesperrt, während eine Cross-Site-Browseranfrage standardmäßig abgelehnt und protokolliert, aber nicht gesperrt wird.](../../images/honeypot.svg)

## Was eine Falle tut

Eine Anfrage an eine Falle – mit beliebiger Methode – wird abgelehnt und die Adresse für `honeypot.ban_seconds` gesperrt (einen Tag; `0` oder `null` dauerhaft, was die Sperre auch an die [Edge-Firewalls](edge-firewalls.md) weitergibt; eine ablaufende Sperre bleibt in der Anwendung). Sie wird mit dem Grund `honeypot` protokolliert und als `honeypot_ban` [gemeldet](alerts.md). Die Sperrdauer lässt sich zur Laufzeit auf der Karte der Stufe auf der Seite [Regelkomponenten](rule-components.md) ändern.

## Treffer, die nicht sperren

Einige Treffer werden abgelehnt, ohne eine Sperre auszulösen, damit niemand den Honeypot gegen Ihre eigenen Besucher richten kann:

- Eine Browser-Anfrage, die nicht vom eigenen Skript der Website über `fetch` ausgelöst wurde: Nur `Sec-Fetch-Site` `same-origin` (oder `none`), `Sec-Fetch-Dest` `empty`, `Sec-Fetch-Mode` `cors` (oder `same-origin`) und fehlendes `Sec-Purpose` führen zu einer Sperre. Ein `<img>` auf einer anderen Website, das auf eine Falle zeigt, ein Link dorthin sowie ein `<a ping>` oder `<link rel=prefetch>` in von Ihren Nutzern gepostetem HTML sperren niemanden. Eine Anfrage ohne diese Header (Scanner, Skripte, Kommandozeilen-Clients) wird gesperrt, sofern sie kein `Sec-Purpose` sendet (ein Prefetch oder Prerender).

  Die Header stammen vom Client selbst: Ein Scanner, der bei jeder Anfrage `Sec-Fetch-Site: cross-site` mitschickt, entgeht der Sperre. Jede seiner Anfragen an eine Falle wird zwar weiterhin abgelehnt und protokolliert, seine Adresse wird jedoch nicht für den Rest der Website gesperrt. Um ihn trotzdem zu sperren, aktivieren Sie `honeypot.ban_cross_site` (im Panel *Ban requests made for other sites*, standardmäßig aus): Eine Anfrage mit `Sec-Fetch-Site: cross-site` oder `same-site` sperrt dann unabhängig von den übrigen Headern. Der Preis dafür ist genau der Angriff, den der Standard verhindert: Jede beliebige Seite, die Ihre Besucher öffnen, kann eine Falle in ein `<img>` einbauen und sie dadurch sperren lassen. Eine Falle ist in Ihren Skripten versteckt, sodass eine Seite zunächst Ihr Bundle auslesen müsste, um eine zu finden; siehe [Anfragen für andere Websites sperren](cross-site-bans.md).
- Eine interne Adresse (Loopback, privat, CGNAT). Hinter einem Proxy, dem `TrustProxies` nicht vertraut, sieht jeder Client aus wie der Proxy; ihn zu sperren würde alle aussperren. Richten Sie zuerst Ihre vertrauenswürdigen Proxys ein; `shieldon:doctor` warnt, wenn jeder Adresse vertraut wird, da ein gefälschtes `X-Forwarded-For` auf einem ohne Proxy erreichbaren Server sonst jede beliebige Adresse sperren lassen kann.

## Einrichtung

1. Erzeugen Sie die Fallen-Datei und committen Sie sie mit der Anwendung:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Dies schreibt `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) mit Pfaden wie `/api/v2/payments/paypal/capture/8f3a1c` oder `/billing/invoices/2210984/pdf`. Ein Pfad, auf den eine Route Ihrer App, das Panel oder das Herausforderungsformular antwortet, wird niemals erzeugt. `shieldon.honeypot.count` und `shieldon.honeypot.keywords` enthalten die Standardwerte.

2. Fügen Sie das Vite-Plugin hinzu, das die Datei beim Build einliest:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Es fügt Code, der die Fallen benennt (Endpunkt-Maps, Routentabellen, Request-Helper), nach der Minifizierung an Anfang, Mitte und Ende des ersten, mittleren und letzten JavaScript-Chunks ein. Der Code wird niemals aufgerufen: Er führt nichts aus und sendet keine Anfragen. Source Maps bleiben intakt; CSS und andere Dateien werden nicht berührt, ebenso wenig ein Server-(SSR-)Bundle. Führen Sie es vor Plugins auf, die die gebauten Dateien hashen oder auflisten (Subresource Integrity, Precache-Manifest einer PWA), damit diese den endgültigen Code sehen. Unter `vite dev` tut es nichts, und es benötigt kein zusätzliches Paket.

   | Option | Funktion |
   |---|---|
   | `file` | Die Fallen-Datei, relativ zum Verzeichnis der Vite-Konfiguration (`shieldon-honeypot.json`). |
   | `base` | Der Pfad einer Anwendung, die aus einem Unterverzeichnis ausgeliefert wird, etwa `'/shop'`, vor jeder Falle eingefügt. |
   | `positions` | Wo im Chunk der Code eingefügt wird (`['start', 'middle', 'end']`). |
   | `chunks` | Ein Filter für die zu verwendenden Chunks. |
   | `missing` | `'warn'` (Standard), `'error'` oder `'ignore'`, wenn keine Fallen-Datei existiert. |
   | `enabled` | `false` schaltet das Plugin aus. |

3. Deployen Sie gemeinsam mit der Fallen-Datei. Der Service Provider leitet jede Falle durch die Firewall, sodass eine Falle auch dann abgefangen wird, wenn die `shieldon`-Middleware nur in der `web`-Gruppe läuft. Führen Sie in Produktion `php artisan route:cache` aus: Ohne Routen-Cache liest jede Anfrage die Fallen-Datei und registriert deren Routen neu (der Doctor warnt davor). Erneuern Sie den Routen-Cache nach einer neuen Fallen-Datei; unter Octane starten Sie die Worker neu. Auf [mehreren Servern](several-servers.md) wird die Datei wie der Code bei jedem Deploy mit ausgeliefert.

### Ohne Vite

`php artisan shieldon:honeypot list --json` gibt die Pfade als JSON-Liste aus, damit Ihr Build sie auf Ihre Weise in ein Skript einbetten kann: als Zeichenketten, die jeder Scanner beim Lesen des Skripts für Endpunkte hält. Da die Datei reines JSON ist, können Sie die Pfade auch von Hand bearbeiten (`shieldon:doctor` meldet, wenn sie nicht mehr lesbar ist).

### Ziggy und Wayfinder

Die Fallen-Routen haben keinen Namen, sodass Ziggys `@routes` und Wayfinders benannte Routen sie niemals auf einer Seite auflisten; stattdessen sind sie mit dem Routen-Standardwert `_shieldon_trap` markiert. Falls ein eigenes Werkzeug jeden Routenpfad auflistet, schließen Sie Routen mit diesem Standardwert aus. Wayfinder erzeugt zudem pro Controller eine Action-Datei, im Fall von `HoneypotController` also eine mit den Fallenpfaden unter einem sprechenden Namen: Importieren Sie diese niemals (auch keinen Barrel des `Shieldon`-Namespace), oder löschen Sie `resources/js/actions/Shieldon` nach `php artisan wayfinder:generate`.

## Fallen verwalten

`shieldon:honeypot list` zeigt die Fallen an; `shieldon:honeypot check` schlägt fehl, wenn zwischenzeitlich eine Route der App auf eine davon antwortet; `shieldon:doctor` nennt die Anzahl der Fallen oder meldet, dass der Honeypot nicht eingerichtet ist. Um die Fallen zu rotieren, führen Sie `generate --force` aus, bauen das Frontend neu und deployen beides zusammen. Die Stufe liest eine neue oder bearbeitete Fallen-Datei bei der nächsten Anfrage ein, aber bei gecachten Routen bleiben die zwischengespeicherten Fallen-Routen aktiv, bis Sie erneut `php artisan route:cache` ausführen (starten Sie auch Octane-Worker neu).

Laravel gleicht Routen unter Beachtung der Groß-/Kleinschreibung ab, sodass `/API/V2/...` für eine Falle `/api/v2/...` die Firewall nur erreicht, wenn die `shieldon`-Middleware auf jeder Anfrage läuft; andernfalls gibt es wie bei jedem unbekannten Pfad ein 404. Die Routen werden auch dann registriert, wenn die Stufe ausgeschaltet ist, und antworten dann mit 404.

## Position in der Reihenfolge

`HoneypotRule` steht in `shieldon.stages` und ist standardmäßig aktiv; ohne Fallen-Datei tut die Stufe nichts außer einem `stat()` pro Anfrage. Belassen Sie sie wie im Standard unterhalb der IP-Regel, der gespeicherten Regeln und der vertrauenswürdigen Crawler (die [Reihenfolgenprüfung](rule-components.md) warnt andernfalls): Eine zugelassene Adresse und ein vertrauenswürdiger Crawler, der Skripte rendert und möglicherweise einer gefundenen URL folgt, überspringen die Stufe dadurch.

Ein Client, der den User-Agent eines Crawlers vorgibt, den die Stufe für vertrauenswürdige Crawler nicht verifizieren konnte (Lookup-Budget aufgebraucht oder DNS-Fehler), wird für höchstens 10 Minuten gesperrt; ist diese Stufe ausgeschaltet, unterhalb des Honeypots angeordnet oder steht `deny_impostors` auf `false`, prüft nichts die Behauptung, und der Client wird wie jeder andere gesperrt. Ein Besucher, der bereits unter einer temporären Sperre steht, erhält bei einer Falle wie auf jeder anderen Seite die Herausforderungsseite: Die Sperre folgt erst nach der temporären Sperre. Geben Sie Ihre eigenen Monitore und Sicherheits-Scanner frei, bevor Sie sie auf die Website richten.

## Siehe auch

- [Scanner-Probes](scanner-probes.md): Die andere Stufe, die bei einer URL sperrt, die kein regulärer Besucher aufruft.
- [Anfragen für andere Websites sperren](cross-site-bans.md).
- [Artisan-Befehle und die Facade](artisan.md): `shieldon:honeypot`.
