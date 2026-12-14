# Documentazione di Shieldon 3.x

Le guide per installare, configurare ed eseguire Shieldon 3.x, un web application firewall per PHP con integrazione di primo livello con Laravel. Inizia da [Installazione](installation.md) e [Come funziona](how-it-works.md); il resto può essere letto in qualsiasi ordine. La pagina principale del progetto è il [README](../../../README.md).

Le guide seguenti sono rivolte a chi installa ed esegue Shieldon; i nomi dei file sono in minuscolo. I documenti di progettazione per i collaboratori si trovano separatamente in [design/](#per-i-collaboratori), con nomi in maiuscolo. Una guida più lunga di 400 righe si apre con l'elenco delle sue sezioni.

## Per iniziare

| Documento | Cosa tratta |
|---|---|
| [Installazione](installation.md) | Requisiti, il pacchetto, le migrazioni, il middleware, l'indirizzo del client dietro un CDN o un load balancer, il worker delle code, la pulizia pianificata, il primo account del pannello, l'aggiornamento di Shieldon (3.x). |
| [Come funziona](how-it-works.md) | La terminologia, i livelli, la pipeline di ispezione, i verdetti, le regole, i filtri e i ban. |
| [Configurazione](configuration.md) | Le sezioni di `config/shieldon.php`, le impostazioni a runtime e le pagine visibili ai visitatori con le relative traduzioni. |

## Protezione

| Documento | Cosa tratta |
|---|---|
| [Componenti delle regole](rule-components.md) | Ordinamento e attivazione delle fasi nel pannello, il controllo dell'ordine, i componenti creati senza codice, il test di una richiesta. |
| [Honeypot](honeypot.md) | URL esca nascosti nel tuo JavaScript che bannano chiunque ne richieda uno. |
| [Sonde degli scanner](scanner-probes.md) | Rifiuto dei percorsi provati dagli scanner di vulnerabilità e ban di chi continua a provare. |
| [Bannare le richieste effettuate per altri siti](cross-site-bans.md) | Perché una richiesta effettuata da un browser per un altro sito non viene bannata per impostazione predefinita e l'opzione che la banna. |
| [Il cookie JavaScript](javascript-cookie.md) | Verifica tramite sfida dei client che non eseguono JavaScript, mantenendo funzionanti i client AJAX e API. |
| [Driver CAPTCHA](captcha.md) | Immagine, proof of work, puzzle a scorrimento, reCAPTCHA e Turnstile: cosa dimostra ciascuno e quanto costa. |

## Operatività

| Documento | Cosa tratta |
|---|---|
| [Avvisi](alerts.md) | Avvisi di ban via e-mail, Slack, Discord e Telegram, e la protezione dal flood. |
| [Firewall edge](edge-firewalls.md) | Invio dei ban permanenti a Cloudflare, AWS WAF, Google Cloud Armor o Azure WAF e lettura dell'indirizzo del client dietro un edge. |
| [Blocco sul server con fail2ban](fail2ban.md) | Blocco degli indirizzi bannati su un singolo server raggiunto direttamente. |
| [Esecuzione su più server](several-servers.md) | Quale stato risiede dove e cosa deve condividere ogni server. |
| [Limitazioni note](known-limitations.md) | Compromessi da conoscere. |

## Pannello di amministrazione e automazione

| Documento | Cosa tratta |
|---|---|
| [Pannello di amministrazione](admin-panel.md) | Le pagine del pannello, il registro di audit, la pagina System e il tuo logo. |
| [Account del pannello](panel-accounts.md) | Account, ruoli e permessi, autenticazione a due fattori e accesso tramite gli utenti della tua applicazione. |
| [API REST](api.md) | Chiavi API, endpoint, errori, limiti e il documento OpenAPI. |
| [openapi.json](../../3.x/openapi.json) | Il documento OpenAPI 3.1 dell'API REST, mantenuto allineato al codice tramite un test. |
| [Agenti IA e MCP](mcp.md) | Il server MCP, i suoi strumenti, le approvazioni e i limiti rigidi, e la connessione di un client. |
| [Comandi Artisan e facade](artisan.md) | Ogni comando, la facade `Shieldon` e gli eventi. |

## Oltre Laravel

| Documento | Cosa tratta |
|---|---|
| [Estensione](extending.md) | Fasi, driver CAPTCHA e impostazioni personalizzate. |
| [Senza Laravel](without-laravel.md) | PHP puro e WordPress: il front controller, l'honeypot, le sonde, gli avvisi e la sincronizzazione edge. |

## Aggiornamento

[UPGRADE.md](../../../UPGRADE.md) elenca cosa è cambiato dalla versione 2.x e come migrare un'installazione 2.x; [CHANGELOG.md](../../../CHANGELOG.md) elenca le modifiche per ciascuna release.

## Per i collaboratori

I documenti in `design/` sono i contratti di progettazione rispetto ai quali vengono valutati codice e revisioni. Gli utenti non ne hanno bisogno.

| Documento | Cosa tratta |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Obiettivi, livelli, flusso delle richieste, pattern, struttura delle directory, basi di sicurezza e prestazioni, test. |
| [EDGE.md](../../3.x/design/EDGE.md) | Progettazione della sincronizzazione con i firewall edge e come ciascun driver comunica con il rispettivo provider. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Cosa è stato realizzato in ogni fase e cosa arriverà in seguito. |
