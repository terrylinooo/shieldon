# Honeypot

[Tutta la documentazione](README.md)

Gli scanner estraggono gli endpoint API dagli script di un sito e li provano. L'honeypot ne offre loro alcuni da trovare: URL esca che sembrano endpoint per pagamenti, ordini e account, nascosti nel JavaScript compilato, che nessuna persona richiede mai. Questa pagina spiega cosa succede quando ne viene richiesto uno, le richieste che vengono rifiutate senza ban, come configurare le trappole con il plugin Vite e come mantenerle funzionanti. Fuori da Laravel, consulta [Senza Laravel](without-laravel.md).

![L'honeypot: shieldon:honeypot generate scrive percorsi esca in shieldon-honeypot.json; il plugin Vite distribuisce codice esca nei chunk JavaScript compilati; uno scanner che richiede un'esca viene rifiutato e bannato, mentre una richiesta browser cross-site viene rifiutata e registrata nei log ma non bannata per impostazione predefinita.](../../images/honeypot.svg)

## Cosa fa una trappola

Una richiesta verso una trappola, con qualsiasi metodo, viene rifiutata e l'indirizzo viene bannato per `honeypot.ban_seconds` (un giorno; 0 o null per sempre, il che lo invia anche ai [firewall edge](edge-firewalls.md); un ban che scade resta nell'applicazione). Viene registrata nei log con la motivazione `honeypot` e segnalata tramite [avviso](alerts.md) come `honeypot_ban`. La durata del ban può essere modificata a runtime sulla scheda della fase nella pagina [Componenti delle regole](rule-components.md).

## Richieste che non comportano il ban

Alcune richieste vengono rifiutate senza ban, in modo che nessuno possa ritorcere l'honeypot contro i tuoi stessi visitatori:

- La richiesta di un browser che non proviene da uno script del sito stesso: vengono bannate solo le richieste con `Sec-Fetch-Site` `same-origin` (o `none`), `Sec-Fetch-Dest` `empty`, `Sec-Fetch-Mode` `cors` (o `same-origin`) e senza `Sec-Purpose`. Un `<img>` su un altro sito che punta a una trappola, un link verso di essa e un `<a ping>` o `<link rel=prefetch>` in codice HTML pubblicato dai tuoi utenti non bannano nessuno. Una richiesta priva di tutti questi header (scanner, script, client a riga di comando) viene bannata, a meno che non invii `Sec-Purpose` (un prefetch o prerender).

  Gli header sono ciò che dichiara il client: uno scanner che invia `Sec-Fetch-Site: cross-site` a ogni richiesta sfugge al ban. Ciascuna delle sue richieste verso una trappola viene comunque rifiutata e registrata nei log, ma il suo indirizzo non viene bannato per il resto del sito. Per bannarlo comunque, attiva `honeypot.ban_cross_site` (nel pannello *Ban requests made for other sites*, disattivato di default): una richiesta che dichiara `Sec-Fetch-Site: cross-site` o `same-site` banna allora qualsiasi cosa dicano gli altri suoi header. Il prezzo è l'attacco prevenuto dal comportamento predefinito: qualsiasi pagina aperta dai tuoi visitatori può allora inserire una trappola in un `<img>` e farli bannare. Una trappola è nascosta nei tuoi script, quindi una pagina deve leggere il tuo bundle per trovarne una; consulta [Bannare le richieste effettuate per altri siti](cross-site-bans.md).
- Un indirizzo interno (loopback, privato, CGNAT). Dietro un proxy che `TrustProxies` non considera attendibile, ogni client appare come il proxy; bannarlo bannerebbe tutti. Imposta prima come attendibili i tuoi proxy; `shieldon:doctor` avvisa quando ogni indirizzo è considerato attendibile, poiché un `X-Forwarded-For` falsificato può allora far bannare qualsiasi indirizzo su un server raggiungibile senza passare dal proxy.

## Configurazione

1. Genera il file delle trappole e committalo con l'applicazione:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Questo scrive `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) con percorsi come `/api/v2/payments/paypal/capture/8f3a1c` o `/billing/invoices/2210984/pdf`. Un percorso a cui risponde una rotta della tua applicazione, il pannello o il modulo di sfida non viene mai generato. `shieldon.honeypot.count` e `shieldon.honeypot.keywords` contengono i valori predefiniti.

2. Aggiungi il plugin Vite, che legge il file durante la build:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Aggiunge codice che nomina le trappole (mappe di endpoint, tabelle di rotte, helper di richiesta) all'inizio, al centro e alla fine del primo, del mediano e dell'ultimo chunk JavaScript, dopo la minificazione. Il codice non viene mai chiamato: non esegue nulla e non effettua alcuna richiesta. Le source map restano corrette; i file CSS e gli altri file non vengono toccati, né viene toccato un bundle server (SSR). Inseriscilo prima dei plugin che calcolano hash o elencano i file compilati (subresource integrity, precache manifest di una PWA), in modo che vedano il codice finale. Sotto `vite dev` non fa nulla e non richiede alcun pacchetto.

   | Opzione | Cosa fa |
   |---|---|
   | `file` | Il file delle trappole, relativo alla directory della configurazione di Vite (`shieldon-honeypot.json`). |
   | `base` | Il percorso di un'applicazione servita da una sottodirectory, come `'/shop'`, anteposto a ciascuna trappola. |
   | `positions` | Dove nel chunk viene inserito il codice (`['start', 'middle', 'end']`). |
   | `chunks` | Un filtro dei chunk da utilizzare. |
   | `missing` | `'warn'` (predefinito), `'error'` o `'ignore'` quando non esiste alcun file delle trappole. |
   | `enabled` | `false` disattiva il plugin. |

3. Distribuisci in produzione insieme al file delle trappole. Il provider instrada ogni trappola attraverso il firewall, quindi una trappola viene intercettata anche quando il middleware `shieldon` viene eseguito solo sul gruppo `web`. Esegui `php artisan route:cache` in produzione: senza di essa, ogni richiesta legge il file delle trappole e ne registra le rotte (il doctor avvisa). Rigenera la cache delle rotte dopo un nuovo file delle trappole; sotto Octane, riavvia i worker. Su [più server](several-servers.md), il file viene distribuito con ogni deploy, come il codice.

### Senza Vite

`php artisan shieldon:honeypot list --json` stampa i percorsi come lista JSON affinché il tuo processo di build li inserisca in uno script nel modo che preferisci: come stringhe che qualsiasi scanner che legge lo script scambierebbe per endpoint. Il file è semplice JSON, quindi puoi anche modificare i percorsi a mano (`shieldon:doctor` segnala se non è più leggibile).

### Ziggy e Wayfinder

Le rotte trappola non hanno nome, quindi `@routes` di Ziggy e le rotte nominate di Wayfinder non le elencano mai in una pagina; sono invece contrassegnate con il valore predefinito di rotta `_shieldon_trap`. Se un tuo strumento elenca il percorso di ogni rotta, escludi le rotte con quel valore predefinito. Wayfinder genera anche un file di azioni per ciascun controller, quello di `HoneypotController` con i percorsi trappola sotto un nome parlante: non importarlo mai (né un barrel del namespace `Shieldon`), oppure elimina `resources/js/actions/Shieldon` dopo `php artisan wayfinder:generate`.

## Gestione delle trappole

`shieldon:honeypot list` mostra le trappole; `shieldon:honeypot check` fallisce se nel frattempo una rotta dell'applicazione risponde a una di esse; `shieldon:doctor` indica quante trappole esistono, oppure che l'honeypot non è configurato. Per ruotare le trappole, esegui `generate --force`, ricompila il frontend e distribuisci entrambi insieme. La fase legge un file delle trappole nuovo o modificato alla richiesta successiva, ma con le rotte in cache le rotte trappola restano quelle in cache finché non esegui nuovamente `php artisan route:cache` (riavvia anche i worker di Octane).

Laravel confronta le rotte distinguendo maiuscole e minuscole, quindi `/API/V2/...` per una trappola `/api/v2/...` raggiunge il firewall solo dove il middleware `shieldon` viene eseguito su ogni richiesta; altrove restituisce un 404, come per qualsiasi percorso sconosciuto. Le rotte vengono registrate anche quando la fase è disattivata e rispondono 404.

## Posizione nell'ordine

`HoneypotRule` è presente in `shieldon.stages` ed è attiva di default; senza un file delle trappole non fa nulla oltre a una chiamata `stat()` per richiesta. Mantienila sotto la regola IP, le regole salvate e i crawler attendibili, come è di default (altrimenti il [controllo di ordinamento](rule-components.md) avvisa): un indirizzo consentito e un crawler attendibile, che esegue il rendering degli script e può seguire un URL trovato, la saltano.

Un client che dichiara lo user agent di un crawler che la fase dei crawler attendibili non è riuscita a verificare (budget di lookup esaurito o DNS in errore) viene bannato per al massimo 10 minuti; con quella fase disattivata, sotto l'honeypot oppure con `deny_impostors` impostato su false, nulla verifica la dichiarazione e viene bannato come chiunque altro. Un visitatore già soggetto a un ban temporaneo riceve la pagina di sfida su una trappola, come su qualsiasi pagina: il ban arriva dopo il ban temporaneo. Consenti i tuoi monitor e i tuoi scanner di sicurezza prima di puntarli verso il sito.

## Vedi anche

- [Sonde degli scanner](scanner-probes.md): l'altra fase che banna per un URL che nessun visitatore richiede.
- [Bannare le richieste effettuate per altri siti](cross-site-bans.md).
- [Comandi Artisan](artisan.md): `shieldon:honeypot`.
