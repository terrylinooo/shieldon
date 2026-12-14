# Admin-Panel

[Alle Dokumentationen](README.md)

Das Admin-Panel zeigt, was Shieldon blockiert hat, und ermöglicht es Ihnen, Regeln, Limits und Edge-Firewalls ohne erneutes Deployment anzupassen. Diese Seite gibt einen Überblick über alle Bereiche des Panels und behandelt anschließend das Audit-Log, die Systemseite sowie Ihr eigenes Logo. Anmeldung, Konten, Rollen und die Zwei-Faktor-Authentifizierung werden unter [Panel-Konten](panel-accounts.md) beschrieben.

## Wo es sich befindet

Das Panel ist unter `/shieldon` (`shieldon.panel.path`, `SHIELDON_PANEL_PATH`) auf dem eigenen Host der Anwendung erreichbar, sofern `shieldon.panel.domain` keinen anderen Host festlegt. In keiner Umgebung lässt sich im Panel etwas ohne Anmeldung öffnen.

- Die zugehörige JSON-API läuft unter `shieldon.panel.middleware` (`web`), nutzt also Ihre Sitzung und prüft das CSRF-Token. Diese Middleware muss zwingend eine Sitzung starten und das CSRF-Token prüfen, genau wie `web`: Ohne diese Token-Prüfung könnte eine andere Website Adressen in Ihrem Namen sperren.
- Jede Antwort des Panels untersagt die Einbettung in einem Frame (`X-Frame-Options` und CSP `frame-ancestors`).
- `shieldon.panel.path` darf nicht leer sein (andernfalls würde das Panel die Startseite der Anwendung übernehmen); setzen Sie `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) auf `false`, um das Panel abzuschalten. Bei gecachten Routen müssen Sie nach dem Ein- oder Ausschalten erneut `php artisan route:cache` ausführen.
- Die gebauten Dateien des Panels werden durch `shieldon:install` veröffentlicht; veröffentlichen Sie sie nach jedem Upgrade erneut (siehe [Installation](installation.md)).

Das Panel besitzt ein einheitliches helles Design; es bleibt auch dann hell, wenn das System auf den Dunkelmodus eingestellt ist.

## Die Seiten

| Seite | Berechtigung | Was sie anzeigt |
|---|---|---|
| Dashboard | `dashboard:view` | Abgelehnte, per Challenge geprüfte und in die Warteschlange gestellte Anfragen der letzten `panel.dashboard_days` Tage (7; 1 bis 90), blockierte Anfragen pro Tag, die aktiven Regeln, die Konfiguration und die letzte Synchronisierung der Edge-Firewalls. |
| Regeln | `rules:view` | Die gespeicherten Zulassungen und Sperren sowie den Status jeder Sperre an der Edge; Regeln hinzufügen, ändern und aufheben. |
| Protokolle | `logs:view` | Die von der Firewall abgewehrten Anfragen, gefiltert nach IP-Adresse, Aktion, Grund und Zeitpunkt. |
| [Regelkomponenten](rule-components.md) | `components:view` | Die Prüfstufen in ihrer Reihenfolge, ihre Optionen und Schalter, die im Panel erstellten Komponenten sowie einen Testlauf. |
| [Edge-Firewalls](edge-firewalls.md) | `edge:view` | Die Anbieter, ihre Einstellungen und letzte Synchronisierung, die jeweils gehaltenen Adressen sowie die Adressbereiche der Edge-Netzwerke. |
| [Einstellungen](configuration.md) | `settings:view` | Die Laufzeiteinstellungen und Ihr eigenes Logo. |
| [System](#systemseite) | `system:view` | Wie die Installation eingerichtet ist und ob sie fehlerfrei läuft. |
| [Benutzer](panel-accounts.md) | `users:view` | Die Konten des Panels, ihre Rollen und Berechtigungen. |
| [Audit-Log](#audit-log) | `audit:view` | Wer was geändert hat. |
| [Freigaben](mcp.md) | `approvals:view` | Welche Änderungen KI-Agenten angefordert haben. |
| [API-Schlüssel](api.md) | `api_keys:view` | Die Schlüssel für die REST-API und den MCP-Server. |

![Das Dashboard des Shieldon-Admin-Panels: abgelehnte, per Challenge geprüfte und in die Warteschlange gestellte Anfragen der letzten 7 Tage, blockierte Anfragen pro Tag, die aktiven Regeln und die Konfiguration.](../../images/panel-dashboard.png)

![Die Seite Regeln: eine Zulassung oder Sperre für eine IP-Adresse hinzufügen sowie die gespeicherten Regeln mit dem Status jeder Sperre an der Edge.](../../images/panel-rules.png)

![Die Seite Protokolle: Filter nach IP-Adresse, Aktion, Grund und Zeitpunkt sowie die von der Firewall abgewehrten Anfragen.](../../images/panel-logs.png)

Der Server prüft die Berechtigung bei jedem API-Aufruf; das Panel blendet lediglich aus, was ein Konto nicht verwenden darf.

## Das Kontomenü

Das Konto, mit dem Sie angemeldet sind, befindet sich ganz unten im Menü: Ein Klick darauf öffnet ein Menü mit Ihrem **Konto** (Passwort und Zwei-Faktor-Authentifizierung), den **API-Schlüsseln** (mit `api_keys:view`), der Sprache (English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia oder العربية mit Rechts-nach-links-Layout; standardmäßig das Gebietsschema der App, bis Sie eine andere Sprache wählen, die dieser Browser sich merkt) und **Abmelden**. Der Link **API-Dokumentation** oben rechts (mit `api_keys:view`) öffnet die Referenz für die [REST-API](api.md) und [MCP](mcp.md).

Im Gate-Modus zeigt das Menü den Benutzer der App an und bietet nur die Sprachauswahl; siehe [Stattdessen die Benutzer Ihrer App verwenden](panel-accounts.md).

## Audit-Log

Jede im Panel vorgenommene Änderung wird in einem Audit-Log (der Tabelle `shieldon_audit`) protokolliert: Regeln, Einstellungen und Edge-Zugangsdaten, die Regelkomponenten und die Reihenfolge der Pipeline, die Edge-Sperrlisten und -Bereiche, eine angeforderte Synchronisierung, das Logo, Konten, Rollen und Berechtigungen, die Zwei-Faktor-Pflicht sowie das eigene Passwort und der zweite Faktor jeder Person. Ebenso protokolliert werden:

- jede Anmeldung und jede Bestätigung einer sensiblen Änderung (mit dem verwendeten zweiten Faktor: ein App-Code oder ein Wiederherstellungscode einschließlich der Anzahl der verbleibenden Codes);
- jedes falsche Passwort und jeder falsche Code (mit dem versuchten Benutzernamen sowie einem falschen Code beim Einrichten eines zweiten Faktors) sowie jede Abmeldung;
- Änderungen durch `shieldon:admin`, `shieldon:ban`, `shieldon:unban` und `shieldon:pipeline --reset`, jeweils unter „artisan“ und dem Namen des Befehls;
- jeder erstellte oder widerrufene API-Schlüssel, jede damit vorgenommene Änderung und jeder abgelehnte Schlüssel (siehe [REST-API](api.md)) sowie jede Freigabeanfrage und die dazugehörige Entscheidung (siehe [KI-Agenten und MCP](mcp.md)).

Jeder Eintrag nennt den Akteur (das Konto, den API-Schlüssel samt zugehörigem Konto oder im Gate-Modus die E-Mail-Adresse, den Namen bzw. die ID des App-Benutzers), die Aktion, die betroffene Adresse oder das betroffene Konto, die Werte vorher und nachher sowie die IP-Adresse und den Browser der Anfrage. Automatische Änderungen ohne menschlichen Auslöser (eine Sperre durch einen Filter, ein Aufruf der Facade aus Ihrem Anwendungscode, die geplanten Befehle) werden nicht protokolliert.

Geheimnisse werden niemals aufgezeichnet: kein Passwort, kein Code, kein TOTP-Geheimnis und kein Wiederherstellungscode; bei Edge-Zugangsdaten wird nur vermerkt, ob sie anhand ihres Schlüssels gesetzt, gelöscht oder auf die Konfiguration zurückgesetzt wurden. Der Name wird in den Eintrag kopiert, sodass er auch nach dem Löschen des Kontos lesbar bleibt.

![Die Seite Audit-Log: Filter nach Akteur, Bereich, Ereignis und Zeitpunkt sowie Einträge für Anmeldungen und für Regeln, die von Panel-Konten oder über shieldon:ban auf der Kommandozeile hinzugefügt oder geändert wurden, mit Adresse und Browser des Ursprungs.](../../images/panel-audit.png)

Die Seite Audit-Log (Konten mit `audit:view`: standardmäßig Inhaber und Administratoren) listet die Einträge mit den neuesten zuerst, filterbar nach Akteur, Bereich, Ereignis und Zeitpunkt; jeder Eintrag lässt sich aufklappen, um die Änderung im Detail zu sehen. Das Protokoll nennt die Rolle und Berechtigungen jedes Kontos sowie die Adressen, von denen aus sich Personen anmelden, einschließlich Kontodetails, die die Seite Benutzer verbergen würde; vergeben Sie `audit:view` daher mit Bedacht. Das Speichern eines Kontos oder der Zwei-Faktor-Pflicht ohne tatsächliche Änderung erzeugt keinen Eintrag. `shieldon:prune` löscht Einträge, die älter als `shieldon.audit.retention_days` (365 Tage; `null` behält alle) oder `--audit-days` sind.

## Systemseite

Die Systemseite (`system:view`: standardmäßig Inhaber und Administratoren) zeigt, wie die Installation eingerichtet ist und ob sie fehlerfrei läuft, sodass Sie dafür weder `.env` öffnen noch Artisan ausführen müssen:

![Die Systemseite: die Karte Installation mit Shieldon-, PHP- und Laravel-Version, Produktionsumgebung, deaktiviertem Debug-Modus, Status des Anwendungsschlüssels, Panel-Pfad, Anmeldemodus und Cache-Status sowie der Anzeige von Umgebungsvariable und Konfigurationsschlüssel für jede konfigurierbare Einstellung.](../../images/panel-system.png)

- **Installation:** die Versionen von Shieldon, PHP und Laravel, `APP_ENV`, der Debug-Modus, ob `APP_KEY` gesetzt ist, Pfad, Domain und Anmeldemodus des Panels sowie ob die Konfiguration und die Routen gecacht sind. Wenn sie gecacht sind, greift eine Änderung an `.env` erst nach `php artisan config:cache` (oder `config:clear`), und das Ein- oder Ausschalten des Panels, der REST-API oder des MCP-Servers erst nach `php artisan route:cache` (oder `optimize`); die Seite weist ausdrücklich darauf hin.
- **Funktionen:** jeder Schalter mit seinem aktuellen Wert und der Umgebungsvariablen, die ihn festlegt: die Firewall, das Protokoll samt Aufbewahrung, die REST-API, der MCP-Server (ausgeschaltet durch `SHIELDON_MCP_ENABLED=false`, ob `laravel/mcp` installiert ist, ob er in den gecachten Routen fehlt, seine URL), der CAPTCHA-Treiber, das Trusted-Proxy-Preset, jede Edge-Firewall (nicht verwendet, bereit oder fehlende Einstellungen) samt Testlauf, jede Benachrichtigungsroute, die Zwei-Faktor-Pflicht sowie die Queue- und Cache-Stores. Ein im Panel gespeicherter Wert ist entsprechend markiert und verweist auf die Seite Einstellungen, Edge-Firewalls oder Benutzer, auf der er geändert wird.
- **Wo Daten gespeichert werden:** die Stores und Tabellen sowie die Angabe, ob jeder Server sie gemeinsam nutzt; siehe [Betrieb auf mehreren Servern](several-servers.md).
- **Umgebungsvariablen:** jede Variable, die `config/shieldon.php` liest – direkt aus der Datei ermittelt (Ihrer veröffentlichten Kopie oder der des Pakets) – samt Konfigurationsschlüssel und geltendem Wert.
- **Systemprüfungen:** die Prüfungen von `shieldon:doctor`, die bei jedem Öffnen der Seite ausgeführt werden, mit dem Status OK, Warnung, Fehlgeschlagen oder Übersprungen samt Detailzeile. Dabei finden keine Netzwerkzugriffe statt; **Netzwerkprüfungen ausführen** (mit zusätzlichem `edge:test`, höchstens dreimal pro Minute) fragt außerdem bei jeder Edge-Firewall ihre Liste ab, genau wie `shieldon:doctor --edge`. Die aktive Pipeline und die auf der Seite Regelkomponenten umgeschalteten Stufen werden ebenfalls aufgelistet.

Die Seite arbeitet ausschließlich lesend. Zugangsdaten, `APP_KEY`, ein Token, eine Webhook-URL, eine Benachrichtigungsadresse oder eine URL mit eingebettetem Passwort werden nur als „gesetzt“ oder „nicht gesetzt“ angezeigt, und von außen zitierte Texte in Prüfungen (etwa eine Ausnahmemeldung oder der Fehler eines Anbieters) werden um die geheimen Werte aus der Konfiguration und den auf der Seite Edge-Firewalls gespeicherten Zugangsdaten bereinigt, sodass ein Anbieterfehler, der einen solchen Wert zitiert, `[hidden]` anzeigt. Die eigenen Formulierungen von `doctor` sowie Shieldons eigene Meldungen zu einer unpassenden Einstellung (die den jeweiligen `shieldon.*`-Schlüssel nennen und niemals Zugangsdaten zitieren) bleiben unverändert. Die [REST-API](api.md) liefert denselben Bericht unter `GET /system`, jedoch ohne Netzwerkprüfungen.

## Ihr eigenes Logo

Das Shieldon-Logo oben links lässt sich auf der Seite Einstellungen (`settings:update`) ersetzen: Wählen Sie eine PNG-, JPEG-, WebP- oder SVG-Datei bis maximal 256 KB aus, prüfen Sie die Vorschau und speichern Sie sie. Mit **Standardlogo wiederherstellen** kehren Sie zu dem in `config/shieldon.php` festgelegten Logo oder andernfalls zum Shieldon-Logo zurück.

Das Logo wird in der Tabelle `shieldon_files` gespeichert, sodass jeder Server dasselbe Logo ausliefert. Es wird oben links in einem eigenen Feld mit einer Höhe von 40 Pixeln über dem Menü und genauso hoch wie die obere Leiste proportional eingepasst und niemals verzerrt; sein Alt-Text ist der Name der App (`app.name`). Das Shieldon-Logo, eine Vektordatei, wird im selben Feld dargestellt und zusammen mit den gebauten Dateien des Panels ausgeliefert, ebenso wie das Favicon mit Schild und Elefant.

Um stattdessen beim Deployment ein Logo festzulegen, geben Sie `shieldon.panel.logo` (oder `SHIELDON_PANEL_LOGO`) eine URL oder einen Pfad unter `public/` an; ein im Panel hochgeladenes Logo hat jedoch Vorrang.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Hochgeladene Dateien werden anhand ihres tatsächlichen Inhalts beurteilt, niemals nach Dateiname oder vom Browser gesendetem Typ; alles andere wird abgewiesen. Ein SVG mit Skripten, Event-Handlern, Deklarationen oder eingebetteten Dokumenten wird ebenfalls abgelehnt, und Logos werden ausschließlich über `<img>` angezeigt, wo ein SVG kein Skript ausführen kann. Das Logo wird über die eigene Adresse des Panels (`/shieldon/logo`) mit seinem `Content-Type`, `X-Content-Type-Options: nosniff` und einer isolierenden `Content-Security-Policy` ausgeliefert, sodass eine eigene `Content-Security-Policy` dafür nur `img-src 'self'` benötigt; die Vorschau vor dem Speichern nutzt eine `blob:`-URL.

## Siehe auch

- [Panel-Konten](panel-accounts.md): Anmeldung, Rollen, Zwei-Faktor-Authentifizierung und Gate-Modus.
- [REST-API](api.md) und [KI-Agenten und MCP](mcp.md): die Aktionen des Panels für Skripte und Agenten.
