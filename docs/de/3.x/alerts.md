# Benachrichtigungen

[Gesamte Dokumentation](README.md)

Shieldon informiert Sie, wenn eine Adresse gesperrt wird: per E-Mail, in
Slack, auf Discord oder über Telegram – ohne zusätzliches Paket. Diese
Seite behandelt das Einrichten der Routen, das Testen, die Auswahl der
Ereignisse, den Flood-Schutz und das Versenden von Benachrichtigungen über
andere Kanäle. Außerhalb von Laravel siehe [Ohne Laravel](without-laravel.md).

## Routen einrichten

Tragen Sie die gewünschten Routen in `.env` ein und lassen Sie die übrigen
weg:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` ordnet jeden Kanal seiner Route zu: `mail`
akzeptiert eine Adresse oder eine Liste von Adressen. Solange keine Route
gesetzt ist, wird nichts versendet.

Senden Sie anschließend eine Testbenachrichtigung an jede Route:

```bash
php artisan shieldon:alert-test
```

Der Befehl sendet sofort ohne Queue und gibt für jede Route an, ob die
Benachrichtigung rausging oder warum nicht: was der Dienst geantwortet hat
(z. B. „Telegram answered with HTTP 400: Bad Request: chat not found“)
oder welche Einstellung fehlerhaft formatiert ist. `shieldon:doctor` prüft
die Routen ebenfalls, ohne zu senden.

## Ereignisse

`notifications.events` listet die Ereignisse auf, die eine Benachrichtigung
auslösen:

| Ereignis | Wann |
|---|---|
| `ban_escalated` | Eine temporäre Sperre wurde dauerhaft ([Eskalation](how-it-works.md)). |
| `temporary_ban` | Ein herausgeforderter Besucher wurde vorübergehend gesperrt; häufig auf einer stark besuchten Website. |
| `manual_ban` | Ein Administrator hat eine Adresse gesperrt. |
| `honeypot_ban` | Ein Client hat eine [Lock-URL](honeypot.md) angefordert und wurde gesperrt. |
| `probe_ban` | Ein Client hat wiederholt nach [typischen Scanner-Pfaden](scanner-probes.md) gesucht und wurde gesperrt; häufig auf jeder öffentlichen Website. |
| `stage_ban` | Eine [eigene Stage](extending.md) hat einen Besucher abgelehnt und eine Sperre angefordert. |
| `approval_requested` | Ein Schreibzugriff eines API-Schlüssels wartet auf menschliche Freigabe; siehe [KI-Agenten und MCP](mcp.md). |

Standardmäßig sind `ban_escalated` und `approval_requested` aktiv. Die
Einstellungsseite des Admin-Panels kann diese Liste ändern.
`approval_requested` gehört ausschließlich zur Laravel-Integration (Core
kennt keine Freigaben): Der Service-Provider fügt es unabhängig vom
gebundenen `SettingsSchema` zu den Auswahlmöglichkeiten hinzu, sodass die
Einstellungsseite und `GET {panel}/api/settings` es mit den übrigen
auflisten.

## Wie Benachrichtigungen gesendet werden

- **Über die Queue.** Benachrichtigungen sind gequeuete Notifications,
  sodass eine gesperrte Anfrage niemals auf einen Mailserver oder einen
  Webhook wartet. Ein Queue-Worker versendet sie, und eine fehlgeschlagene
  Zustellung lässt den Job fehlschlagen, den der Worker gemäß `--tries`
  wiederholt. `notifications.queue` wählt Verbindung und Queue, und die
  Webhooks warten `notifications.timeout` (5) Sekunden auf eine Antwort.
- **Flood-Schutz.** Eine Benachrichtigung pro Ereignisart und Zeitfenster,
  standardmäßig 10 Minuten (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, in Sekunden;
  `null` oder `0` sendet jede Benachrichtigung). Weitere Sperren danach
  werden gezählt, und nach Ablauf des Fensters meldet eine Zusammenfassung,
  wie viele es waren („Shop: 37 more temporary bans during this period“).
  Versendet wird sie von einem verzögerten Job oder von der nächsten Sperre
  dieser Art – je nachdem, was zuerst eintritt. Bei einer `sync`-Queue
  gibt es keinen verzögerten Job: Die Zusammenfassung wartet auf die
  nächste Sperre dieser Art und verfällt, wenn innerhalb des `lookback`
  (standardmäßig sechs Fenster, eine Stunde) keine eintritt. Der Zähler
  liegt im Cache-Store der Zähler (`shieldon.counters`), sodass jeder
  Worker und jeder Server, der ihn teilt, dasselbe Limit teilt. Fenster
  folgen der Uhrzeit (10:00, 10:10, …), nicht der ersten Sperre; eine
  Änderung des Fensters verwirft noch wartende Zusammenfassungen. Bei SQS,
  das Jobs höchstens 15 Minuten verzögert, halten Sie das Fenster
  entsprechend kurz. `approval_requested` wird nicht gedrosselt, da jede
  Anfrage auf eine Entscheidung wartet.
- **Geheimnisse.** Webhook-URLs und das Bot-Token bleiben in `.env`. Die
  gequeuete Notification enthält nur einen Verweis auf die Konfiguration,
  sodass sie niemals in die Tabellen `jobs` oder `failed_jobs` gelangen
  und nie in Fehlern, Logs oder Befehlsausgaben erscheinen.
- **Wortlaut.** Die Nachrichten verwenden `shieldon.notifications.locale`
  oder die aktuelle Sprache der Anwendung (Englisch, Traditionelles
  Chinesisch, Vereinfachtes Chinesisch und Japanisch werden mitgeliefert;
  veröffentlichen Sie sie mit `--tag=shieldon-lang`, um sie anzupassen).
  Setzen Sie `locale`, falls eine Middleware die Sprache pro Besucher
  umschaltet. Alle Nachrichten sind reiner Text.

## Telegram

Erstellen Sie einen Bot mit @BotFather, fügen Sie ihn zur Gruppe oder zum
Kanal hinzu (oder starten Sie einen Chat mit ihm) und verwenden Sie die
numerische ID des Chats (`-100...` für Gruppen und Kanäle) oder den
`@name` eines öffentlichen Kanals. `SHIELDON_NOTIFY_TELEGRAM_API_BASE`
verweist auf Ihren eigenen Bot-API-Server. Telegram kann nicht verhindern,
dass eine Nachricht Personen anpingt, sodass ein `@username` im Namen
Ihrer Anwendung dieses Mitglied benachrichtigt; Discord pingt niemanden.

## Andere Kanäle

Setzen Sie `notifications.notification` auf eine Unterklasse von
`Shieldon\Laravel\Notifications\FirewallAlert` mit Ihrer
`to<Channel>()`-Methode und fügen Sie deren Route zu `notifications.routes`
hinzu. Um anzupassen, was Slack, Discord und Telegram erhalten,
überschreiben Sie deren `toAlert()`.

Für alles Weitere löst jede Sperre ein Ereignis aus, auf das Sie hören
können; siehe [Artisan-Befehle und die Facade](artisan.md) sowie das
[fail2ban](fail2ban.md)-Beispiel.

## Siehe auch

- [Konfiguration](configuration.md).
- [Betrieb auf mehreren Servern](several-servers.md): Queue-Worker und der
  gemeinsame Zählerspeicher.
