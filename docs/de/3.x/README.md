# Shieldon 3.x Dokumentation

Die Handbücher zum Installieren, Konfigurieren und Betreiben von Shieldon 3.x, einer Web Application Firewall für PHP mit erstklassiger Laravel-Integration. Beginnen Sie mit [Installation](installation.md) und [Funktionsweise](how-it-works.md); die übrigen Leitfäden können in beliebiger Reihenfolge gelesen werden. Die Startseite des Projekts ist das [README](../../../README.md).

Die folgenden Leitfäden richten sich an alle, die Shieldon installieren und betreiben; ihre Dateinamen sind kleingeschrieben. Die Designdokumente für Mitwirkende befinden sich separat unter [design/](#für-mitwirkende) mit großgeschriebenen Namen. Leitfäden mit mehr als 400 Zeilen beginnen mit einer Übersicht ihrer Abschnitte.

## Erste Schritte

| Dokument | Inhalt |
|---|---|
| [Installation](installation.md) | Systemanforderungen, Paketinstallation, Migrationen, Middleware, Ermittlung der Client-Adresse hinter einem CDN oder Load Balancer, Queue-Worker, geplante Bereinigung, erstes Panel-Konto, Aktualisierung von Shieldon (3.x). |
| [Funktionsweise](how-it-works.md) | Begriffe, Schutzebenen, Inspektions-Pipeline, Entscheidungen, Regeln, Filter und Sperren. |
| [Konfiguration](configuration.md) | Die Abschnitte von `config/shieldon.php`, Laufzeiteinstellungen sowie die Besucherseiten und deren Übersetzungen. |

## Schutzfunktionen

| Dokument | Inhalt |
|---|---|
| [Regelkomponenten](rule-components.md) | Stufen im Panel anordnen und umschalten, Reihenfolgenprüfung, Komponenten ohne Code erstellen, Anfragen testen. |
| [Honeypot](honeypot.md) | Im JavaScript versteckte Köder-URLs, die jeden sperren, der sie aufruft. |
| [Scanner-Probes](scanner-probes.md) | Pfade ablehnen, die Schwachstellen-Scanner testen, und Wiederholungstäter sperren. |
| [Anfragen für andere Websites sperren](cross-site-bans.md) | Warum eine von einem Browser für eine andere Website gestellte Anfrage standardmäßig nicht gesperrt wird, und der Schalter, der sie sperrt. |
| [Der JavaScript-Cookie](javascript-cookie.md) | Clients prüfen, die kein JavaScript ausführen, während AJAX- und API-Clients weiterhin funktionieren. |
| [CAPTCHA-Treiber](captcha.md) | Bild, Proof of Work, Slider-Puzzle, reCAPTCHA und Turnstile: Was jeder Treiber nachweist und welche Kosten entstehen. |

## Betrieb

| Dokument | Inhalt |
|---|---|
| [Benachrichtigungen](alerts.md) | Sperrbenachrichtigungen per E-Mail, Slack, Discord und Telegram sowie der Überflutungsschutz. |
| [Edge-Firewalls](edge-firewalls.md) | Dauerhafte Sperren an Cloudflare, AWS WAF, Google Cloud Armor oder Azure WAF weitergeben und die Client-Adresse hinter einem Edge-Proxy auslesen. |
| [Auf dem Server mit fail2ban blockieren](fail2ban.md) | Gesperrte Adressen auf einem direkt erreichbaren Einzelserver verwerfen. |
| [Betrieb auf mehreren Servern](several-servers.md) | Welcher Zustand wo gespeichert wird und was alle Server gemeinsam nutzen müssen. |
| [Bekannte Einschränkungen](known-limitations.md) | Zu beachtende Kompromisse und Grenzen. |

## Admin-Panel und Automatisierung

| Dokument | Inhalt |
|---|---|
| [Admin-Panel](admin-panel.md) | Die Seiten des Panels, das Audit-Log, die Systemseite und Ihr eigenes Logo. |
| [Panel-Konten](panel-accounts.md) | Konten, Rollen und Berechtigungen, Zwei-Faktor-Authentifizierung sowie Anmeldung mit den Benutzern Ihrer Anwendung. |
| [REST-API](api.md) | API-Schlüssel, Endpunkte, Fehler, Limits und das OpenAPI-Dokument. |
| [openapi.json](../../3.x/openapi.json) | Das OpenAPI-3.1-Dokument der REST-API, das durch einen Test mit dem Code synchron gehalten wird. |
| [KI-Agenten und MCP](mcp.md) | Der MCP-Server, seine Werkzeuge, Freigaben und harten Limits sowie die Anbindung eines Clients. |
| [Artisan-Befehle und die Facade](artisan.md) | Alle Befehle, die `Shieldon`-Facade und die Events. |

## Über Laravel hinaus

| Dokument | Inhalt |
|---|---|
| [Erweiterung](extending.md) | Eigene Stufen, CAPTCHA-Treiber und Einstellungen. |
| [Ohne Laravel](without-laravel.md) | Reines PHP und WordPress: Front-Controller, Honeypot, Probes, Benachrichtigungen und Edge-Synchronisation. |

## Aktualisierung

[UPGRADE.md](../../../UPGRADE.md) beschreibt die Änderungen gegenüber 2.x und den Umstieg von einer 2.x-Installation; [CHANGELOG.md](../../../CHANGELOG.md) listet die Änderungen pro Release auf.

## Für Mitwirkende

Die Dokumente in `design/` sind die Designverträge, an denen Code und Reviews gemessen werden. Für den normalen Betrieb sind sie nicht erforderlich.

| Dokument | Inhalt |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Ziele, Ebenen, Anfragefluss, Entwurfsmuster, Verzeichnisstruktur, Sicherheits- und Performance-Baselines, Tests. |
| [EDGE.md](../../3.x/design/EDGE.md) | Das Design der Edge-Firewall-Synchronisation und wie jeder Treiber mit seinem Anbieter kommuniziert. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Was in jeder Phase entwickelt wurde und was als Nächstes ansteht. |
