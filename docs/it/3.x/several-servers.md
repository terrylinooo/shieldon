# Esecuzione su più server

[Tutta la documentazione](README.md)

Shieldon funziona allo stesso modo su un solo server e su più server
applicativi, VM o container dietro un load balancer, purché condividano
lo stato indicato di seguito. Questa pagina elenca quale stato risiede
dove, cosa deve essere condiviso, cosa si rompe quando non lo è e come
eseguire i worker della coda, lo scheduler e i proxy attendibili tra più
server.

Un server singolo non ha bisogno di nulla di tutto ciò: lì funzionano le
impostazioni predefinite, e `php artisan shieldon:doctor` si limita ad
avvisare (non fallisce mai) riguardo a ciò che si romperebbe una volta
aggiunto un secondo server.

## In breve

Dietro un load balancer, ogni server deve condividere un unico database,
un unico store di cache con lock atomici (`redis`, `memcached`, `database`
o `dynamodb`) per i contatori, la cache delle impostazioni e il lock della
sincronizzazione edge, e la stessa `APP_KEY`. Altrimenti ogni server conta
per conto proprio e un client che distribuisce le sue richieste tra essi
sfugge ai limiti. Esegui i comandi pianificati con `->onOneServer()`.

Le impostazioni, l'ordine della pipeline e i componenti creati nel
pannello vengono memorizzati nella cache in `settings.cache_store` e
aggiornati quando cambiano: con uno store condiviso da ogni server, la
richiesta successiva vede subito la modifica; con una cache per server
(`file`, `array`), o mentre un deploy progressivo esegue ancora il
vecchio codice, un server può rimanere indietro fino a un `settings.cache_ttl`.

## Dove risiede lo stato

| Stato | Dove (Laravel) | Condiviso tramite |
|---|---|---|
| Regole (ban, allow, ban temporanei e relativi tentativi di escalation) | database, `shieldon_rules` | il database |
| Log | database, `shieldon_logs` (scritti da un job in coda) | il database |
| Impostazioni modificate nel pannello, ordine della pipeline e interruttori | database, `shieldon_settings`, in cache in `shieldon.settings.cache_store` | il database; lo store di cache affinché le modifiche raggiungano subito ogni server |
| Componenti creati nel pannello | database, `shieldon_components`, in cache come le impostazioni | il database; lo store di cache |
| Account del pannello, registro di audit, chiavi API, richieste in attesa di approvazione | database, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | il database |
| Logo del pannello, intervalli edge aggiornati | database, `shieldon_files` (gli intervalli in cache come le impostazioni) | il database |
| Stato della sincronizzazione edge (ultima esecuzione, voci presenti) | database, `shieldon_edge_syncs`, `shieldon_edge_entries` | il database |
| Contatori dei filtri (frequenza, cookie, referer, multi-sessione), sonde conteggiate prima di un ban, pool di session-limit, token CAPTCHA usati, limite di errori dello slider, budget di ricerca dei crawler attendibili, throttle degli avvisi | store di cache `shieldon.counters.cache_store` (`CounterStore`) | lo store di cache |
| Risposte DNS per le regole dei crawler attendibili e rDNS | store di cache `shieldon.dns.cache_store` | non serve nulla: una cache per server esegue semplicemente una nuova query |
| Lock della sincronizzazione edge | store di cache `shieldon.edge.lock_store` | lo store di cache |
| Lock attorno alle modifiche alla pipeline e alle richieste di approvazione | store di cache `shieldon.settings.cache_store` | lo store di cache |
| ID di sessione (i filtri multi-sessione e session-limit contano tramite esso) | il cookie di sessione del visitatore, cifrato con `APP_KEY`; i conteggi sono nello store dei contatori | la stessa `APP_KEY` su ogni server (qualsiasi driver di sessione) |
| Token CAPTCHA | il modulo del visitatore, firmato con `APP_KEY` (o `SHIELDON_CAPTCHA_SECRET`) | la stessa chiave su ogni server |
| Copie scalate degli sfondi dello slider | `shieldon.captcha.drivers.slider.cache_path`, sul disco di ciascun server | non serve nulla: ogni server decodifica un'immagine una volta |
| File delle trappole honeypot | `shieldon.honeypot.file`, committato con l'app; le relative rotte nella route cache | il deploy: ogni server riceve lo stesso file ed esegue `route:cache` con esso |

La [pagina System](admin-panel.md) del pannello mostra le prime righe di
questa tabella per l'installazione corrente, sotto "Where data is kept":
lo store di cache dei contatori e delle impostazioni con il relativo
driver, la connessione database e la tabella di regole, log e
impostazioni, oppure la classe associata al posto dello store di
Shieldon, e se ogni server li condivide (`file` è indicato come "one
server only", `array` come "counts nothing"). L'[API REST](api.md) la
restituisce come `storage` in `GET /system`.

I CAPTCHA immagine, proof-of-work e slider non salvano nulla nella
sessione: i loro token sono firmati per l'IP del visitatore e marcati come
usati nello store dei contatori, quindi un token emesso da un server è
accettato da un altro solo quando ogni server ha la stessa `APP_KEY` (o
il `secret` del driver sotto `shieldon.captcha.drivers`) e lo stesso store
dei contatori. Anche il limite di errori dello slider e i relativi token
risiedono nello store dei contatori, quindi funzionano tra i server che
lo condividono. reCAPTCHA e Turnstile vengono verificati presso il
provider.

Disegnare un CAPTCHA costa CPU su ogni pagina di verifica; misurato sul
container di test (PHP 8.4, senza estensione di coverage): circa 1,0 ms
per il CAPTCHA immagine, circa 3,6 ms per lo slider (due immagini, una
pagina di circa 30 KB), nulla per la proof of work, il cui costo ricade
sul browser. Uno sfondo dello slider proprio del sito viene decodificato
una volta per server (un PNG da 12 MP richiede da 95 a 145 ms e 83 MB),
poi una copia scalata viene letta da `slider.cache_path`
(`storage/framework/cache/shieldon`, sul disco di ciascun server).
Consulta [Driver CAPTCHA](captcha.md).

## Cosa deve essere condiviso

- **Un unico database** per ogni server (la connessione predefinita,
  oppure `SHIELDON_DB_CONNECTION`). Esegui le migrazioni una sola volta.
- **Un unico store di cache con lock atomici** per i contatori, la cache
  delle impostazioni e il lock della sincronizzazione edge: `redis`,
  `memcached` o `database` (e `dynamodb`). I
  [lock atomici](https://laravel.com/docs/12.x/cache#atomic-locks) di
  Laravel e `onOneServer()` richiedono che ogni server comunichi con lo
  stesso server di cache centrale. Punta `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` e `shieldon.edge.lock_store` verso di
  esso, oppure lasciali `null` e rendilo lo store predefinito
  (`CACHE_STORE`).
- **La stessa `APP_KEY`** (e `SHIELDON_CAPTCHA_SECRET` quando impostato)
  su ogni server. I filtri di sessione (`MultiSessionFilter`,
  `SessionLimitFilter`) contano in base all'ID di sessione nel cookie del
  visitatore, mai in base al contenuto della sessione, e Laravel mantiene
  un ID valido dal cookie su qualunque server lo decifri, anche quando il
  driver di sessione di quel server non ha dati per esso. Necessitano
  quindi dello store dei contatori condiviso e di un'unica `APP_KEY`, non
  di un driver di sessione condiviso né di sessioni sticky; la tua
  applicazione potrebbe comunque volere un driver di sessione condiviso
  per i propri dati. La stessa chiave decifra anche le credenziali edge
  salvate nel pannello.

## Cosa si rompe quando non è condiviso

- **Contatori nello store `file` (o `array`).** Ogni server conta per
  conto proprio. Un attaccante che distribuisce le richieste su N server
  invia N volte il limite prima che un filtro scatti; un token CAPTCHA già
  usato su un server viene accettato di nuovo su un altro, e ogni server
  consuma il proprio budget di ricerca per i crawler attendibili. `array`
  è peggio: dimentica tutto dopo ogni richiesta, quindi non scatta nulla
  nemmeno su un solo server.
- **Impostazioni nella cache dello store `file`.** Una modifica fatta nel
  pannello viene scritta nella cache del server che l'ha gestita; gli
  altri mantengono le vecchie impostazioni finché la loro voce non scade
  (`shieldon.settings.cache_ttl`, un'ora per impostazione predefinita).
  Imposta `cache_ttl` a 0 per leggere invece la tabella a ogni richiesta,
  oppure condividi lo store. I lock attorno alle modifiche alla pipeline e
  alle richieste di approvazione valgono su un solo server.
- **Il lock edge nello store `file` o `array`.** Due server (oppure, con
  `array`, due processi) possono sincronizzare contemporaneamente. La
  sincronizzazione converge comunque, ma alcuni provider rifiutano
  modifiche concorrenti (Cloudflare consente una sola operazione bulk alla
  volta; AWS WAF e Azure verificano un token di lock).
- **Una `APP_KEY` diversa su ciascun server.** Un server che non riesce
  a decifrare il cookie di sessione avvia una nuova sessione, che il
  filtro multi-sessione conteggia come un'altra sessione e il limite di
  sessione come un altro posto occupato: visitatori reali vengono
  sottoposti a verifica o messi in coda. Un token CAPTCHA firmato su un
  server viene rifiutato su un altro.

`php artisan shieldon:doctor` avvisa per ciascuno degli store sopra
indicati; non può sapere se ogni server ha la stessa `APP_KEY`.

## Worker della coda

Log, notifiche e la sincronizzazione edge dopo un ban sono job in coda.
Esegui i worker su quanti server desideri, tutti sulla stessa connessione
di coda (`redis`, `database`, `sqs`, ...): ogni job viene eseguito una
volta sola, sul worker che lo prende in carico. `SendAlertSummaries` e
`SyncEdgeFirewall` prenotano il proprio lavoro negli store condivisi dei
contatori e dei lock, così due worker non inviano mai lo stesso riepilogo
né sincronizzano contemporaneamente. Sulla connessione `sync` il lavoro
viene eseguito durante la richiesta sul server che l'ha ricevuta.

## Pianificazione

Esegui lo scheduler di Laravel (`php artisan schedule:run` ogni minuto) su
ogni server oppure su uno solo. Con più server, contrassegna i task che
agiscono sul database condiviso o su un provider affinché vengano eseguiti
una volta per cluster.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
richiede che lo store di cache predefinito sia `database`, `memcached`,
`dynamodb` o `redis`, condiviso da ogni server (oppure
`Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` acquisisce anche il lock edge stesso, quindi una
  seconda esecuzione che partisse comunque salta l'operazione (uscita 0);
  `onOneServer()` le impedisce proprio di avviarsi.
- `shieldon:edge-ranges` salva gli intervalli nel database (la tabella
  `shieldon_files`), dove ogni server legge la stessa copia, quindi è
  sufficiente che li aggiorni un solo server. Ogni server vede subito
  l'aggiornamento quando lo store di cache delle impostazioni è
  condiviso, altrimenti alla scadenza della propria copia in cache
  (`cache_ttl`); un worker a lunga esecuzione (Octane) rilegge la cache
  al massimo una volta al minuto. Solo `--path`, che scrive un file per
  PHP puro, è per singolo server: eseguilo su ogni server, oppure metti la
  directory su uno storage condiviso.

## Proxy attendibili dietro un load balancer e un edge

L'indirizzo del client deve sopravvivere a ogni hop:

- **Solo un load balancer.** Configura `TrustProxies` di Laravel con gli
  indirizzi o la sottorete del load balancer; Shieldon legge `Request::ip()`.
- **Un edge (Cloudflare, CloudFront, Google, Azure Front Door) davanti a
  un load balancer.** Imposta `SHIELDON_TRUSTED_PROXY_PRESET` sull'edge
  ed elenca la sottorete del load balancer in
  `shieldon.trusted_proxies.proxies`: Shieldon si fida quindi degli
  intervalli dell'edge e del tuo load balancer, e percorre
  `X-Forwarded-For` da destra oltre entrambi. Consulta
  [Firewall edge](edge-firewalls.md).
- Configura `TrustProxies` anche per il resto dell'applicazione, e rendi
  i server raggiungibili solo attraverso il load balancer, altrimenti un
  client può connettersi direttamente e dichiarare qualsiasi indirizzo
  preferisca negli header.
- Elenca gli indirizzi dei server, del load balancer e del NAT gateway in
  `shieldon.edge.never_block` e nella lista di IP consentiti, così non
  vengono mai inviati all'edge né vietati.

## Senza Laravel

Le stesse regole valgono per un sito in PHP puro:

- Mantieni regole, log, impostazioni e stato della sincronizzazione edge
  in un unico database tramite gli store PDO (`PdoRuleRepository`,
  `PdoLogRepository`, `PdoSettingsRepository`, `PdoEdgeStateRepository`).
- Mantieni i contatori in uno store condiviso da ogni server:
  `PdoCounterStore` sullo stesso database (atomico) oppure
  `SimpleCacheCounterStore` su una cache PSR-16 condivisa come Redis
  (read-then-write, quindi richieste concorrenti possono perdere un
  conteggio). Una cache per server (APCu, file) conta separatamente su
  ciascun server, come visto sopra.
- Assegna a `ImageCaptcha`, `ProofOfWorkCaptcha` o `SliderCaptcha` lo
  stesso segreto su ogni server.
- Esegui `EdgeSync` e `PruneExpired` da cron su un solo server, oppure
  acquisisci un tuo lock attorno a essi.
- `EdgeRanges::load($edge, $directory)` legge file sul disco locale:
  aggiornali su ogni server (`EdgeRanges::write()`), oppure mantieni la
  directory su uno storage condiviso. `EdgeRanges::toArray()` e
  `fromArray()` consentono invece di conservare gli intervalli aggiornati
  in un tuo store.

## Vedi anche

- [Installazione](installation.md).
- [Senza Laravel](without-laravel.md).
