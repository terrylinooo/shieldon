# REST-API

[Alle Dokumentationen](README.md)

Eine REST-API unter `{panel.path}/api/v1` (`/shieldon/api/v1`) ermöglicht es Skripten und Agenten, die Funktionen des Panels abzurufen und zu steuern. Diese Seite behandelt das Erstellen von Schlüsseln, den Aufruf der API, Paginierung und Fehler, Limits, das OpenAPI-Dokument sowie die API-Dokumentation im Panel. KI-Agenten können dieselben Schlüssel auch über den [MCP-Server](mcp.md) nutzen.

## Was sie abdeckt

Die API liest und ändert Dashboard, Regeln, Protokolle, Edge-Firewalls (Status, Synchronisierung, Verbindungstest, Sperrlisten), die geltenden Einstellungen (nur lesend), das Audit-Log sowie den Bericht der [Systemseite](admin-panel.md) (`GET /system`, nur lesend, ohne Netzwerkprüfungen). Sie authentifiziert ausschließlich über einen API-Schlüssel, niemals über eine Sitzung: kein Cookie, kein CSRF-Token.

Konten, API-Schlüssel, Einstellungen und Edge-Zugangsdaten werden ausschließlich im Panel geändert. Dort erfordert das Ändern einer Einstellung `settings:update`; das Verwalten von Konten, das Erstellen eines Schlüssels, das Ändern von Edge-Zugangsdaten und eine Pipeline-Änderung, die den Schutz lockert, verlangen außerdem erneut das Passwort oder einen Code ([Sudo-Modus](panel-accounts.md)). Die Pipeline und die Regelkomponenten sind noch nicht Teil der API.

Setzen Sie `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`), um die API auszuschalten; bei gecachten Routen führen Sie anschließend erneut `php artisan route:cache` aus. `shieldon.api.middleware` läuft, bevor der Schlüssel geprüft wird. Schlüssel gehören zu den eigenen Konten des Panels, sodass die API und die Seite API-Schlüssel im Gate-Modus nicht vorhanden sind.

## Schlüssel

![Die Seite API-Schlüssel: Schaltflächen zum Verbinden eines KI-Agenten oder Erstellen eines Schlüssels, die Schlüsseltabelle mit Konto, Scopes und Limits, Ablaufdatum und letzter Verwendung sowie die Karte mit dem Endpunkt des MCP-Servers.](../../images/panel-api-keys.png)

Erstellen Sie einen Schlüssel auf der Seite API-Schlüssel des Panels (`api_keys:create`; nach 15 Minuten wird erneut nach Ihrem Passwort gefragt). Vergeben Sie einen Namen, eine Gültigkeitsdauer (90 Tage, sofern Sie nichts anderes wählen, `shieldon.api.key_days`, höchstens `shieldon.api.max_key_days`, 365; nur Inhaber dürfen unbefristete Schlüssel erstellen), optional die Adressen oder CIDR-Bereiche, von denen aus er verwendet werden darf, sowie ein eigenes Rate-Limit pro Minute (höchstens `shieldon.api.max_rate_limit`, 1.000), und haken Sie die gewünschten Scopes an. Es lassen sich nur Berechtigungen anhaken, die Sie selbst besitzen, und anfangs ist nur das Anzeigen angehakt, sodass ein Schlüssel nur liest, sofern Sie ihm nicht mehr erlauben. Ein für einen Agenten erstellter Schlüssel kann für Schreibzugriffe außerdem die Freigabe durch eine Person verlangen; siehe [KI-Agenten und MCP](mcp.md).

Der Schlüssel wird einmalig mit einer Kopieren-Schaltfläche angezeigt: `shd_`, gefolgt von der ID des Schlüssels und anschließend seinem Geheimnis. Shieldon speichert nur einen SHA-256-Hash des Geheimnisses, sodass ein verlorener Schlüssel nicht wiederhergestellt werden kann; erstellen Sie einen neuen und widerrufen Sie den alten. Das Präfix `shd_` ermöglicht es Secret-Scannern, einen versehentlich offengelegten Schlüssel zu erkennen (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Ein Schlüssel kann niemals mehr als sein zugehöriges Konto: Die Berechtigungen des Kontos werden bei jeder Anfrage geprüft, sodass ein Schlüssel einen Scope verliert, sobald sein Konto ihn verliert. Ein unbefristeter Schlüssel funktioniert nicht mehr, sobald sein Konto kein Inhaber mehr ist. Wird ein Konto gelöscht, werden seine Schlüssel mit ihm widerrufen. Die Seite listet jeden Schlüssel samt Konto, Scopes (und dem verbleibenden Umfang, falls das Konto Berechtigungen verloren hat), Ablaufdatum und letzter Verwendung (Zeitpunkt und Adresse); das Widerrufen (`api_keys:delete`) deaktiviert ihn sofort.

Das Erstellen, das Widerrufen sowie jede Änderung über einen Schlüssel werden im [Audit-Log](admin-panel.md) unter dem Namen des Schlüssels und seines Kontos protokolliert; ebenso jeder abgelehnte Schlüssel (falsches Geheimnis, abgelaufen, Verwendung von einer nicht zugelassenen Adresse oder unbefristeter Schlüssel eines Kontos, das kein Inhaber mehr ist).

## Die API aufrufen

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Seiten und Fehler

Listen unterstützen `page` und `per_page` (höchstens 100) und antworten mit `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`. Jeder Fehler hat unabhängig von der Ursache dieselbe Struktur:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Status | Wann |
|---|---|---|
| `unauthenticated` | 401 | Kein Schlüssel oder ein abgelehnter Schlüssel. |
| `forbidden` | 403 | Dem Schlüssel fehlt die in der Antwort genannte `permission`. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Mit einem `Allow`-Header, der die für diesen Pfad zulässigen Methoden nennt. |
| `conflict` | 409 | Für die Adresse existiert bereits eine Regel. |
| `invalid` | 422 | Mit `fields`. |
| `throttled` | 429 | Mit `retry_after`. |
| `server_error` | 500 | Die Exception wird niemals offengelegt. |

## Limits

- Jeder Schlüssel darf `shieldon.api.rate_limit` (60) Anfragen pro Minute senden, sofern ihm kein eigenes Limit zugewiesen wurde; die Antworten enthalten `X-RateLimit-Limit` und `X-RateLimit-Remaining`.
- Eine Adresse, die innerhalb einer Minute 20 abgelehnte Schlüssel sendet, wird für den Rest dieser Minute abgewiesen.
- Eine per Schlüssel erstellte Sperre unterliegt den [festen Grenzen](mcp.md) des MCP-Servers: abgelehnt mit `invalid` und einem `refusal`-Feld für den Grund (`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`), oder `throttled` mit `refusal: "limit"` oberhalb der zulässigen Sperren pro Stunde des Schlüssels (`shieldon.api.bans_per_hour`, 20, sofern ihm kein eigenes Limit gesetzt wurde).
- Ein Schlüssel, dessen Schreibzugriffe die Freigabe durch eine Person erfordern, kann hier nur lesen: Ein Schreibversuch liefert `forbidden` mit `approval_required: true` (führen Sie ihn über den MCP-Server aus oder verwenden Sie einen Schlüssel ohne Freigabepflicht).

## Das OpenAPI-Dokument

Das OpenAPI-3.1-Dokument wird unter `/shieldon/api/v1/openapi.json` (mit Schlüssel) ausgeliefert und liegt in [openapi.json](../../3.x/openapi.json); jede Operation nennt ihre erforderliche Berechtigung in `x-shieldon-permission`.

## Im Panel

![Die Seite API-Dokumentation: der Tab REST-API mit der Basis-URL dieser Installation, der Schaltfläche zum Herunterladen von OpenAPI, dem Authentifizierungs-Header und den Paginierungsparametern.](../../images/panel-api-docs.png)

Der Link **API-Dokumentation** oben rechts im Panel (für Konten mit `api_keys:view`) öffnet dasselbe Dokument direkt im Panel: Der Tab **REST-API** zeigt die Basis-URL dieser Installation und ob die API eingeschaltet ist, erläutert die Authentifizierung, das Fehlerformat sowie die Paginierung und listet anschließend jeden Endpunkt nach Tag sortiert samt benötigtem Scope, Parametern, Request-Body, Antworten und einem `curl`-Beispiel mit `shd_YOUR_KEY` als Platzhalter sowie einer Schaltfläche **openapi.json herunterladen**. Keine dieser Ansichten sendet eine Anfrage. Die Seite wird in der Sprache des Panels angezeigt; das heruntergeladene Dokument bleibt auf Englisch. Das Panel liest es über seine Sitzung unter `GET {panel.path}/api/docs/openapi.json`, erzeugt von demselben `OpenApi::document()` wie die API-Kopie und die eingecheckte Datei, jedoch mit der URL dieser Installation als Server. Der Tab **MCP** wird unter [KI-Agenten und MCP](mcp.md) beschrieben.

## Siehe auch

- [KI-Agenten und MCP](mcp.md): dieselben Schlüssel für KI-Agenten.
- [Panel-Konten](panel-accounts.md): die Berechtigungen, aus denen sich die Scopes eines Schlüssels speisen.
