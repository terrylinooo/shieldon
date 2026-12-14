# Konfiguration

[Gesamte Dokumentation](README.md)

Shieldon wird in `config/shieldon.php` konfiguriert, und viele seiner Optionen lassen sich auch zur Laufzeit im Admin-Panel ändern. Diese Seite ordnet die Abschnitte der Datei den jeweiligen erklärenden Dokumenten zu, beschreibt, welche Optionen über das Panel geändert werden können und wie gespeicherte Werte zwischengespeichert werden, und behandelt die Besucherseiten sowie deren Übersetzungen.

## config/shieldon.php

Alles befindet sich in `config/shieldon.php`, Abschnitt für Abschnitt dokumentiert (zu veröffentlichen mit `php artisan shieldon:install`):

| Abschnitt | Inhalt |
|---|---|
| `enabled` | Firewall abschalten, ohne die Middleware zu entfernen (`SHIELDON_ENABLED`). |
| `stages` | Die auszuführenden Regeln und Filter in ihrer Reihenfolge. Fügen Sie eigene Klassen hinzu. Siehe [Funktionsweise](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Listen und Grenzwerte der einzelnen Stufen. |
| `bans` | Dauer temporärer Sperren und Eskalation. Siehe [Funktionsweise](how-it-works.md). |
| `honeypot`, `probes` | Fallen-Datei und Sperre des Honeypots; Katalog, Gruppen, Muster, Ausnahmen und Sperre der Scanner-Probes. Siehe [Honeypot](honeypot.md) und [Scanner-Probes](scanner-probes.md). |
| `captcha` | Der CAPTCHA-Treiber (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), seine Schlüssel und die Herausforderungsroute. Siehe [CAPTCHA-Treiber](captcha.md). |
| `pages` | Ein Kontaktlink für fälschlich blockierte Besucher; ob Seiten den Grund anzeigen. Siehe [unten](#seiten-und-übersetzungen). |
| `panel` | Pfad, Domain, Middleware, Anmeldemodus, Inaktivitäts-Timeout, Dashboard-Tage und Logo des Admin-Panels. Siehe [Admin-Panel](admin-panel.md) und [Panel-Konten](panel-accounts.md). |
| `api`, `mcp` | Schlüssel und Limits der REST-API; Schalter und Freigaben des MCP-Servers. Siehe [REST-API](api.md) und [KI-Agenten und MCP](mcp.md). |
| `settings` | Wie die Laufzeiteinstellungen zwischengespeichert werden. Siehe [unten](#laufzeiteinstellungen). |
| `logs`, `audit` | Aufbewahrungsdauer und Queue der Protokolle; Aufbewahrungsdauer des Audit-Logs. |
| `notifications` | Wohin Benachrichtigungen gesendet werden (E-Mail, Slack, Discord, Telegram, beliebiger Benachrichtigungskanal) und wie häufig. Siehe [Benachrichtigungen](alerts.md). |
| `edge`, `trusted_proxies` | Die Edge-Firewalls und ihre Zugangsdaten; Auslesen der Client-Adresse hinter einem Edge-Dienst. Siehe [Edge-Firewalls](edge-firewalls.md). |
| `database`, `counters`, `dns` | Verbindungs- und Tabellennamen sowie die Cache-Stores für Zähler und DNS-Antworten. Siehe [Betrieb auf mehreren Servern](several-servers.md). |

Die [Systemseite](admin-panel.md) des Panels listet jede Umgebungsvariable auf, die von der Datei gelesen wird, zusammen mit ihrem Konfigurationsschlüssel und dem aktuell wirksamen Wert.

## Laufzeiteinstellungen

Viele Optionen können auch zur Laufzeit über das Admin-Panel oder mit `Shieldon::updateSettings()` geändert werden: die Listen der Regeln, die Filtergrenzen und -zeitfenster, Sperren und Eskalation, der CAPTCHA-Treiber, die Seitenoptionen, die Protokollaufbewahrung, die Benachrichtigungsereignisse, die Optionen von Honeypot und Scanner-Probes, die Reihenfolge und Schalter der Pipeline sowie die Edge-Firewalls (`Shieldon\Core\Settings\SettingsSchema` listet alle Schlüssel auf). Ein gespeicherter Wert ersetzt den Wert aus der Datei, bis er zurückgesetzt wird („Use config value“ im Panel). Die Stufenliste, Verbindungen und Routen werden ausschließlich aus der Datei gelesen, ebenso alle Zugangsdaten außer denen der Edge-Firewalls.

![Die Einstellungsseite: Upload für ein eigenes Logo sowie Laufzeiteinstellungen für CAPTCHA-Treiber, Protokollaufbewahrung, Benachrichtigungsereignisse und Besucherseiten, jeweils mit Anzeige des Konfigurationswerts.](../../images/panel-settings.png)

Die Optionen einer Stufe befinden sich auf ihrer Karte auf der Seite [Regelkomponenten](rule-components.md) statt auf der Einstellungsseite; die Optionen der Edge-Firewalls befinden sich auf der Seite [Edge-Firewalls](edge-firewalls.md).

Gespeicherte Einstellungen werden einmalig aus der Einstellungstabelle gelesen und in `settings.cache_store` (`null` für den Standard-Store) für `settings.cache_ttl` Sekunden (eine Stunde; `0` liest die Tabelle bei jeder Anfrage) zwischengespeichert. Eine Änderung schreibt die neuen Einstellungen sofort in den Cache, sodass Server, die denselben Store nutzen, sie bei ihrer nächsten Anfrage sehen; bei einem nicht geteilten Store (`file`) sehen die anderen Server eine Änderung erst, wenn ihr Cache abläuft. Unter Octane behält ein Worker die Einstellungen, mit denen er gestartet wurde, bis zum Neustart.

Jede Anfrage durch die `shieldon`-Middleware benötigt diese Einstellungen, unabhängig von den aktiven Stufen: Solange die Einstellungstabelle noch nicht existiert oder während der Cache abgelaufen und die Datenbank nicht erreichbar ist, schlagen diese Anfragen fehl, statt ungeprüft durchgelassen zu werden; dasselbe gilt für einen manuell in der Datenbank geänderten Wert, der nicht dem Schema entspricht. Wird `enabled` auf `false` gesetzt, überspringt die Anwendung Shieldon, ohne die Einstellungen zu lesen.

## Seiten und Übersetzungen

Die Herausforderungs-, Ablehnungs- und Warteschlangenseiten sind Blade-Views mit Übersetzungen in Englisch, Traditionellem Chinesisch, Vereinfachtem Chinesisch und Japanisch. Veröffentlichen Sie sie, um sie anzupassen:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Eine veröffentlichte `layout.blade.php` muss `@stack('styles')` innerhalb ihres `<style>`-Tags behalten: Die Herausforderungsseite fügt dort die Styles eines Treibers ein (die des Slider-Puzzles oder die eines eigenen Treibers, der `HasStyles` implementiert). Ein Layout, das veröffentlicht wurde, bevor der Slider-Treiber existierte, enthält diese Direktive noch nicht, wodurch das Puzzle ungestylt erscheint; veröffentlichen Sie es erneut oder fügen Sie die Zeile hinzu. `php artisan shieldon:doctor` warnt, wenn der Slider-Treiber aktiv ist und einem veröffentlichten Layout der Stack oder einer veröffentlichten Herausforderungs-View der `@push('styles')`-Block fehlt.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) fügt einen Link für versehentlich blockierte Besucher hinzu: eine `http(s)`- oder `mailto`-URL oder ein Pfad; alles andere wird weggelassen und protokolliert. `pages.show_reason` ergänzt Seiten und JSON-Antworten um den Grundcode wie `minutely_limit`; siehe [Entscheidungen](how-it-works.md).

## Siehe auch

- [Installation](installation.md).
- [Artisan-Befehle und die Facade](artisan.md): `Shieldon::updateSettings()`.
- [Erweiterung](extending.md): Eigene Einstellungen.
