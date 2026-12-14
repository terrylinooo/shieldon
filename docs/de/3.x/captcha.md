# CAPTCHA-Treiber

[Gesamte Dokumentation](README.md)

Ein herausgeforderter Besucher sieht eine Seite mit einem CAPTCHA. Das
Lösen hebt seine temporäre Sperre auf und setzt die Filterzähler zurück,
sodass die nächste Anfrage durchgeht. Diese Seite vergleicht die Treiber,
erklärt, wie die selbst gehosteten Treiber ihre Token verwalten, und
behandelt Proof of Work sowie das Slider-Puzzle im Detail: was jeder
beweist, was er nicht aufhält und welchen Aufwand er verursacht.

## Einen Treiber wählen

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) legt fest, was ein
herausgeforderter Besucher lösen muss; auf der Einstellungsseite des Panels
lässt sich der Treiber zur Laufzeit wechseln. Führen Sie nach dem Wechsel
(insbesondere zu `slider`, dessen Schlüssel, Cache-Verzeichnis und Views
geprüft werden) einmalig `php artisan shieldon:doctor` aus.

| Treiber | Was der Besucher tut | Drittanbieter |
|---|---|---|
| `image` (Standard) | Tippt die Zeichen eines mit GD gezeichneten Bildes ab. | Keiner. |
| `pow` | Nichts: Der Browser rechnet kurz und sendet das Formular selbst ab. | Keiner. |
| `slider` | Zieht ein Puzzleteil in die Lücke eines mit GD gezeichneten Bildes (oder nutzt die Pfeiltasten). | Keiner. |
| `recaptcha`, `recaptcha_v3` | Hakt Googles Kontrollkästchen ab oder tut nichts (v3 bewertet im Hintergrund). | Google. |
| `turnstile` | Meistens nichts; Cloudflare entscheidet. | Cloudflare. |

- Die Treiber `image` und `slider` benötigen die GD-Erweiterung
  (`ext-gd`); ohne sie erhält der erste herausgeforderte Besucher eine
  Fehlerseite.
- `recaptcha` und `recaptcha_v3` lesen `RECAPTCHA_SITE_KEY` und
  `RECAPTCHA_SECRET_KEY`; `turnstile` liest `TURNSTILE_SITE_KEY` und
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 Sekunden) bestimmt, wie
  lange Shieldon auf deren Antwort wartet.
- Bei `recaptcha_v3` gibt es für einen Besucher mit einem Score unter
  `min_score` (0.5) kein Ausweich-Puzzle; er sieht so lange die Meldung,
  dass die Prüfung fehlgeschlagen ist, bis die Sperre abläuft. Verlassen
  Sie sich daher bei Seiten, die Menschen unbedingt erreichen müssen,
  nicht allein auf diesen Treiber.
- Die Skripte der Anbieter müssen durch Ihre Content-Security-Policy
  erlaubt sein; Shieldons Seiten verwenden die Nonce aus
  `Vite::useCspNonce()`, sofern vorhanden.

Wie Sie einen eigenen Treiber hinzufügen, erfahren Sie unter
[Erweitern](extending.md).

## Die Challenge-Route

Das Formular sendet per POST an `captcha.route.path` (`shieldon/challenge`)
und leitet den Besucher zurück auf die ursprünglich angeforderte Seite.
Die Route läuft außerhalb der `web`-Middleware-Gruppe: Sie benötigt weder
Session noch CSRF-Token, und Middleware, die die Sprache anhand der Session
oder des Benutzers setzt, läuft dafür nicht – eine Seite nach einer
falschen Antwort erscheint daher in der Standardsprache der Anwendung.

`captcha.route.middleware` (`throttle:10,1`, 10 pro Minute) verhindert,
dass Clients die Anbieter über diese Route mit Verifizierungsanfragen
überfluten, und bremst automatisierte Solver aus.

## Selbst gehostete Token

Die drei selbst gehosteten Treiber führen keine Session: Das Formular
trägt ein Token, das an die IP-Adresse des Besuchers gebunden, für genau
einen Versuch gültig und im Zählerspeicher entwertet wird. Es wird mit
`SHIELDON_CAPTCHA_SECRET` signiert, sofern gesetzt, andernfalls mit einem
aus `APP_KEY` abgeleiteten Schlüssel. Beim Betrieb auf mehreren Servern
benötigt jeder denselben Schlüssel und denselben Zählerspeicher; siehe
[Betrieb auf mehreren Servern](several-servers.md).

## Proof of Work

Proof of Work (`pow`) folgt dem Prinzip von
[ALTCHA](https://altcha.org/): Die Seite veröffentlicht den SHA-256-Hash
eines zufälligen Salts und einer geheimen Zahl; ein Skript im Browser
probiert Zahlen durch, bis es sie findet, und sendet das Formular ab. Der
Server prüft die Antwort mit einem einzigen Hash. Das Skript wird direkt
in die Seite eingebettet, auch auf HTTP-Seiten; es gibt keine externe
Datei, kein Cookie und kein Tracking.

- Bewiesen wird lediglich, dass der Client JavaScript ausführt; CPU-Last
  zu erzeugen ist nicht das Ziel. Ein automatisierter Solver (dieselbe
  Suche in nativem Code) zahlt pro Token nur wenige Millisekunden, und das
  Lösen hebt das Challenge auf und setzt die Filterzähler zurück. Ein
  solcher Client wird also nur durch das Rate-Limit der Challenge-Route
  (`captcha.route.middleware`, 10 pro Minute) gebremst; auch die Eskalation
  greift bei ihm nicht. Um Scraper aufzuhalten, verschärfen Sie dieses
  Limit oder verwenden Sie `image`, `turnstile` oder `recaptcha`.
- `max_number` legt die Schwierigkeit fest, also die maximale Anzahl an
  Zahlen, die der Browser ausprobiert (1.000 bis 10.000.000). Worst Case
  beim Standardwert 250.000: etwa 0,3 Sekunden in Desktop-Chrome
  (gemessen), 1 bis 1,5 Sekunden auf einem Mittelklasse-Smartphone und
  etwa 3 Sekunden auf einem alten Einsteigergerät (geschätzt); der
  Durchschnitt liegt bei der Hälfte. Eine Verdopplung von `max_number`
  verdoppelt jeweils diese Zeiten.
- Bei einer Content-Security-Policy muss die Seite ihre Nonce übergeben
  (`Vite::useCspNonce()`; `FormOptions` ohne Laravel), sonst wird das
  Skript blockiert. Das Bild-CAPTCHA kommt ohne Skript aus. Bis das
  Skript läuft, nennt die Statuszeile die Abhilfe für den Fall, dass es
  nicht ausgeführt wird: JavaScript aktivieren oder die Website
  kontaktieren, falls deren Einstellungen die Prüfung blockieren.
- Nach einem fehlgeschlagenen Versuch wartet das Formular darauf, dass der
  Besucher den Button drückt, statt sich selbst abzusenden. In einem
  Hintergrund-Tab rechnet das Skript in längeren Zeitscheiben weiter.

## Slider-Puzzle

Das Slider-Puzzle (`slider`) folgt der Interaktion von
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD
schneidet eine puzzleteilförmige Lücke aus einem Bild, und der Besucher
zieht das Teil mit Maus, Finger oder Stift hinein oder bewegt es mit den
Pfeiltasten (Umschalttaste für zehn Pixel, Pos1 und Ende) und drückt
Eingabe oder den Button. Beim Loslassen wird der Schieberegler gesperrt,
angezeigt, dass die Antwort gesendet wird, und kurz darauf das Formular
abgeschickt; nichts wirkt wie ein Erfolg, bevor der Server die Antwort
geprüft hat. Nach einem fehlgeschlagenen Versuch wartet es auf den
Button, und das Teil lässt sich weiterhin bewegen.

### Was es nicht aufhält

Sein Vorteil gegenüber `image` ist die Bedienbarkeit auf Touchscreens,
nicht mehr. Machen Sie sich klar, was es nicht aufhält:

- **Blindes Raten.** Ein Skript, das das Bild gar nicht betrachtet und
  einen beliebigen x-Wert innerhalb des Bereichs absendet, besteht in
  (2 × tolerance + 1) / Positionen seiner Versuche: etwa 5 % bei den
  Standardwerten (gemessen: 5,4 % bei 4.000 Versuchen). Der Treiber lehnt
  Einstellungen über 6 % ab. Jeder Erfolg hebt das Challenge auf und setzt
  die Zähler zurück.
- **Finden der Lücke.** Sie ist im Bild deutlich sichtbar. Die Schattierung
  der Lücke ändert sich bei jedem Rendern, was einen Vergleich mit festem
  Faktor unterbindet; normalisiertes Template-Matching (ein OpenCV-Aufruf),
  Kantenerkennung oder ein Vision-Modell finden sie dennoch. Rechts von
  ihr kann ein schwächeres Schein-Objekt einer anderen Form eingeschnitten
  werden (niemals links von ihr, wo ein Besucher beim Ziehen vom Start aus
  zuerst darauf träfe): Das bringt Menschen dazu, auf die Form zu achten,
  hilft gegen Maschinen aber nichts, da die dunkelste oder die linkeste
  Lücke immer noch die echte ist.
- **Gefälschte Ziehbewegungen.** Die Prüfungen der Ziehbewegung
  (mindestens 300 ms, `min_duration`; eine Zeigerspur, die keine
  linealgerade Linie mit gleichmäßiger Geschwindigkeit ist) stammen vom
  Browser des Besuchers, und eine Tastaturantwort hat überhaupt keine
  Spur – ein Bot kann also beliebige gültige Daten senden. Sie erhöhen
  lediglich den Aufwand für ein Skript, nicht mehr.

### Das Fehlerlimit

Was ein Skript ausbremst, sind das Rate-Limit der Challenge-Route
(`captcha.route.middleware`, 10 pro Minute) und das **Fehlerlimit**: Nach
`max_misses` falschen Antworten (3) wartet ein Client – genauso gezählt wie
in den Filtern (eine IPv4-Adresse oder ein IPv6-Netz mit `ipv6_prefix`
Bits) – bis zu `miss_window` Sekunden (600), und sein Formular zeigt an,
wie viele Minuten noch verbleiben. Jede Antwort verbraucht ihren Versuch
beim Eintreffen, noch bevor sie geprüft wird, sodass auch gleichzeitig
abgesendete Antworten mitzählen. Ein blindes Skript kommt dann etwa in
einem von sechs Zeitfenstern durch (gemessen: 15,8 % von 3.000
Zehn-Minuten-Fenstern). Nur Antworten mit einem gültigen Token zählen,
sodass niemand eine andere Adresse aussperren kann. Gegen Scraper
verwenden Sie `turnstile` oder `recaptcha`.

Der Preis des Fehlerlimits: **Alle hinter derselben Adresse gelten als
ein Client.** Besucher hinter einem Carrier-NAT (CGNAT), in einem Büro
oder in einem `/64`-Netz einer Schule teilen es sich; macht einer von
ihnen drei Fehler, wartet jeder dort herausgeforderte Besucher bis zu zehn
Minuten. Die Stellschrauben: `max_misses` erhöhen, `miss_window`
verkürzen, `max_misses` auf `0` setzen, um das Limit auszuschalten (ein
blindes Skript besteht dann etwa 5,4 % seiner Versuche, nur gebremst durch
das Rate-Limit der Route), oder für eine Website mit vielen Besuchern
hinter geteilten Adressen einen anderen Treiber wählen.

### Prüfung einer Antwort

Nur x ist geheim und verlässt niemals den Server: Das Token trägt einen
HMAC davon, und der Server prüft das gesendete x sowie die Pixel
innerhalb von `tolerance` (4, von 1 bis 10) darum herum – höchstens 9 HMACs.
Eine Antwort pro Token, ob richtig oder falsch.

### Größe, Bilder und Aufwand

Das Bild ist `width` mal `height` groß (320 × 160; 200 bis 640 × 100 bis
400 Pixel) und das Puzzleteil `piece_size` (50; 30 bis 80). Jedes
`form()` erzeugt zwei Bilder, eingebettet als `data:`-URIs. Gemessen in
unserem Test-Container (PHP 8.4, ohne Coverage-Erweiterung): etwa 3,6 ms
CPU-Zeit gegenüber 1,0 ms bei `image` sowie eine Seite von rund 30 KB (ein
256-Farben-PNG-Bild mit etwa 9 KB, das Teil etwa 2,5 KB, Base64-kodiert).

`backgrounds` nimmt eigene Bilder entgegen (absolute Pfade zu JPEG-, PNG-,
GIF- oder WebP-Dateien mit höchstens 12 Megapixeln; etwa die doppelte
Puzzlegröße genügt völlig), schneidet sie passend zu und liefert sie als
JPEG aus, sofern GD dies unterstützt. Die erste Verwendung eines großen
Bildes dekodiert es (ein 12-MP-PNG: 95 bis 145 ms und 83 MB); eine auf die
doppelte Puzzlegröße skalierte Kopie wird im Prozess und in `cache_path`
(`storage/framework/cache/shieldon`; `null` hält sie nur im Prozess)
abgelegt, danach dauert eine Seite etwa 6 ms im selben Prozess und 17 ms
(5 MB) in einem neuen.

### Das Cache-Verzeichnis

- Nur ausgelieferte Seiten schreiben Kopien: Das Verzeichnis wird von der
  ersten Seite mit den Standardrechten abzüglich der umask angelegt – genau
  wie Laravels Datei-Cache es tut –, und jede Kopie ist nur für ihren
  Eigentümer lesbar. Artisan-Befehle schreiben dort niemals, sodass ein als
  root oder Deploy-Benutzer ausgeführter Befehl nichts hinterlässt, was
  der Webserver-Benutzer nicht verwenden kann; Octane-Worker behalten ihre
  Kopie im Prozess. Der Webserver-Benutzer muss in das Verzeichnis
  schreiben können.
- Eine Kopie wird nur verwendet, wenn sie dem Benutzer des lesenden
  Prozesses gehört und die skalierte Größe besitzt; eine neue Version des
  Bildes oder eine geänderte Puzzlegröße ersetzt die alte Datei. Kopien
  nicht mehr verwendeter Bilder bleiben liegen: Leeren Sie `cache_path`,
  nachdem Sie `backgrounds` geändert haben.
- Der Doctor meldet, als welcher Benutzer er das Verzeichnis geprüft hat.
  Die Systemseite des Panels (`GET /system`) läuft als Webserver-Benutzer
  und warnt, wenn dieser das Verzeichnis nicht beschreiben kann oder nicht
  dessen Eigentümer ist. `php artisan shieldon:doctor`, ausgeführt als
  Deploy-Benutzer oder root, vermerkt lediglich Eigentümer und Modus des
  Verzeichnisses, da ein vom Webserver erstelltes Verzeichnis nicht ihm
  selbst gehört; prüfen Sie im Panel oder führen Sie den Befehl als
  Webserver-Benutzer aus (`sudo -u www-data php artisan shieldon:doctor`).
  Beide warnen, wenn das Verzeichnis fehlt und nicht angelegt werden kann
  sowie wenn ein veröffentlichtes Layout oder eine Challenge-View die
  Styles des Sliders weglässt.

### Styles und Barrierefreiheit

- Das Bild skaliert mit der Seite herunter; das Skript rechnet
  Bildschirmpixel in Bildpixel um. Seine Styles liegen in Shieldons
  Challenge-Layout, das sie von jedem Treiber übernimmt, der `HasStyles`
  implementiert; eine eigene Seite benötigt `$captcha->styles()` in ihrem
  `<style>`. Ein veröffentlichtes Layout muss `@stack('styles')`
  beibehalten; siehe [Konfiguration](configuration.md). Wie bei `pow`
  erfordert eine CSP die Nonce, und die Statuszeile nennt die Abhilfe,
  falls das Skript blockiert wird.
- Barrierefreiheit: Der Schieberegler hat `role="slider"` samt aktuellem
  Wert, seine Tastaturanweisungen werden beim Fokussieren vorgelesen, und
  jede Tastaturbewegung aktiviert den Formular-Button. Ein Besucher, der
  das Bild nicht sehen kann, kann das Puzzle nicht lösen: Behalten Sie den
  Kontaktlink der Challenge-Seite (`pages.contact_url`) bei oder bieten
  Sie einen anderen Treiber an.

## Siehe auch

- [Funktionsweise](how-it-works.md): die temporäre Sperre, die ein CAPTCHA
  aufhebt.
- [Ohne Laravel](without-laravel.md): einen Treiber in reinem PHP bauen.
- [Erweitern](extending.md): ein eigener Treiber.
