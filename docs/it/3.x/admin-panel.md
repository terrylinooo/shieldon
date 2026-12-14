# Pannello di amministrazione

[Tutta la documentazione](README.md)

Il pannello di amministrazione mostra ciò che Shieldon ha bloccato e consente di modificare regole, limiti e firewall edge senza effettuare un nuovo deploy. Questa pagina offre una panoramica delle sue schermate, per poi illustrare il registro di audit, la pagina Sistema e l'uso del tuo logo personalizzato. L'accesso, gli account, i ruoli e l'autenticazione a due fattori sono descritti in [Account del pannello](panel-accounts.md).

## Dove si trova

Il pannello risiede su `/shieldon` (`shieldon.panel.path`, `SHIELDON_PANEL_PATH`), sullo stesso host dell'applicazione a meno che `shieldon.panel.domain` non ne indichi un altro. Nessuna sezione del pannello si apre senza aver effettuato l'accesso, in qualsiasi ambiente.

- La sua API JSON viene eseguita sotto `shieldon.panel.middleware` (`web`), quindi usa la tua sessione e verifica il token CSRF. Tale middleware deve avviare una sessione e controllare il token CSRF, come fa `web`: senza la verifica del token, un altro sito potrebbe bloccare indirizzi a tuo nome.
- Ogni risposta del pannello vieta la visualizzazione all'interno di un frame (`X-Frame-Options` e `frame-ancestors` nella CSP).
- `shieldon.panel.path` non deve essere vuoto (altrimenti il pannello occuperebbe la home page dell'applicazione); imposta `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) su `false` per disattivare il pannello. Con le route in cache, esegui nuovamente `php artisan route:cache` dopo averlo attivato o disattivato.
- I file compilati del pannello vengono pubblicati da `shieldon:install`; ripubblicali dopo ogni aggiornamento (vedi [Installazione](installation.md)).

Il pannello ha un unico tema chiaro; rimane chiaro anche su un sistema impostato su scuro.

## Le pagine

| Pagina | Permesso | Cosa mostra |
|---|---|---|
| Dashboard | `dashboard:view` | Richieste negate, sottoposte a verifica e messe in coda negli ultimi `panel.dashboard_days` giorni (7; da 1 a 90), richieste bloccate al giorno, regole attive, configurazione e ultima sincronizzazione dei firewall edge. |
| Regole | `rules:view` | I consensi e i blocchi memorizzati, con lo stato di ciascun blocco sui firewall edge; aggiungi, modifica e revoca le regole. |
| Log | `logs:view` | Le richieste fermate dal firewall, filtrate per indirizzo IP, azione, motivo e intervallo di tempo. |
| [Componenti delle regole](rule-components.md) | `components:view` | Le fasi di ispezione in ordine, le loro opzioni e i relativi interruttori, i componenti creati nel pannello e una simulazione. |
| [Firewall edge](edge-firewalls.md) | `edge:view` | I provider, le loro impostazioni e l'ultima sincronizzazione, gli indirizzi contenuti in ciascuno e gli intervalli delle reti edge. |
| [Impostazioni](configuration.md) | `settings:view` | Le impostazioni di runtime e il tuo logo personalizzato. |
| [Sistema](#pagina-sistema) | `system:view` | Come è configurata l'installazione e se è integra. |
| [Utenti](panel-accounts.md) | `users:view` | Gli account del pannello, i loro ruoli e i permessi. |
| [Registro di audit](#registro-di-audit) | `audit:view` | Chi ha modificato cosa. |
| [Approvazioni](mcp.md) | `approvals:view` | Cosa hanno chiesto di modificare gli agenti AI. |
| [Chiavi API](api.md) | `api_keys:view` | Le chiavi per l'API REST e il server MCP. |

![La dashboard del pannello di amministrazione di Shieldon: richieste negate, sottoposte a verifica e messe in coda negli ultimi 7 giorni, richieste bloccate al giorno, regole attive e configurazione.](../../images/panel-dashboard.png)

![La pagina Regole: aggiungi un consenso o un blocco per un indirizzo IP e consulta le regole memorizzate con lo stato di ciascun blocco sui firewall edge.](../../images/panel-rules.png)

![La pagina Log: filtri per indirizzo IP, azione, motivo e periodo, con le richieste fermate dal firewall.](../../images/panel-logs.png)

Il server verifica il permesso a ogni chiamata API; il pannello si limita a nascondere ciò che un account non può utilizzare.

## Il menu dell'account

L'account con cui hai effettuato l'accesso si trova in fondo al menu: il relativo pulsante apre un menu con il tuo **Account** (password e autenticazione a due fattori), le **Chiavi API** (con `api_keys:view`), la lingua (English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia o العربية con layout da destra a sinistra; usa la locale dell'applicazione finché non ne scegli una, che questo browser ricorderà) e **Esci**. Il link **Documentazione API** in alto a destra (con `api_keys:view`) apre il riferimento per [API REST](api.md) e [MCP](mcp.md).

In modalità gate il menu mostra l'utente dell'applicazione e offre soltanto la scelta della lingua; vedi [Usare invece gli utenti della tua applicazione](panel-accounts.md).

## Registro di audit

Ogni modifica effettuata nel pannello viene registrata in un registro di audit (la tabella `shieldon_audit`): regole, impostazioni e credenziali edge, componenti delle regole e ordine della pipeline, liste di blocco e intervalli edge, una sincronizzazione richiesta manualmente, il logo, account, ruoli e permessi, l'obbligo di autenticazione a due fattori e la password e il secondo fattore di ciascun utente. Lo stesso vale per:

- ogni accesso e ogni conferma di una modifica sensibile (con il secondo fattore utilizzato: un codice dell'app oppure un codice di recupero e quanti ne restano);
- ogni password o codice errato (con il nome utente tentato e un codice errato durante la configurazione di un secondo fattore) e ogni disconnessione;
- ciò che modificano `shieldon:admin`, `shieldon:ban`, `shieldon:unban` e `shieldon:pipeline --reset`, registrati sotto "artisan" e il nome del comando;
- ogni chiave API creata o revocata, ogni modifica eseguita con una chiave e ogni chiave respinta (vedi [API REST](api.md)), nonché ogni richiesta di approvazione e la relativa decisione (vedi [Agenti AI e MCP](mcp.md)).

Ogni voce indica chi ha agito (l'account, la chiave API e il relativo account, oppure in modalità gate l'email, il nome o l'ID dell'utente dell'applicazione), cosa è stato fatto, l'indirizzo o l'account interessato, i valori prima e dopo, oltre all'indirizzo IP e al browser di provenienza. Le modifiche prive di un attore umano o chiave (un blocco applicato da un filtro, la facade chiamata dal codice della tua applicazione, i comandi pianificati) non vengono registrate.

I segreti non vengono mai registrati: nessuna password, nessun codice, nessun segreto TOTP o codice di recupero; una credenziale edge viene annotata solo come impostata, cancellata o riportata al valore predefinito, tramite la sua chiave. Il nome viene copiato nella voce, così resta leggibile anche dopo l'eliminazione dell'account.

![La pagina Registro di audit: filtri per attore, area, evento e periodo, con voci per accessi e regole aggiunte o modificate dagli account del pannello e da shieldon:ban da riga di comando, complete di indirizzo IP e browser di provenienza.](../../images/panel-audit.png)

La pagina Registro di audit (account con `audit:view`: Proprietari e Amministratori per impostazione predefinita) elenca le voci dalla più recente alla più vecchia, filtrabili per attore, area, evento e periodo; aprendo ciascuna voce si vede cosa è cambiato. Il registro riporta il ruolo e i permessi di ogni account e gli indirizzi da cui le persone accedono, inclusi dettagli sugli account che la pagina Utenti nasconderebbe: assegna quindi `audit:view` tenendone conto. Salvare un account o l'obbligo di autenticazione a due fattori senza modifiche non aggiunge alcuna voce. `shieldon:prune` elimina le voci più vecchie di `shieldon.audit.retention_days` (365 giorni; `null` le conserva tutte), oppure di `--audit-days`.

## Pagina Sistema

La pagina Sistema (`system:view`: Proprietari e Amministratori per impostazione predefinita) mostra come è configurata l'installazione e se è integra, evitando di dover aprire `.env` o eseguire artisan per verificarlo:

![La pagina Sistema: la scheda di installazione con le versioni di Shieldon, PHP e Laravel, ambiente di produzione, modalità debug disattivata, stato della chiave applicazione, percorso del pannello, modalità di accesso e stato della cache, con la variabile d'ambiente e la chiave di configurazione di ogni impostazione configurabile.](../../images/panel-system.png)

- **Installazione:** le versioni di Shieldon, PHP e Laravel, `APP_ENV`, la modalità debug, se `APP_KEY` è impostata, il percorso del pannello, il dominio e la modalità di accesso, e se configurazione e route sono in cache. Quando lo sono, una modifica a `.env` ha effetto solo dopo `php artisan config:cache` (o `config:clear`), mentre l'attivazione o disattivazione del pannello, dell'API REST o del server MCP richiede di rieseguire `php artisan route:cache` (o `optimize`); la pagina lo segnala esplicitamente.
- **Funzionalità:** ciascun interruttore con il valore attuale e la variabile d'ambiente che lo imposta: il firewall, il log e la sua conservazione, l'API REST, il server MCP (disattivato con `SHIELDON_MCP_ENABLED=false`, `laravel/mcp` installato o meno, assente dalle route in cache, il suo URL), il driver CAPTCHA, il preset dei proxy attendibili, ogni firewall edge (non usato, pronto o con impostazioni mancanti) e la sua simulazione, ogni destinazione degli avvisi, l'obbligo di autenticazione a due fattori, la coda e gli archivi di cache. Un valore salvato dal pannello è contrassegnato come tale, con un link alla pagina Impostazioni, Firewall edge o Utenti in cui viene modificato.
- **Dove sono conservati i dati:** gli archivi e le tabelle, e se ogni server condivide ciascuno di essi; vedi [Esecuzione su più server](several-servers.md).
- **Variabili d'ambiente:** ogni variabile letta da `config/shieldon.php`, individuata direttamente nel file (la copia pubblicata o quella del pacchetto), con la sua chiave di configurazione e il valore effettivo.
- **Controlli di integrità:** i controlli di `shieldon:doctor`, eseguiti a ogni apertura della pagina, con esito OK, avviso, non riuscito o saltato e la riga di dettaglio. Non effettuano chiamate di rete; **Esegui i controlli di rete** (con `edge:test`, al massimo tre volte al minuto) interroga anche ciascun firewall edge per leggerne l'elenco, come fa `shieldon:doctor --edge`. Sono inoltre elencati la pipeline attiva e le fasi modificate nella pagina Componenti delle regole.

La pagina è in sola lettura. Una credenziale, `APP_KEY`, un token, un URL webhook, un indirizzo per gli avvisi o un URL contenente una password vengono mostrati solo come "impostato" o "non impostato"; inoltre il testo che un controllo cita dall'esterno (il messaggio di un'eccezione, l'errore di un provider) viene ripulito dai valori segreti presenti nella configurazione e dalle credenziali salvate nella pagina Firewall edge, così l'errore di un provider che dovesse citarne uno mostra `[hidden]`. Il testo proprio di `shieldon:doctor` e i messaggi di Shieldon relativi a un'impostazione non compatibile (che citano la chiave `shieldon.*` e non riportano mai una credenziale) non vengono mai alterati. L'[API REST](api.md) espone lo stesso report all'endpoint `GET /system`, senza i controlli di rete.

## Il tuo logo

Il logo di Shieldon in alto a sinistra può essere sostituito dalla schermata Impostazioni (`settings:update`): scegli un file PNG, JPEG, WebP o SVG fino a 256 KB, controlla l'anteprima e salvalo. "Ripristina il logo predefinito" ripristina quello configurato in `config/shieldon.php` o, in assenza, il logo di Shieldon.

Il logo è conservato nella tabella `shieldon_files`, così ogni server mostra lo stesso, e viene disegnato alto 40 pixel in un proprio riquadro in alto a sinistra, sopra il menu e alto quanto la barra superiore, ridimensionato proporzionalmente e mai deformato; il suo testo alternativo è il nome dell'applicazione (`app.name`). Il logo di Shieldon, un file vettoriale, viene disegnato nello stesso riquadro ed è incluso nei file compilati del pannello, così come la favicon con lo scudo e l'elefante.

Per impostarne uno al momento del deploy, assegna a `shieldon.panel.logo` (o `SHIELDON_PANEL_LOGO`) un URL oppure un percorso sotto `public/`; un logo caricato dal pannello ha comunque la priorità.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

I file caricati vengono valutati in base al contenuto, mai dal nome o dal tipo inviato dal browser, e qualsiasi altro formato viene rifiutato. Viene rifiutato anche un SVG contenente script, gestori di eventi, dichiarazioni o documenti incorporati, e i loghi vengono sempre mostrati solo tramite `<img>`, dove un SVG non può eseguire script. Il logo viene servito dall'indirizzo stesso del pannello (`/shieldon/logo`) con il relativo `Content-Type`, `X-Content-Type-Options: nosniff` e una `Content-Security-Policy` isolata in sandbox, quindi una tua `Content-Security-Policy` richiede soltanto `img-src 'self'`; l'anteprima prima del salvataggio usa un URL `blob:`.

## Vedi anche

- [Account del pannello](panel-accounts.md): accesso, ruoli, autenticazione a due fattori e modalità gate.
- [API REST](api.md) e [Agenti AI e MCP](mcp.md): le azioni del pannello per script e agenti.
