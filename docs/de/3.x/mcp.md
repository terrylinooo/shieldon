# KI-Agenten und MCP

[Alle Dokumentationen](README.md)

Shieldon stellt einen [MCP](https://modelcontextprotocol.io)-Server (Model Context Protocol) unter `{panel.path}/mcp` (`/shieldon/mcp`) bereit, sodass ein KI-Agent wie Claude Code oder jeder andere MCP-Client sehen kann, was die Firewall blockiert und warum, und – sofern Sie es erlauben – Adressen sperren, entsperren oder Sperren an die Edge-Firewalls übertragen kann. Er authentifiziert sich mit einem API-Schlüssel – denselben Schlüsseln wie bei der [REST-API](api.md) – und kann niemals mehr tun, als es die Scopes des Schlüssels zulassen. Diese Seite behandelt das Aktivieren des Servers, das Erstellen eines Schlüssels für einen Agenten, die Tools, Freigaben, feste Grenzen sowie das Verbinden eines Clients.

## Aktivieren

Der Server basiert auf dem offiziellen Paket [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`), das Shieldon vorschlägt, aber nicht zwingend voraussetzt:

```bash
composer require laravel/mcp
```

Ist das Paket installiert, steht der Endpunkt zur Verfügung; ohne das Paket oder bei `SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`) gibt es überhaupt keine `/mcp`-Route. Führen Sie nach einem Upgrade von Shieldon `php artisan migrate` aus: Die auf Freigabe wartenden Anfragen werden in `shieldon_approvals` gespeichert, und die Schlüsseltabelle erhält zwei neue Spalten.

Ob die Route existiert, wird bei der Registrierung der Routen entschieden. Wenn die App ihre Routen cacht (`php artisan route:cache` oder `optimize`, wie in den meisten Deployments), führen Sie diesen Befehl nach der Installation von `laravel/mcp` oder nach einer Änderung von `SHIELDON_MCP_ENABLED` erneut aus; bei gecachter Konfiguration führen Sie zuvor nach Änderungen an `.env` `php artisan config:clear` (oder `config:cache`) aus. Die Seite API-Schlüssel und die Systemseite des Panels prüfen den Endpunkt dann anhand der gecachten Routen, sodass sie ihn niemals als bereit melden, wenn keine Route existiert („Nicht in den gecachten Routen“).

Wie die REST-API ist auch dieser Endpunkt zustandslos: keine Sitzung, kein Cookie und kein CSRF-Token, ein Schlüssel bei jeder Anfrage (`Authorization: Bearer shd_...`), das eigene Rate-Limit des Schlüssels pro Minute und keine Verfügbarkeit im Gate-Modus, da dort keine Schlüssel existieren. `shieldon.mcp.middleware` wird vor der Prüfung des Schlüssels ausgeführt.

## Im Panel

Auf der Seite **API-Schlüssel** des Panels gibt es die Karte **KI-Agenten verbinden (MCP)** (die Schaltfläche oben auf der Seite springt direkt dorthin). Sie zeigt:

- die Endpunkt-URL dieser Installation, gebildet aus der Adresse, über die das Panel aufgerufen wird, sowie `shieldon.panel.path` (und `shieldon.panel.domain`);
- ob der Server bereit ist, über `SHIELDON_MCP_ENABLED=false` ausgeschaltet wurde, auf `laravel/mcp` wartet (samt dem auszuführenden `composer require`-Befehl) oder in den gecachten Routen fehlt;
- den empfohlenen Schlüssel (siehe unten), die Tools samt jeweils benötigter Scopes sowie den Claude-Code-Befehl und einen `mcpServers`-Block zum Kopieren mit `shd_YOUR_KEY` als Platzhalter für den Schlüssel.

Direkt nach dem Erstellen eines Schlüssels werden derselbe Befehl und derselbe Block bereits mit dem neuen Schlüssel ausgefüllt angezeigt. Das geschieht nur dieses eine Mal: Shieldon speichert ausschließlich den Hash des Schlüssels, sodass der Schlüssel nach dem Schließen der Karte nicht erneut angezeigt werden kann.

Der Tab **MCP** der **API-Dokumentation** des Panels (der Link oben rechts, `api_keys:view`) dient als Referenz: Er nennt den Endpunkt und seine Verfügbarkeit, den Transport (Streamable HTTP) und den Schlüssel-Header, die Client-Konfigurationen, die Schutzmechanismen und festen Grenzen, die Anweisungen des Servers an Agenten sowie jedes Tool mit Titel, Beschreibung, Parametern (Name, Typ, Pflichtfeld oder optional, Beschreibung), benötigten Scopes, Schreibzugriff, `dry_run` und Freigabe. Er wird direkt aus den Tool-Definitionen des Servers (`Shieldon\Laravel\Enums\McpTool`, der vom Server registrierten Liste) erzeugt, listet die Tools und ihre Parameter also schon auf, bevor `laravel/mcp` installiert ist, und weist darauf hin, was noch fehlt. Für die Parameter wird Laravel 12.41 oder neuer benötigt; bei älteren Laravel-Versionen weist der Tab darauf hin. Der Tab wird in der Sprache des Panels angezeigt; die Texte für Agenten bleiben auf Englisch.

## Einen Schlüssel für einen Agenten erstellen

Erstellen Sie den Schlüssel auf der Seite [API-Schlüssel](api.md) des Panels wie für ein Skript:

1. Benennen Sie ihn nach dem Agenten und dem Ort, an dem er läuft („Claude Code auf Adas Laptop“), damit das Audit-Log und die Seite Freigaben erkennen lassen, wer angefragt hat.
2. Haken Sie nur die Scopes an, die die gewünschten Tools benötigen (siehe unten). Anfangs ist nur das Anzeigen angehakt, sodass ein neuer Schlüssel ausschließlich liest, sofern Sie ihm nicht mehr erlauben.
3. Lassen Sie **Schreibzugriffe brauchen die Freigabe durch eine Person** angehakt (Standardeinstellung). Sperren, Entsperrungen und Synchronisierungen des Agenten warten dann auf der Seite Freigaben, bis jemand sie freigibt.
4. Wählen Sie eine kurze Gültigkeitsdauer, tragen Sie feste Ursprungsadressen ein, falls bekannt, und senken Sie bei Bedarf **Sperren pro Stunde** unter den Standardwert.

Empfohlen wird ein lesender Schlüssel plus `rules:create` (und bei Bedarf `rules:delete` oder `edge:sync`) mit aktivierter Freigabepflicht: Der Agent untersucht Vorfälle selbstständig und schlägt Änderungen vor, während ein Mensch entscheidet. Entfernen Sie den Haken für die Freigabe nur bei einem Agenten, dem Sie zutrauen, eigenständig zu handeln – und selbst dann gelten weiterhin die unten beschriebenen festen Grenzen.

Ein Schlüssel, dessen Schreibzugriffe freigegeben werden müssen, kann über die REST-API ausschließlich lesen: Die Freigabe-Warteschlange gehört zum MCP-Server, sodass derselbe Schlüssel sie nicht per `curl` umgehen kann. Ein dort versuchter Schreibzugriff wird mit Status 403, `error.approval_required: true` und einer entsprechenden Meldung abgelehnt.

## Tools

| Tool | Was es tut | Scopes |
|---|---|---|
| `get_dashboard` | Was die Firewall am letzten Tag und in den letzten Tagen blockiert hat, welche Regeln gespeichert sind und wie sie konfiguriert ist | `dashboard:view` |
| `search_logs` | Das Firewall-Protokoll, neueste Einträge zuerst, gefiltert nach Adresse, Aktion, Grund und Zeitraum, seitenweise | `logs:view` |
| `list_rules` | Die gespeicherten Zulassungen und Sperren samt Ablaufzeit und Status an der Edge | `rules:view` |
| `check_ip` | Der Status einer Adresse und ob ein Schlüssel sie überhaupt sperren darf | `rules:view` |
| `explain_ip` | Warum eine Adresse blockiert wurde: ihre Regel (durch wen oder welchen Filter, seit wann, bis wann) und ihre jüngsten Protokolleinträge, in einem Satz zusammengefasst | `rules:view`, `logs:view` |
| `get_edge_status` | Die Edge-Firewalls, ihre Konfigurationsprobleme und ihre letzten Synchronisierungen (niemals Zugangsdaten) | `edge:view` |
| `ban_ip` | Eine Adresse ohne bestehende Regel für `seconds` oder dauerhaft sperren | `rules:create` |
| `unban_ip` | Eine Sperre aufheben und die Filterzähler zurücksetzen, sofern `reset_counters` nicht `false` ist | `rules:delete` |
| `sync_edge` | Jetzt eine Synchronisierung der dauerhaften Sperren mit den Edge-Firewalls einplanen | `edge:sync` |

Der Server listet nur die Tools auf, die der Schlüssel verwenden darf, und prüft die Scopes bei jedem Aufruf erneut, sobald die Berechtigungen des zugehörigen Kontos eingeschränkt werden. Die Tools rufen dieselben Controller und Core-Actions wie das Panel auf, sodass ein Agent genau das sieht, was das Panel zeigt, und jede Änderung dieselben Prüfungen durchläuft.

### Schreibende Tools

Jedes schreibende Tool akzeptiert:

- `dry_run`: `true` gibt zurück, was der Aufruf tun würde (`would`), ob er auf Freigabe warten würde und – bei einer Sperre – wie viele Sperren der Schlüssel in dieser Stunde noch frei hat, ohne etwas zu verändern. Für einen Testlauf wird nichts protokolliert.
- `note`: die Begründung in den Worten des Agenten (höchstens 500 Zeichen), die der freigebenden Person angezeigt wird.

Die Antwort lautet `status: "done"` mit der durchgeführten Aktion oder – bei einem Schlüssel mit Freigabepflicht – `status: "pending"` samt Anfrage-ID und Ablaufzeitpunkt: Es ist noch nichts geschehen, und der Agent sollte nicht erneut nachfragen.

Eine Ablehnung (eine feste Grenze, eine Adresse, die bereits eine Regel hat, keine aufzuhebende Sperre, keine aktive Edge-Firewall) liefert einen Tool-Fehler mit einer Meldung, auf die der Agent reagieren kann.

## Freigaben

![Die Seite Freigaben: ausstehende Anfragen vom API-Schlüssel eines KI-Agenten, jeweils mit der vorgeschlagenen Änderung, der Begründung des Agenten, dem Schlüssel, Zeitpunkt und Herkunft der Anfrage, Ablaufzeitpunkt sowie Schaltflächen zum Freigeben oder Ablehnen.](../../images/panel-approvals.png)

Die Seite Freigaben des Panels (`approvals:view`) listet die Anfragen von Agenten auf: die Änderung in verständlichen Worten, die Begründung des Agenten, den Schlüssel, wann und von wo aus angefragt wurde sowie wann die Anfrage abläuft. Das Freigeben einer Anfrage (`approvals:update` sowie die eigene Berechtigung der jeweiligen Änderung, sodass niemand freigeben kann, was er selbst nicht ausführen dürfte) führt die Änderung sofort aus und protokolliert sie unter der freigebenden Person; das Ablehnen tut nichts. Über jede Anfrage wird genau einmal entschieden. Die Voreinstellungen Operator und Administrator dürfen freigeben; Betrachter sehen die Liste.

Niemand muss die Seite ständig im Blick behalten: Jede Anfrage wird beim Eintreffen an die [Benachrichtigungsrouten](alerts.md) gesendet und nennt Schlüssel, Änderung, Adresse und Begründung des Agenten samt Link zur Seite. Dafür sorgt das standardmäßig aktive Ereignis `approval_requested`; entfernen Sie es aus `notifications.events` (in der Konfiguration oder auf der Seite Einstellungen), um es abzuschalten. Diese Benachrichtigungen werden nicht gedrosselt, da jede einzelne auf eine Entscheidung wartet. Der Link nutzt `app.url`; nehmen Sie dort daher ein eventuelles Unterverzeichnis auf, unter dem die App ausgeliefert wird. Jede Anfrage löst außerdem `Shieldon\Laravel\Events\ApprovalRequested` für eigene Listener aus. Ohne eingerichtete Route wird nichts versendet und die Anfragen laufen unbemerkt ab; richten Sie also eine Route ein, bevor Sie Schlüssel mit Freigabepflicht ausgeben.

Ein Schlüssel kann bis zu 50 wartende Anfragen gleichzeitig haben (eine entschiedene oder abgelaufene Anfrage gibt ihren Platz wieder frei); die Zählung erfolgt unter einer Sperre (Lock), sodass gleichzeitig gesendete Anfragen dieses Limit nicht überschreiten können. Der Lock liegt im Cache-Store der Einstellungen, den alle Server teilen müssen: `redis` oder `database` (`file` nur auf einem einzelnen Host; niemals `array`).

Bevor eine freigegebene Anfrage ausgeführt wird, wird sie erneut geprüft: Der Schlüssel muss noch existieren, darf nicht abgelaufen sein, muss den Scope besitzen, und die Änderung muss weiterhin zulässig sein – feste Grenzen eingeschlossen. Andernfalls wird sie als fehlgeschlagen markiert, es wird nichts ausgeführt und die Seite nennt den Grund. Eine Anfrage, über die nicht innerhalb von `shieldon.mcp.approval_minutes` (1440, also ein Tag) entschieden wird, läuft ab. `shieldon:prune` löscht Anfragen, die vor mehr als `shieldon.mcp.approval_retention_days` (30) Tagen entschieden wurden oder abgelaufen sind; das Audit-Log bewahrt die Entscheidungen auf.

## Feste Grenzen

Kein Schlüssel, kein Scope und keine Freigabe kann diese Grenzen umgehen – weder auf dem MCP-Server noch über die REST-API. Ein Schlüssel darf niemals sperren:

- einen privaten oder reservierten Adressbereich (RFC 1918, Loopback, Link-Local, Dokumentations- und sonstige Sonderbereiche, IPv4 und IPv6);
- eine Adresse in `shieldon.edge.never_block`: die eigenen Adressen des Servers, seine Load-Balancer, das Büro;
- eine zugelassene Adresse, ob über die Zulassungsliste in den Einstellungen oder über eine Zulassungsregel;
- einen vertrauenswürdigen Crawler, also einen per DNS verifizierten Suchmaschinen- oder Social-Network-Crawler (`TrustedBotRule`), unabhängig davon, was `edge.skip_trusted_bots` vorgibt.

Lassen sich diese Listen nicht lesen, wird jede Sperre per Schlüssel abgelehnt, bis sie wieder lesbar sind. Zudem nimmt jeder Schlüssel höchstens `shieldon.api.bans_per_hour` (20) Sperren pro Stunde vor – oder den ihm individuell zugewiesenen Wert (0 bis 1000; 0 für keine); darüber hinaus wird jede Sperre bis zum Ende der Stunde abgelehnt (429 mit `Retry-After` in der REST-API). Ein Testlauf (`dry_run`) zählt nicht mit. Bei aktiver Freigabepflicht zählt jede Sperre bereits im Moment der Anfrage, unabhängig davon, ob sie später freigegeben, abgelehnt oder nicht rechtzeitig entschieden wird: Das Limit begrenzt also auch, wie viele Sperren ein Agent vorschlagen darf. Personen, die direkt im Panel sperren, unterliegen diesen Grenzen nicht: Sie sehen selbst, was sie sperren.

`check_ip` teilt einem Agenten vorab mit, ob eine Adresse geschützt ist (`never_banned_by_keys`), sodass er es gar nicht erst versuchen muss.

## Audit-Log

Jede über den MCP-Server vorgenommene Änderung wird im [Audit-Log](admin-panel.md) als Änderung über den Schlüssel protokolliert (mit öffentlicher ID, Namen und Konto): die Sperre, Entsperrung oder Synchronisierung selbst, jede Freigabeanfrage (`approvals.request`) und jede durch eine feste Grenze abgelehnte Sperre (`rules.ban_refused`). Entscheidungen werden unter der Person protokolliert, die sie getroffen hat (`approvals.approve`, `approvals.reject`, `approvals.approve_failed`), und die durch eine Freigabe ausgeführte Änderung nennt die Anfrage, aus der sie stammt.

## Einen Client verbinden

Der Endpunkt spricht den Streamable-HTTP-Transport von MCP. Verwenden Sie außerhalb Ihres eigenen Rechners HTTPS: Der Schlüssel wird in einem Header übertragen.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Oder in der `.mcp.json` des Projekts, wobei der Schlüssel aus der Umgebung gelesen wird, damit er nicht im Repository landet:

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Andere Clients.** Jeder MCP-Client, der Streamable HTTP spricht und einen Header senden kann, funktioniert genauso: die obige URL und `Authorization: Bearer shd_...`. Ein Client, der nur stdio unterstützt, erreicht den Endpunkt über eine Brücke wie `mcp-remote` (der Header wird über eine Umgebungsvariable übergeben, ohne Leerzeichen nach dem Doppelpunkt, da manche Clients Argumente an Leerzeichen trennen):

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Fragen Sie dann beispielsweise: „Warum wurde 203.0.113.7 gestern blockiert?“ oder „Schau dir an, was in der letzten Stunde blockiert wurde, und schlage Sperren für die schlimmsten Störer vor.“ Bei aktivierter Freigabepflicht erscheinen die Sperren auf der Seite Freigaben, damit Sie darüber entscheiden können.

## Einen Schlüssel sicher aufbewahren

- Behandeln Sie den Schlüssel wie ein Passwort: Bewahren Sie ihn in einer Umgebungsvariablen oder einem Secret-Store auf, niemals in einer eingecheckten Datei. Das Präfix `shd_` ermöglicht es Secret-Scannern, einen geleakten Schlüssel zu erkennen; widerrufen Sie ihn auf der Seite API-Schlüssel, und er verliert sofort seine Wirkung.
- Verwenden Sie einen eigenen Schlüssel pro Agent und Maschine, sodass ein Widerruf nur diesen einen stoppt und das Audit-Log sie auseinanderhalten kann.
- Ein Agent liest nicht vertrauenswürdige Texte (Pfade in Protokollen, User-Agents); mit aktivierter Freigabepflicht kann eine über ein Protokoll eingeschleuste Prompt-Injection schlimmstenfalls eine Änderung vorschlagen, die anschließend von einem Menschen geprüft wird.

## Siehe auch

- [REST-API](api.md): die Schlüssel und dieselben Aktionen über HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog): wie der Tool-Katalog und die API-Dokumentation aufgebaut sind, für Mitwirkende.
