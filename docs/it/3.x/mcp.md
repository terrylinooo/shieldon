# Agenti AI e MCP

[Tutta la documentazione](README.md)

Shieldon espone un server [MCP](https://modelcontextprotocol.io) (Model Context Protocol) all'indirizzo `{panel.path}/mcp` (`/shieldon/mcp`), consentendo a un agente AI come Claude Code, o a qualsiasi altro client MCP, di verificare cosa blocca il firewall e perché e, quando lo consenti, bloccare o sbloccare un indirizzo oppure inviare i blocchi ai firewall edge. L'autenticazione avviene con una chiave API, le stesse chiavi usate dall'[API REST](api.md), e l'agente non può fare nulla oltre gli ambiti della chiave. Questa pagina spiega come attivare il server, creare una chiave per un agente, gli strumenti disponibili, le approvazioni, i limiti rigidi e come collegare un client.

## Attivazione

Il server si basa sul pacchetto ufficiale [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`), che Shieldon suggerisce ma non richiede come dipendenza obbligatoria:

```bash
composer require laravel/mcp
```

Con il pacchetto installato l'endpoint è disponibile; senza di esso, oppure con `SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), la route `/mcp` non esiste affatto. Esegui `php artisan migrate` dopo aver aggiornato Shieldon: le richieste in attesa di approvazione risiedono in `shieldon_approvals` e le chiavi acquisiscono due nuove colonne.

La route viene decisa al momento della registrazione delle route. Se l'applicazione le mette in cache (`php artisan route:cache` o `optimize`, come nella maggior parte degli ambienti di produzione), riesegui il comando dopo aver installato `laravel/mcp` o modificato `SHIELDON_MCP_ENABLED`; con una configurazione in cache, esegui prima `php artisan config:clear` (o `config:cache`) dopo aver modificato `.env`. La pagina Chiavi API e la pagina Sistema del pannello ricavano in tal caso lo stato dell'endpoint dalle route in cache, così non lo segnalano mai come pronto se manca una route ("Assente dalle route in cache").

Come l'API REST, l'endpoint è stateless: nessuna sessione, nessun cookie e nessun token CSRF, una chiave su ogni richiesta (`Authorization: Bearer shd_...`), il limite di richieste al minuto proprio della chiave, e nessuna disponibilità in modalità gate, dove le chiavi non esistono. `shieldon.mcp.middleware` viene eseguito prima del controllo della chiave.

## Nel pannello

La pagina **Chiavi API** del pannello contiene una scheda **Collega un agente AI (MCP)** (il pulsante in cima alla pagina porta direttamente ad essa). Mostra:

- l'URL dell'endpoint di questa installazione, costruito a partire dall'indirizzo con cui viene raggiunto il pannello, `shieldon.panel.path` (e `shieldon.panel.domain`);
- se il server è pronto, disattivato tramite `SHIELDON_MCP_ENABLED=false`, in attesa di `laravel/mcp` (con il comando `composer require` da eseguire), oppure assente dalle route in cache;
- la chiave consigliata (vedi sotto), gli strumenti con gli ambiti richiesti da ciascuno, nonché il comando per Claude Code e un blocco `mcpServers` pronti da copiare, con `shd_YOUR_KEY` al posto della chiave.

Subito dopo aver creato una chiave, lo stesso comando e lo stesso blocco vengono mostrati già compilati con la nuova chiave. È l'unica occasione in cui ciò avviene: Shieldon conserva solo l'hash della chiave, quindi una volta chiusa la scheda la chiave non può più essere visualizzata.

La scheda **MCP** della **Documentazione API** del pannello (il link in alto a destra, `api_keys:view`) funge da riferimento completo: l'endpoint e la sua disponibilità, il trasporto (Streamable HTTP) e l'header della chiave, le configurazioni dei client, le protezioni e i limiti rigidi, le istruzioni che il server fornisce agli agenti e ogni strumento con titolo, descrizione, parametri (nome, tipo, obbligatorietà, descrizione), ambiti richiesti, se effettua scritture, `dry_run` e approvazione. È generata direttamente dalle definizioni degli strumenti del server (`Shieldon\Laravel\Enums\McpTool`, l'elenco registrato dal server), quindi mostra gli strumenti e i parametri anche prima che `laravel/mcp` sia installato, indicando ciò che manca. I parametri richiedono Laravel 12.41 o successivo; su una versione precedente la scheda lo segnala. La scheda usa la lingua del pannello; ciò che legge un agente rimane in inglese.

## Creazione di una chiave per un agente

Crea la chiave nella pagina [Chiavi API](api.md) del pannello, proprio come per uno script:

1. Assegnale un nome che identifichi l'agente e dove viene eseguito ("Claude Code sul portatile di Ada"), così il registro di audit e la pagina Approvazioni indicano chi ha fatto la richiesta.
2. Seleziona soltanto gli ambiti necessari agli strumenti desiderati (vedi sotto). All'inizio è selezionato soltanto `view`, quindi una nuova chiave legge soltanto a meno che tu non le conceda di più.
3. Lascia selezionata l'opzione **Le scritture richiedono l’approvazione di una persona** (predefinita). I blocchi, gli sblocchi e le sincronizzazioni dell'agente resteranno quindi in attesa nella pagina Approvazioni finché qualcuno non li approva.
4. Mantieni una scadenza breve, aggiungi gli indirizzi di provenienza se sono fissi e, se preferisci, imposta un valore di **Blocchi all’ora** inferiore al predefinito.

La configurazione consigliata è una chiave con permessi di lettura più `rules:create` (e `rules:delete` o `edge:sync` se necessario) con approvazione attiva: l'agente indaga in autonomia e propone le modifiche, mentre una persona decide. Deseleziona l'approvazione solo per un agente di cui ti fidi per agire da solo, e anche in quel caso restano validi i limiti rigidi descritti più avanti.

Una chiave le cui scritture richiedono approvazione può solo leggere sull'API REST: la coda di approvazione appartiene al server MCP, quindi la stessa chiave non può aggirarla scrivendo con `curl`. Un tentativo di scrittura lì viene respinto con stato 403, `error.approval_required: true` e un messaggio esplicativo.

## Strumenti

| Strumento | Cosa fa | Ambiti |
|---|---|---|
| `get_dashboard` | Cosa ha bloccato il firewall nell'ultimo giorno e negli ultimi giorni, le regole memorizzate e la configurazione | `dashboard:view` |
| `search_logs` | Il log del firewall, dal più recente al più vecchio, filtrato per indirizzo, azione, motivo e periodo, paginato | `logs:view` |
| `list_rules` | I consensi e i blocchi memorizzati, con la scadenza e il loro stato sui firewall edge | `rules:view` |
| `check_ip` | La situazione di un indirizzo e se una chiave può bloccarlo | `rules:view` |
| `explain_ip` | Perché un indirizzo è stato bloccato: la sua regola (chi o quale filtro, da quando, fino a quando) e le ultime voci del log, riassunte in una frase | `rules:view`, `logs:view` |
| `get_edge_status` | I firewall edge, i relativi problemi di configurazione e le ultime sincronizzazioni (mai una credenziale) | `edge:view` |
| `ban_ip` | Blocca un indirizzo che non ha ancora alcuna regola, per `seconds` o in modo permanente | `rules:create` |
| `unban_ip` | Revoca un blocco e azzera i contatori dei filtri a meno che `reset_counters` non sia `false` | `rules:delete` |
| `sync_edge` | Mette subito in coda una sincronizzazione dei blocchi permanenti verso i firewall edge | `edge:sync` |

Il server elenca solo gli strumenti che la chiave può utilizzare e verifica nuovamente gli ambiti a ogni chiamata, man mano che eventuali permessi vengono ridotti sull'account. Gli strumenti invocano i controller e le Core Action del pannello, quindi un agente legge ciò che mostra il pannello e ogni modifica esegue gli stessi controlli.

### Strumenti di scrittura

Ogni strumento di scrittura accetta:

- `dry_run`: `true` risponde con ciò che la chiamata farebbe (`would`), se resterebbe in attesa di approvazione e, per un blocco, quanti blocchi restano alla chiave in quest'ora, senza modificare nulla. Per un'esecuzione in `dry_run` non viene registrato nulla.
- `note`: la motivazione, espressa con le parole dell'agente (massimo 500 caratteri), mostrata alla persona che approva la richiesta.

La risposta è `status: "done"` con ciò che è stato eseguito oppure, per una chiave le cui scritture richiedono approvazione, `status: "pending"` con l'ID della richiesta e la sua scadenza: nulla è ancora avvenuto e l'agente non deve ripetere la richiesta.

Un rifiuto (un limite rigido, un indirizzo che ha già una regola, nessun blocco da revocare, nessun firewall edge attivo) restituisce un errore dello strumento con un messaggio su cui l'agente può basarsi.

## Approvazioni

![La pagina Approvazioni: richieste in sospeso provenienti dalla chiave API di un agente AI, ciascuna con la modifica proposta, la nota dell'agente, la chiave, quando e da dove è stata richiesta, quando scade e i pulsanti per approvarla o rifiutarla.](../../images/panel-approvals.png)

La pagina Approvazioni del pannello (`approvals:view`) elenca le richieste inviate dagli agenti: la modifica descritta a parole, la nota dell'agente, la chiave, quando e da dove è arrivata la richiesta e quando scade. Approvarne una (`approvals:update` insieme al permesso proprio della modifica, così nessuno può approvare ciò che non potrebbe eseguire di persona) applica subito la modifica, registrandola sotto la persona che l'ha approvata; rifiutarne una non esegue nulla. Ogni richiesta può essere decisa una sola volta. I preset Operatore e Amministratore possono approvare; i Visualizzatori possono consultare l'elenco.

Nessuno deve sorvegliare continuamente la pagina: ogni richiesta viene inviata ai [percorsi di avviso](alerts.md) non appena arriva, indicando la chiave, la modifica, l'indirizzo e la nota dell'agente, insieme a un link alla pagina. Si tratta dell'evento `approval_requested`, attivo per impostazione predefinita; rimuovilo da `notifications.events` (nella configurazione o nella pagina Impostazioni) per disattivarlo. Questi avvisi non vengono limitati dal throttle, poiché ciascuno attende una decisione. Il link usa `app.url`, quindi includi in esso l'eventuale sottocartella da cui è servita l'applicazione. Ogni richiesta invia inoltre l'evento `Shieldon\Laravel\Events\ApprovalRequested`, utilizzabile da un tuo listener personalizzato. Senza un percorso configurato, non viene inviato nulla e le richieste scadono senza essere viste: configurane quindi uno prima di distribuire chiavi con l'approvazione attiva.

Una chiave può avere fino a 50 richieste in attesa contemporaneamente (una richiesta decisa o scaduta libera il proprio posto), conteggiate sotto lock in modo che richieste inviate in parallelo non possano superare il limite. Il lock si trova nello store di cache delle impostazioni, che deve essere condiviso tra tutti i server: `redis` o `database` (`file` solo su un singolo host; mai `array`).

Prima che una richiesta approvata venga eseguita, viene verificata nuovamente: la chiave deve esistere ancora, non essere scaduta e possedere ancora l'ambito, e la modifica deve essere tuttora eseguibile, limiti rigidi compresi. In caso contrario viene contrassegnata come non riuscita, non viene eseguito nulla e la pagina ne spiega il motivo. Una richiesta non decisa entro `shieldon.mcp.approval_minutes` (1440, un giorno) scade. `shieldon:prune` elimina le richieste decise o scadute da più di `shieldon.mcp.approval_retention_days` (30) giorni; il registro di audit conserva comunque le decisioni.

## Limiti rigidi

Nessuna chiave, nessun ambito e nessuna approvazione può aggirare questi limiti, né sul server MCP né sull'API REST. Una chiave non può mai bloccare:

- un intervallo privato o riservato (RFC 1918, loopback, link-local, indirizzi di documentazione e altri intervalli per usi speciali, IPv4 e IPv6);
- un indirizzo presente in `shieldon.edge.never_block`: gli indirizzi del server stesso, i suoi load balancer, l'ufficio;
- un indirizzo consentito, presente nell'elenco dei consensi nelle impostazioni o tramite una regola di consenso;
- un crawler attendibile, ossia un crawler di un motore di ricerca o di un social network verificato tramite DNS (`TrustedBotRule`), indipendentemente da cosa imposti `edge.skip_trusted_bots`.

Se questi elenchi non risultano leggibili, ogni blocco richiesto con una chiave viene respinto finché non tornano leggibili. Inoltre, ogni chiave effettua al massimo `shieldon.api.bans_per_hour` (20) blocchi all'ora, o il numero specifico assegnatole (da 0 a 1000; 0 per nessuno); oltre tale soglia, un blocco viene respinto fino allo scadere dell'ora (429 con `Retry-After` sull'API REST). Un'esecuzione con `dry_run` non conta. Con l'approvazione attiva, ogni blocco viene conteggiato nel momento in cui viene richiesto, che venga poi approvato, rifiutato o lasciato scadere: il limite controlla anche quanti blocchi può proporre un agente. Chi effettua un blocco direttamente dal pannello non è soggetto a questi limiti: vede ciò che sta bloccando.

`check_ip` informa in anticipo un agente se un indirizzo è protetto (`never_banned_by_keys`), evitando che debba provare inutilmente.

## Registro di audit

Ogni modifica eseguita tramite il server MCP viene registrata nel [registro di audit](admin-panel.md) come eseguita tramite la chiave (con il suo ID pubblico, il suo nome e il suo account): il blocco, lo sblocco o la sincronizzazione stessa, ogni richiesta di approvazione (`approvals.request`) e ogni blocco respinto da un limite rigido (`rules.ban_refused`). Le decisioni vengono registrate sotto la persona che le ha prese (`approvals.approve`, `approvals.reject`, `approvals.approve_failed`), e la modifica applicata da un'approvazione riporta la richiesta da cui ha avuto origine.

## Collegare un client

L'endpoint utilizza il trasporto Streamable HTTP di MCP. Usa HTTPS al di fuori della tua macchina locale: la chiave viaggia in un header.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Oppure nel file `.mcp.json` del progetto, leggendo la chiave dall'ambiente così da non inserirla nel repository:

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

**Altri client.** Qualsiasi client MCP che supporti Streamable HTTP e possa inviare un header funziona allo stesso modo: l'URL indicato sopra e `Authorization: Bearer shd_...`. Un client che supporta solo stdio può raggiungerlo tramite un bridge come `mcp-remote` (l'header viene passato attraverso una variabile d'ambiente, senza spazio dopo i due punti, perché alcuni client suddividono gli argomenti sugli spazi):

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

Poi puoi chiedere, ad esempio: "Perché 203.0.113.7 è stato bloccato ieri?" oppure "Controlla cosa è stato bloccato nell'ultima ora e proponi dei blocchi per i casi peggiori." Con l'approvazione attiva, i blocchi proposti compariranno nella pagina Approvazioni affinché tu possa approvarli.

## Mantenere sicura una chiave

- Tratta la chiave come una password: conservala in una variabile d'ambiente o in un archivio di segreti, mai in un file sottoposto a commit. Il prefisso `shd_` consente agli scanner di segreti di individuarne l'eventuale esposizione; revocala nella pagina Chiavi API e smetterà subito di funzionare.
- Usa una chiave per ciascun agente e ciascuna macchina, così revocarne una ferma soltanto quell'istanza e il registro di audit le distingue chiaramente.
- Un agente legge testo non attendibile (percorsi nei log, User-Agent); con l'approvazione attiva, un prompt iniettato in un log può al massimo proporre una modifica che verrà comunque letta da una persona.

## Vedi anche

- [API REST](api.md): le chiavi e le stesse azioni tramite HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog): come vengono costruiti il catalogo degli strumenti e la documentazione API, per chi contribuisce al progetto.
