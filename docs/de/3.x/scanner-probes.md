# Scanner-Probes

[Gesamte Dokumentation](README.md)

Schwachstellen-Scanner probieren auf jeder Website dieselben Pfade aus: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php` oder den Namen einer Webshell. Die Stufe `ProbeRule` lehnt solche Anfragen ab und sperrt einen Client, der weitere Versuche unternimmt. Diese Seite behandelt die Sperre, den Pfadkatalog, die Auswahl von Gruppen und das Schreiben von Mustern, warum Ihre eigenen Routen immer Vorrang haben und wie die Stufe Anfragen sieht, auf die keine Route antwortet. Außerhalb von Laravel siehe [Ohne Laravel](without-laravel.md).

## Was sie tut

`ProbeRule` lehnt eine Anfrage an einen Probe-Pfad – mit beliebiger Methode – ab, protokolliert sie mit dem Grund `scan_probe` und sperrt den Client, sobald er innerhalb von `probes.ban_window` Sekunden `probes.ban_after` solcher Anfragen gestellt hat (standardmäßig 3 innerhalb von 10 Minuten), für `probes.ban_seconds` (einen Tag; `0` oder `null` dauerhaft, was die Sperre auch an die [Edge-Firewalls](edge-firewalls.md) weitergibt). Jede Probe wird in jedem Fall abgelehnt: Der Zähler verschont lediglich einen Menschen, der einem einzelnen veralteten Link gefolgt ist, während ein Scanner Dutzende durchprobiert.

- Der Zähler wird im Zähler-Speicher gehalten und ist daher über Ihre Server hinweg gemeinsam nutzbar, sofern der Store geteilt wird (ein `array`-Store vergisst ihn nach jeder Anfrage, sodass nichts gesperrt wird, solange `ban_after` größer als 1 ist; der Doctor warnt davor).
- Es werden das aktuelle und das vorherige Zeitfenster addiert, sodass ein Scanner, der seine Probes genau an die Fenstergrenze legt, dennoch gezählt wird.
- Ein IPv6-Client wird anhand seines Netzes gezählt (`ipv6_prefix`, standardmäßig `/64`), wie beim Frequenzfilter; jede Adresse, die der Zähler erfasst, wird gesperrt.
- Gleichzeitig eintreffende Anfragen legen nur eine Sperre an.
- Die Sperre wird als `probe_ban` [gemeldet](alerts.md), was in `notifications.events` standardmäßig ausgeschaltet ist, da Probes zum Grundrauschen jeder öffentlichen Website gehören.

## Der Katalog

Die Pfade sind in Gruppen organisiert, liegen in `Shieldon\Core\Probes\DefaultCatalogue` und werden mit dem Paket aktualisiert:

| Gruppe | Beispiele |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/` in beliebiger Tiefe |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (nicht `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` in beliebiger Tiefe; `/pma/`, `/adminer/` ab dem Root-Verzeichnis |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | Pfade von Drupal, Joomla, Magento, TYPO3 und anderen CMS |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` ab dem Root-Verzeichnis |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` und deren Archive, `backup.zip`, `site.tar.gz`, `*.php.bak` sowie andere Editor-Kopien; `/backup/`, `/backups/` ab dem Root-Verzeichnis |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | Pfade von Routern, VPN-Gateways, Exchange, Tomcat, WebLogic und Solr |
| `php_files` | jede `.php`-, `.asp`-, `.aspx`- oder `.jsp`-URL; standardmäßig ausgeschaltet, für Anwendungen, die keine davon ausliefern |

Ein Muster, das ein gewöhnliches Wort ist (`backups`, `adminer`, `actuator`), greift nur ab dem Root-Verzeichnis, sodass `/settings/backups` weiterhin Ihnen gehört.

## Gruppen und Muster auswählen

In `config/shieldon.php`:

| Schlüssel | Inhalt |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Behalten Sie dies bei, damit Updates neue Pfade ergänzen, die Scanner inzwischen nutzen; ersetzen Sie es, wenn Sie eine eigene Liste pflegen möchten. |
| `probes.extra` | Eigene Gruppen oder zusätzliche Muster für eine gleichnamige Gruppe. |
| `probes.disabled_groups` | Ausgeschaltete Gruppen. |
| `probes.enabled_groups` | Eingeschaltete Gruppen aus `DefaultCatalogue::OFF`. |
| `probes.patterns` | Eigene Muster. |
| `probes.exceptions` | Pfade, die niemals Probes sind: Pfade, die Ihre Website ohne Route ausliefert oder früher ausgeliefert hat (eine Website, die von WordPress weggezogen ist, behält alte Links auf `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | Die Sperrparameter. |
| `probes.ban_cross_site` | Ob eine für eine andere Website gestellte Anfrage ebenfalls sperrt; siehe [Treffer, die nicht sperren](#treffer-die-nicht-sperren). |
| `probes.catch_unrouted` | Ob die globale `CatchProbes`-Middleware läuft; siehe [unten](#wie-probes-erreicht-werden-wenn-keine-route-antwortet). |

`DefaultCatalogue::OFF` benennt die Gruppen, die ausgeschaltet bleiben, sofern Sie sie nicht einschalten (`php_files`), und die beiden Gruppeneinstellungen speichern nur Ihre Abweichungen davon. Eine in einem späteren Release hinzukommende Gruppe ist eingeschaltet, es sei denn, das Release liefert sie in `OFF` aus, weil sie Pfade treffen könnte, die eine normale Anwendung ausliefert; in beiden Fällen bleiben Ihre gespeicherten Einstellungen unverändert.

Auf der Seite [Regelkomponenten](rule-components.md) im Panel schaltet die Karte der Stufe die Gruppen aus und ein, nimmt Ihre eigenen Muster und Ausnahmen entgegen, legt die Sperre fest, listet die Muster jeder Gruppe auf und testet einen Pfad gegen die gespeicherten Optionen – einschließlich der Route, die ggf. darauf antwortet (und ob diese Route den Pfad nur nachschlägt, siehe unten); sie zeigt an, wenn die Stufe ausgeschaltet ist und daher nichts ablehnt. Wie überall überschreiben die Einstellungen im Panel die Konfigurationsdatei.

## Muster schreiben

Ein Muster wird wie im Katalog geschrieben, ohne reguläre Ausdrücke:

| Muster | Treffer |
|---|---|
| `/wp-login.php` | Genau dieser Pfad ab dem Root-Verzeichnis. |
| `/wp-admin/` | Abschließendes `/`: der Pfad und alles darunter. |
| `/*.sql` | `*` steht für beliebige Zeichen innerhalb eines Segments. |
| `**/.env` | Ein erstes Segment `**` greift in beliebiger Tiefe: gleichermaßen auf `/.env`, `/api/.env` und `/laravel/core/.env`. |

Groß- und Kleinschreibung werden ignoriert. Ein Muster benötigt außer `*` und `/` mindestens 3 Zeichen und höchstens 8 Sternchen, sodass keines jeden Pfad abdecken kann. Ein Muster darf ein Segment nicht mit einem Punkt beenden, da kein verglichener Pfad diesen behält.

Pfade werden dekodiert und aufgelöst verglichen, ein `\` wird als `/` gelesen, jedes Segment wird am NUL-Byte abgeschnitten und von abschließenden Punkten sowie Leerzeichen befreit, sodass `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` und `/.env.` alle zu `/.env` werden.

## Eine Route Ihrer App hat immer Vorrang

Ein Pfad, auf den eine Route antwortet, ist niemals eine Probe, ganz gleich, was die Muster besagen: Eine Anwendung, die `/info.php` ausliefert, behält diese Route.

- Routen, die auf alles antworten, zählen nicht: die Fallback-Route, eine Catch-all-Route (nur Parameter, von denen einer `/` akzeptiert, wie `/{any}` mit `->where('any', '.*')` oder `->where('page', '.+\.html')`) sowie die Fallen des Honeypots.
- Eine Route, die den Pfad nachschlägt, zählt, solange sie den Pfad ausliefert, und zählt nicht mehr, sobald sie mit 404 antwortet: eine Route nur mit Parametern (`/{user}/{repo}`, `/{slug}`) oder ein Präfix mit einem Parameter, der `/` akzeptiert (`storage/{path}`, die das lokale Laufwerk ausliefert, `/docs/{path}`). So behält `/{slug}` die Seite `/backup`, wenn sie existiert, und lehnt sie ab, wenn nicht, und `/storage/exports/data.sql` lässt sich herunterladen, solange die Datei vorhanden ist. Dies gilt auch, wenn die `shieldon`-Middleware auf dieser Route oder global läuft: Die Firewall hat die Anfrage durchgelassen, die Route hat 404 geantwortet, und allein die Probe-Stufe prüft erneut (keine andere Stufe zählt die Anfrage zweimal), es sei denn, eine Stufe hat die Anfrage direkt zugelassen (die Zulassungsliste, ein vertrauenswürdiger Crawler).
- Ob ein Parameter `/` akzeptiert, wird ermittelt, indem sein Muster gegen Beispielpfade getestet wird; ein ungewöhnliches Muster kann dabei übersehen werden. Geben Sie einer solchen Route ein festes Segment oder tragen Sie ihre Pfade als Ausnahmen ein.
- Das Nachschlagen verwendet Schema und Host, wie die Anwendung sie sieht (Domain-Routen, `https`-Routen, ein weitergeleiteter Host eines vertrauenswürdigen Proxys), und bindet niemals ein Route-Model, sodass die laufende Anfrage ihre Models behält.
- Ein Pfad, auf den eine Route nur für andere HTTP-Methoden antwortet (ein 405), wird ebenfalls nicht abgefangen.

`shieldon:doctor` listet die Pfade des Katalogs auf, auf die Ihre festen Routen antworten, damit Sie erkennen, ob die Route beabsichtigt ist (tragen Sie den Pfad zur Klarstellung in `probes.exceptions` ein) oder etwas ausliefert, was sie nicht ausliefern sollte.

### Single-Page-Apps und Catch-all-Routen

Eine Single-Page-App oder eine Catch-all-Route leitet jeden Pfad an denselben Handler weiter, sodass für die Stufe kein Probe-Pfad jemals „Ihnen“ gehört und sie jeden davon ablehnt, bevor der Handler ausgeführt wird. Bei jeder Anfrage, die diese Route annimmt, werden vor der Ausführung des Handlers die Einstellungen gelesen und der Pfad gegen den Katalog abgeglichen (beides einmal pro Container kompiliert). Wenn Ihr Frontend eine Route bedient, die ein Muster auflistet (eine `/backups`-Seite, eine `/adminer`-Ansicht), nehmen Sie sie in `probes.exceptions` auf oder schalten Sie deren Gruppe aus; der Tester im Panel zeigt Ihnen, welches Muster auf einen Pfad passt.

## Wie Probes erreicht werden, wenn keine Route antwortet

![Wie eine Scanner-Probe die Firewall erreicht: Nicht geroutete 404-Antworten werden von der globalen Middleware CatchProbes abgefangen, Catch-all-Routen wie fallback oder /{any} mit where('any', '.*') werden bei RouteMatched gestoppt, bevor ihr Handler läuft, Nachschlage-Routen werden nur geprüft, wenn sie mit 404 antworten (wobei nur die Probe-Stufe erneut läuft, falls die Firewall bereits gelaufen ist), und feste Anwendungsrouten gewinnen immer.](../../images/probes.svg)

Die meisten Probes treffen auf keine Route, sodass die `shieldon`-Middleware, die auf Routen läuft, sie nie zu sehen bekommt. Der Service Provider fügt `CatchProbes` am Ende der globalen Middleware hinzu (`probes.catch_unrouted`, standardmäßig aktiv) und horcht auf das `RouteMatched`-Event des Routers:

- Wenn der Router für eine Probe die Fallback- oder eine Catch-all-Route wählt, antwortet die Firewall, bevor der Handler der Route ausgeführt wird, sodass der Handler sie nie sieht.
- Andernfalls lässt die Middleware die Anfrage passieren und wird nur bei einem 404 tätig. Dann kompiliert sie den Katalog (einmal pro Container: auch unter Octane pro Anfrage, wie die Pipeline) und führt bei einer Probe die Firewall für die Anfrage aus.

Eine Anfrage, die von einer festen Route Ihrer App beantwortet wird – einschließlich der Startseite –, kostet lediglich das Auslesen des Statuscodes und sonst nichts; die Firewall läuft pro Anfrage höchstens einmal, unabhängig davon, wie beide platziert sind. Eine Anfrage, deren `Host`-Header Symfony ablehnt (kein gültiger Hostname oder keiner Ihrer vertrauenswürdigen Hosts), wird dennoch geprüft und protokolliert; keine Ihrer Routen gilt in diesem Fall als dafür zuständig.

Der Doctor warnt, wenn die Stufe solche Anfragen auf keinem Weg sehen kann: wenn `CatchProbes` aus der globalen Middleware entfernt wurde oder `catch_unrouted` ohne globale `shieldon`-Middleware deaktiviert ist. Eine vor der Anwendung gecachte Seite (ein CDN, eine vom Webserver direkt ausgelieferte statische Datei) erreicht PHP niemals; ebenso wenig eine Probe, die der Webserver selbst abweist, wie `/.git/config` unter einer Regel, die Dotfiles sperrt.

## Treffer, die nicht sperren

Alles Übrige funktioniert wie beim [Honeypot](honeypot.md):

- Eine interne Adresse wird abgelehnt, aber niemals gesperrt.
- Eine manuelle Sperre bleibt unverändert bestehen.
- Ein Client, der den User-Agent eines vertrauenswürdigen Crawlers angibt, ohne verifiziert zu werden, wird für höchstens 10 Minuten gesperrt.
- Eine Browser-Anfrage, die für eine andere Website gestellt wurde (ein `<img>` auf einer fremden Seite, das auf `/.env` zeigt), wird abgelehnt, aber nicht gesperrt, sofern Sie nicht `probes.ban_cross_site` aktivieren; siehe [Anfragen für andere Websites sperren](cross-site-bans.md), was dieser Schalter abfängt und was nicht.

Belassen Sie die Stufe wie im Standard unterhalb der IP-Regel, der gespeicherten Regeln und der vertrauenswürdigen Crawler; geben Sie Ihre eigenen Sicherheits-Scanner frei, bevor Sie sie auf die Website richten.

## Siehe auch

- [Honeypot](honeypot.md).
- [Anfragen für andere Websites sperren](cross-site-bans.md).
- [Regelkomponenten](rule-components.md): Die Karte der Stufe und ihr Pfad-Tester.
