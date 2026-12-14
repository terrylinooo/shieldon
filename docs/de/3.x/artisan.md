# Artisan-Befehle und die Facade

[Alle Dokumentationen](README.md)

Alles, was das Panel erledigt, lässt sich auch direkt auf dem Server ausführen. Diese Seite listet Shieldons Artisan-Befehle, die `Shieldon`-Facade für Ihren eigenen Code sowie die Ereignisse auf, die Shieldon auslöst.

## Befehle

| Befehl | |
|---|---|
| `shieldon:install [--force]` | Veröffentlicht die Konfiguration und die Panel-Dateien; bietet an, Migrationen auszuführen und den ersten Inhaber anzulegen. `--force` überschreibt eine zuvor veröffentlichte Konfiguration. |
| `shieldon:admin {task} [username]` | Verwaltet die Konten des Panels: `create`, `password`, `delete`, `list`, `reset-2fa`. Siehe [Panel-Konten](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Prüft die Einrichtung; `--edge` fragt zusätzlich bei jedem Edge-Anbieter seine Liste ab. Die Systemseite des Panels führt dieselben Prüfungen aus. |
| `shieldon:ban {ip} [--seconds=]` | Sperrt eine Adresse, dauerhaft oder für eine bestimmte Zeit. Ein CAPTCHA kann diese Sperre nicht aufheben. |
| `shieldon:unban {ip} [--keep-counters]` | Hebt eine Sperre auf und setzt die Zähler der Adresse zurück (`--keep-counters` behält sie bei, sodass ein Client oberhalb eines Limits weiterhin eine Challenge erhält). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Listet die gespeicherten Zulassungen und Sperren auf, die neuesten zuerst (`--type`: `allow`, `deny` oder `temporary_deny`; 50 pro Seite). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Löscht abgelaufene Regeln, alte Protokolle, alte Audit-Log-Einträge und alte Freigabeanfragen; planen Sie diesen Befehl täglich ein. |
| `shieldon:migrate-config {path} [--dry-run]` | Wandelt eine `config.json` aus 2.x in Einstellungen um. Siehe [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Erstellt die Fallendatei des Honeypots, listet ihre Fallen auf (`--json`: die Pfade, für einen Build ohne Vite) oder prüft, dass keine Route eine davon beantwortet. Siehe [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Gibt die geltende Prüfreihenfolge und die auf der Seite Regelkomponenten umgeschalteten Stufen aus; `--reset` setzt sie nach Rückfrage auf `shieldon.stages` zurück (`--force` ohne Terminal). Siehe [Regelkomponenten](rule-components.md). |
| `shieldon:alert-test` | Sendet eine Testbenachrichtigung an jede Route und meldet das Ergebnis für jede einzelne. Siehe [Benachrichtigungen](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Überträgt die dauerhaften Sperren an die Edge-Firewalls; planen Sie diesen Befehl ein. Siehe [Edge-Firewalls](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Aktualisiert die veröffentlichten Adressbereiche der Edge für das Trusted-Proxy-Preset in der Datenbank, die jeder Server liest; planen Sie diesen Befehl wöchentlich ein. `--file` liest eine vom Anbieter heruntergeladene Datei (etwa die Service Tags von Azure); `--path` schreibt stattdessen eine Datei in ein Verzeichnis, für reines PHP. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` und `shieldon:pipeline --reset` werden im [Audit-Log](admin-panel.md) protokolliert.

## Die Facade

Dieselben Aktionen aus dem Code heraus:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

Die Facade bietet außerdem `unban($ip, resetCounters: false)`, `allow($ip, seconds: ...)` für eine zeitlich begrenzte Zulassung, `revokeAllow($ip)`, `resetCounters($ip)`, `settings()` (die geltenden Einstellungen), `updateSettings($values, forget: [...])`, um Schlüssel auf den Wert der Konfiguration zurückzusetzen, sowie `prune($logDays)`.

`updateSettings()` schreibt Einstellungen direkt, ohne [Reihenfolgeprüfung](rule-components.md) für die `pipeline.*`-Schlüssel; überlassen Sie die Reihenfolge dem Panel und `shieldon:pipeline`.

## Ereignisse

Jede Aktion löst über Laravels Event-Dispatcher ein Ereignis aus (`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...), auf das Sie wie auf jedes andere Ereignis reagieren können. [fail2ban](fail2ban.md) zeigt einen Listener, der jede dauerhafte Sperre protokolliert. Eine Freigabeanfrage eines Agenten löst `Shieldon\Laravel\Events\ApprovalRequested` aus.

## Siehe auch

- [Installation](installation.md): welche Befehle Sie ausführen und zeitlich einplanen sollten.
- [Erweitern](extending.md).
