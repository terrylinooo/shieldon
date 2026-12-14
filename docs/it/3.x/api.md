# API REST

[Tutta la documentazione](README.md)

Un'API REST esposta su `{panel.path}/api/v1` (`/shieldon/api/v1`) consente a script e agenti di leggere e modificare ciò che gestisce il pannello. Questa pagina illustra la creazione delle chiavi, l'uso dell'API, la paginazione e gli errori, i limiti, il documento OpenAPI e la documentazione API integrata nel pannello. Gli agenti AI possono utilizzare le stesse chiavi anche tramite il [server MCP](mcp.md).

## Cosa copre

L'API legge e modifica la dashboard, le regole, i log, i firewall edge (stato, sincronizzazione, test di connessione, liste di blocco), le impostazioni attive (sola lettura), il registro di audit e il report della [pagina Sistema](admin-panel.md) (`GET /system`, in sola lettura e senza controlli di rete). Richiede una chiave API e non usa mai una sessione: nessun cookie, nessun token CSRF.

Account, chiavi API, impostazioni e credenziali edge si modificano esclusivamente dal pannello. Lì la modifica di un'impostazione richiede `settings:update`; la gestione degli account, la creazione di una chiave, la modifica di una credenziale edge e una modifica della pipeline che riduce la protezione richiedono anche nuovamente la password o un codice ([modalità sudo](panel-accounts.md)). La pipeline e i componenti delle regole non sono ancora presenti nell'API.

Imposta `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) per disattivare l'API; con le route in cache, esegui di nuovo `php artisan route:cache`. `shieldon.api.middleware` viene eseguito prima della verifica della chiave. Le chiavi appartengono agli account propri del pannello, quindi in modalità gate l'API e la pagina Chiavi API non sono disponibili.

## Chiavi

![La pagina Chiavi API: pulsanti per collegare un agente AI o creare una chiave, la tabella delle chiavi con il relativo account, gli ambiti e i limiti, la scadenza e l'ultimo utilizzo, e la scheda dell'endpoint del server MCP.](../../images/panel-api-keys.png)

Crea una chiave nella pagina Chiavi API del pannello (`api_keys:create`; dopo 15 minuti richiede nuovamente la password). Assegnale un nome, una scadenza (90 giorni salvo diversa scelta, `shieldon.api.key_days`, al massimo `shieldon.api.max_key_days`, 365; solo i Proprietari possono crearne una che non scade mai), facoltativamente gli indirizzi o gli intervalli CIDR da cui può essere usata e un proprio limite di richieste al minuto (al massimo `shieldon.api.max_rate_limit`, 1.000), quindi seleziona i suoi ambiti. Puoi selezionare solo i permessi che possiedi tu stesso e all'inizio è selezionato soltanto `view`, così una chiave può solo leggere a meno che tu non le conceda di più. Una chiave creata per un agente può anche richiedere l'approvazione di una persona per le scritture; vedi [Agenti AI e MCP](mcp.md).

La chiave viene mostrata una sola volta, con un pulsante di copia: `shd_` e l'ID della chiave, poi il suo segreto. Shieldon conserva soltanto un hash SHA-256 del segreto, quindi una chiave smarrita non può essere recuperata: creane un'altra e revoca quella vecchia. Il prefisso `shd_` consente agli scanner di segreti di individuare una chiave esposta (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Una chiave non può mai fare più del proprio account: i permessi dell'account vengono letti a ogni richiesta, quindi una chiave perde un ambito nel momento esatto in cui lo perde il suo account. Una chiave senza scadenza smette di funzionare se il suo account non è più un Proprietario. L'eliminazione di un account revoca anche tutte le sue chiavi. La pagina elenca ogni chiave con il rispettivo account, gli ambiti (e ciò che resta utilizzabile se l'account ne ha persi alcuni), la scadenza e l'ultimo utilizzo (data/ora e indirizzo); revocarne una (`api_keys:delete`) la disattiva immediatamente.

La creazione, la revoca e ogni modifica eseguita con una chiave vengono annotate nel [registro di audit](admin-panel.md), sotto il nome della chiave e quello del suo account; lo stesso accade per una chiave respinta (segreto errato, scaduta, usata da un indirizzo non consentito, o senza scadenza con un account che non è più Proprietario).

## Chiamare l'API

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

## Paginazione ed errori

Gli elenchi accettano `page` e `per_page` (al massimo 100) e rispondono con `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`. Ogni errore ha un unico formato, qualunque sia la causa:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Stato | Quando |
|---|---|---|
| `unauthenticated` | 401 | Nessuna chiave, oppure chiave respinta. |
| `forbidden` | 403 | Alla chiave manca il permesso `permission` indicato nella risposta. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Con un header `Allow` che elenca i metodi accettati dal percorso. |
| `conflict` | 409 | L'indirizzo ha già una regola. |
| `invalid` | 422 | Con `fields`. |
| `throttled` | 429 | Con `retry_after`. |
| `server_error` | 500 | L'eccezione non viene mai mostrata. |

## Limiti

- Ogni chiave può inviare `shieldon.api.rate_limit` (60) richieste al minuto, salvo limite specifico assegnato alla chiave; le risposte includono gli header `X-RateLimit-Limit` e `X-RateLimit-Remaining`.
- Un indirizzo che invia 20 chiavi respinte in un minuto viene bloccato per il resto di quel minuto.
- Un blocco eseguito tramite una chiave è soggetto ai [limiti rigidi](mcp.md) del server MCP: respinto con `invalid` e un campo `refusal` che ne spiega il motivo (`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`), oppure con `throttled` e `refusal: "limit"` una volta superato il limite di blocchi all'ora della chiave (`shieldon.api.bans_per_hour`, 20, salvo limite specifico).
- Una chiave le cui scritture richiedono l'approvazione di una persona qui può solo leggere: un tentativo di scrittura restituisce `forbidden` con `approval_required: true` (eseguilo tramite il server MCP oppure usa una chiave senza obbligo di approvazione).

## Il documento OpenAPI

Il documento OpenAPI 3.1 è esposto su `/shieldon/api/v1/openapi.json` (con una chiave) ed è conservato in [openapi.json](../../3.x/openapi.json); ogni operazione indica il proprio permesso in `x-shieldon-permission`.

## Nel pannello

![La pagina Documentazione API: la scheda API REST con l'URL base di questa installazione, il pulsante per scaricare OpenAPI, l'header di autenticazione e i parametri di paginazione.](../../images/panel-api-docs.png)

Il link **Documentazione API** in alto a destra nel pannello (per gli account con `api_keys:view`) apre lo stesso documento, leggibile nel pannello: la sua scheda **API REST** mostra l'URL base di questa installazione e se l'API è attiva, come autenticarsi, il formato degli errori e la paginazione, quindi ogni endpoint suddiviso per tag con l'ambito richiesto, i parametri, il body e le risposte, un esempio `curl` con `shd_YOUR_KEY` al posto della chiave e il pulsante **Scarica openapi.json**. Nulla in questa pagina invia richieste reali. La pagina usa la lingua del pannello; il documento scaricato rimane in inglese. Il pannello lo legge da `GET {panel.path}/api/docs/openapi.json` tramite la propria sessione, generato dallo stesso `OpenApi::document()` della copia esposta dall'API e di quella inclusa nel repository, con l'URL di questa installazione impostato come server. La scheda **MCP** è descritta in [Agenti AI e MCP](mcp.md).

## Vedi anche

- [Agenti AI e MCP](mcp.md): le stesse chiavi, per gli agenti AI.
- [Account del pannello](panel-accounts.md): i permessi da cui derivano gli ambiti di una chiave.
