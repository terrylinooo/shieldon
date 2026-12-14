# Firewall edge

[Tutta la documentazione](README.md)

Shieldon decide chi viene vietato; un firewall edge (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) può bloccare quei client prima che
raggiungano il server. Questa pagina illustra cosa viene inviato e cosa
non lo viene mai, la configurazione in Laravel e nella pagina Edge
firewalls del pannello, configurazione e limiti di ogni provider, e come
leggere il vero indirizzo del client dietro un edge. Fuori da Laravel,
consulta [Senza Laravel](without-laravel.md); per il design della
sincronizzazione, consulta [EDGE.md](../../3.x/design/EDGE.md).

- [Cosa viene inviato](#cosa-viene-inviato)
- [Cosa non viene mai inviato](#cosa-non-viene-mai-inviato)
- [Come funziona la sincronizzazione](#come-funziona-la-sincronizzazione)
- [Configurazione](#configurazione)
- [La pagina Edge firewalls](#la-pagina-edge-firewalls)
- [Provider](#provider)
- [Il vero IP del client dietro un edge](#il-vero-ip-del-client-dietro-un-edge)

## Cosa viene inviato

- **Ban permanenti e ban manuali**: ogni ban manuale (con o senza
  scadenza), i ban temporanei convertiti in permanenti tramite
  escalation e i ban definitivi richiesti da uno stage (quelli
  dell'[honeypot](honeypot.md) e delle [sonde degli scanner](scanner-probes.md)).
  Un ban con scadenza richiesto da uno stage non viene inviato: farebbe
  ruotare continuamente la lista edge e potrebbe spingere i ban manuali
  oltre il limite massimo.
- **I ban temporanei restano nell'applicazione.** Il firewall sottopone a
  verifica quei visitatori e risolvere il CAPTCHA rimuove il ban, cosa
  che un client bloccato sull'edge non potrebbe mai fare.
- **Prima i ban manuali, poi i più recenti, fino a un limite massimo**
  (`SHIELDON_EDGE_MAX_ENTRIES`, 1.000), così i ban automatici non
  prendono mai il posto di un ban manuale. I ban più vecchi oltre il
  limite restano nel firewall applicativo, che continua a rifiutarli.
  Mantieni il limite entro il massimo consentito dal provider (vedi ogni
  [provider](#provider)).

## Cosa non viene mai inviato

Una voce non viene mai inviata quando condivide qualsiasi indirizzo con:

- un intervallo a uso speciale: privato, loopback, link-local, CGNAT,
  documentazione, benchmarking, multicast e spazio riservato;
- `shieldon.edge.never_block`: indirizzi e intervalli elencati da te, come
  gli indirizzi del server stesso, i suoi load balancer e l'ufficio;
- la lista di indirizzi IP consentiti in vigore (impostazioni e
  configurazione);
- un crawler verificato da `TrustedBotRule` (`edge.skip_trusted_bots`,
  attivo per impostazione predefinita).

## Come funziona la sincronizzazione

Ogni esecuzione legge la lista del provider, la confronta con i ban che
dovrebbero esserci e applica la differenza, così i ban revocati e
scaduti escono dalla lista, mentre un'esecuzione fallita, un disservizio
del provider o una modifica manuale vengono corretti dall'esecuzione
successiva. Shieldon rimuove tutto ciò che non ha inserito lui stesso,
quindi **assegna a Shieldon una lista tutta sua**, bloccata da una regola
WAF. Un provider non raggiungibile non rallenta mai una richiesta: qui
nulla viene eseguito nel percorso della richiesta. Non è necessario
alcun SDK cloud.

## Configurazione

Configura i provider nella pagina [Edge firewalls](#la-pagina-edge-firewalls)
del pannello (attiva un provider, compila i suoi campi, "Test
connection", "Sync now"), oppure indica i provider e le relative
credenziali in `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Le chiavi degli altri provider seguono lo stesso schema
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
e corrispondono uno a uno ai campi elencati sotto [Provider](#provider):
`shieldon.edge.providers.aws.region` è `SHIELDON_EDGE_AWS_REGION`.
`config/shieldon.php` elenca ogni chiave. Un provider che non può essere
inizializzato viene segnalato con la chiave di configurazione responsabile
(`shieldon.edge.providers.cloudflare.list_id`), mentre gli altri
continuano a sincronizzarsi. `never_block` accetta indirizzi e intervalli
CIDR.

Verifica la configurazione, poi guarda cosa cambierebbe una
sincronizzazione:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` dimostra la validità di credenziali e permessi senza modificare
nulla; `doctor` verifica inoltre che ogni provider elencato possa essere
inizializzato, le esclusioni, il limite massimo, il dry run, la coda e
l'ultima esecuzione.

Pianifica poi la sincronizzazione, una volta per tutti i tuoi server:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` richiede uno store di cache predefinito condiviso da ogni
server; consulta [Esecuzione su più server](several-servers.md).

### Il comando di sincronizzazione e la sincronizzazione in coda

- `php artisan shieldon:edge-sync [--dry-run]` riallinea ogni provider
  elencato, stampa una riga per provider (`+added -removed`, mantenuti,
  esclusi, oltre il limite; `-v` elenca le modifiche) ed esce con 1 se
  uno è fallito.
- Con `edge.sync_on_change` (attivo per impostazione predefinita), un
  ban permanente, la revoca di un ban permanente, una regola allow, una
  modifica alla allow list nelle impostazioni (`rules.ip.allow`),
  un'escalation o una pulizia che ha rimosso regole accoda una
  sincronizzazione dopo `edge.delay` secondi (10); una raffica di ban
  accoda un solo job. Il job non viene mai ritentato: la pianificazione
  converge comunque. Una coda non funzionante viene segnalata all'exception
  handler e non fa mai fallire la richiesta che ha generato il ban. Esegui
  un worker della coda: sulla connessione `sync` la richiesta che genera
  il ban attende il provider.
- Il comando e il job acquisiscono un unico lock di cache
  (`edge.lock_store`, 30 minuti), così non vengono mai eseguiti
  contemporaneamente (su più server, solo quando `lock_store` è uno store
  condiviso: redis, memcached, database o dynamodb; `shieldon:doctor`
  avvisa riguardo a file e array). Un lock occupato fa sì che il comando
  salti l'esecuzione (uscita 0) e il job ne accodi una nuova dopo 30
  secondi (a meno che nel frattempo un ban non ne abbia accodata una).
- `edge.dry_run` fa sì che ogni esecuzione riporti soltanto ciò che
  cambierebbe, esattamente come `--dry-run`.
- Le chiamate ai provider passano attraverso il client HTTP di Laravel
  (quindi `Http::fake()` funziona nei test), senza seguire i redirect,
  entro `edge.timeout` secondi (10).
- Ogni esecuzione viene registrata (`shieldon_edge_syncs`,
  `shieldon_edge_entries`; un dry run no). La dashboard del pannello mostra
  l'ultima esecuzione di ciascun provider, e ogni ban permanente nella
  pagina Rules indica se è presente sull'edge, parzialmente, in attesa
  della prossima sincronizzazione, oppure tenuto fuori e perché
  (un'esclusione o un provider che non può contenerlo, come un ban IPv6
  senza un set IPv6 su AWS). `GET {panel.path}/api/edge` restituisce le
  stesse informazioni.

## La pagina Edge firewalls

![La pagina Edge firewalls: schede per Overview e per ogni provider, la tabella Sync status che mostra Cloudflare e AWS sincronizzati con i link ai relativi indirizzi gestiti e la tabella Edge network ranges.](../../images/panel-edge.png)

La pagina **Edge firewalls** del pannello (`edge:view` per vederla,
`settings:update` per salvare) configura le stesse chiavi senza deploy:
l'interruttore di ciascun provider (`edge.drivers`), `dry_run`,
`sync_on_change`, `skip_trusted_bots`, `max_entries`, `never_block` e
ogni campo di ciascun provider (`edge.providers.<provider>.<field>`).
`delay`, `timeout`, `lock_store` e `queue` vengono letti solo dalla
configurazione. Valgono le stesse regole della pagina Settings:

- Un valore salvato lì sostituisce quello in `config/shieldon.php` e
  `.env` dalla sincronizzazione successiva, senza deploy; "Use config
  value" lo dimentica e ripristina quello della configurazione. Ogni
  campo indica da dove proviene il suo valore. Con `sync_on_change`, la
  modifica stessa accoda una sincronizzazione.
- L'attivazione di un provider viene rifiutata se non può essere
  inizializzato (un campo mancante o malformato), mostrando il messaggio
  accanto al campo.
- Le credenziali (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) sono
  in sola scrittura: memorizzate solo cifrate con `APP_KEY`, mai rinviate
  al browser, mai registrate nei log e mai incluse in un messaggio.
  Vedere se una credenziale è impostata e da dove proviene richiede
  `edge_credentials:view`; modificarla richiede `edge_credentials:update`
  e una [conferma della password](panel-accounts.md) recente. La pagina
  offre Enter or Replace, Clear (nessuna credenziale, anche se `.env` ne
  ha una) e Use config value. La chiave Google deve essere il JSON stesso
  (incollato o caricato dal file); un percorso al file della chiave viene
  letto solo da `config/shieldon.php`, così il pannello non può indurre il
  server a leggere file.
- Dopo la rotazione di `APP_KEY`, le credenziali memorizzate non possono
  essere decifrate a meno che la vecchia chiave non sia elencata in
  `APP_PREVIOUS_KEYS`: quei provider segnalano "stored encrypted with
  another key" e `shieldon:doctor` indica le impostazioni da reinserire.
- **Test connection** (`edge:test`, 10 al minuto) costruisce il provider
  dalle impostazioni salvate, che sia attivo o meno, e ne legge la lista:
  il numero di voci presenti oppure il messaggio sicuro del provider.
  **Sync now** (`edge:sync`, 6 al minuto) accoda subito una
  sincronizzazione, come fa un ban, quindi valgono `dry_run` e il lock;
  sulla connessione `sync` viene eseguita prima che la pagina riceva
  risposta.
- Il preset dei proxy attendibili (`shieldon.trusted_proxies.preset`) è
  mostrato in sola lettura: viene letto una volta per processo, e un edge
  errato attribuirebbe a ogni visitatore l'indirizzo dell'edge stesso.

Ogni modifica effettuata nella pagina viene registrata nel
[registro di audit](admin-panel.md).

### Cosa contiene ogni provider

![Gli indirizzi bloccati da Cloudflare: l'ora della sincronizzazione a cui la lista si riferisce, un modulo per vietare e inviare un indirizzo, e le voci gestite contrassegnate come rimosse alla prossima sincronizzazione con link alla pagina Rules, oltre alle schede per i ban in attesa e tenuti fuori.](../../images/panel-edge-blocklist.png)

"View addresses" nello stato di sincronizzazione elenca, per ogni
provider attivo, cosa conteneva dopo l'ultima sincronizzazione. Viene
letto dalla sincronizzazione registrata, cercato e impaginato sul
server, mai dal provider, così un provider con decine di migliaia di voci
non viene mai inviato tutto in una volta. Le voci sono elencate in
ordine testuale del loro indirizzo (fisso, così le pagine sono stabili,
ma IPv4 e IPv6 si intercalano); la ricerca corrisponde a una parte di
un indirizzo, e un indirizzo completo viene prima normalizzato in forma
canonica (`2001:0DB8::1` trova `2001:db8::1/128`). Tre schede:

- **Held**: le voci che il provider conteneva dopo la sincronizzazione il
  cui orario è mostrato dalla pagina, ciascuna con il ban permanente che
  rappresenta (motivo, data di inizio, link nella pagina Rules) e cosa ne
  farà la prossima sincronizzazione: mantenuta oppure "Removed at next
  sync" con il motivo (non è più un ban permanente, un'esclusione come
  `never_block`, oppure oltre il limite).
- **Waiting**: ban permanenti che il provider non contiene ancora.
- **Kept off**: ban permanenti che la prossima sincronizzazione lascia
  fuori, con l'esclusione.

I tuoi ban permanenti restano l'unica fonte di ciò che viene inviato,
quindi le modifiche fatte lì modificano direttamente i ban permanenti:

- **Add address** (`edge:create`) vieta un indirizzo in modo definitivo,
  come fa la pagina Rules. Le regole contengono singoli indirizzi, quindi
  un intervallo viene rifiutato (tieni fuori dall'edge un intervallo con
  `never_block`); un indirizzo che ha già una regola risponde 409, da
  modificare nella pagina Rules.
- **Remove** (`edge:delete`), per una voce o una selezione fino a 100,
  chiede prima come procedere: revocare il ban (e i conteggi dei filtri
  ripartono da zero, come nella pagina Rules), oppure mantenere il ban sul
  sito e aggiungere gli indirizzi a `never_block`. L'impostazione a
  runtime contiene poi la lista in vigore, inclusa quella della
  configurazione, quindi una modifica successiva a `never_block` in
  `config/shieldon.php` si applica solo dopo "Use config value"; la
  finestra di dialogo lo segnala.

Entrambe le operazioni vengono salvate nel database, annunciate dai
consueti eventi (`IpBanned`, `IpUnbanned`, `SettingsUpdated`), registrate
nel registro di audit e accodano una sincronizzazione quando
`sync_on_change` è attivo; finché non viene eseguita, la voce appare
come in attesa o "Removed at next sync". Queste modifiche sono limitate
a 30 al minuto.

### Intervalli di rete edge

La scheda **Edge network ranges** mostra gli intervalli di cui si fida
ciascun [preset di proxy attendibili](#il-vero-ip-del-client-dietro-un-edge),
così come li legge ogni server (la copia nel database oppure gli
intervalli forniti con Shieldon): se è il preset in uso, da dove
provengono (inclusi nel pacchetto, aggiornati in una certa data oppure
modificati da un amministratore in una certa data, con l'URL di origine),
quanti intervalli IPv4 e IPv6 contiene e perché una copia memorizzata non
può essere usata, nel caso non possa esserlo. La lista di ogni edge può
essere cercata e impaginata, verifica se un indirizzo vi rientra e
modifica quella copia nel database:

- **Add ranges** (`edge:create`): oltre alla larghezza cui è vincolata
  la lista di un provider (niente `0.0.0.0/0`, nulla di più ampio di ciò
  che ha l'edge), viene rifiutato qualsiasi intervallo privato, loopback,
  di documentazione o a uso speciale, poiché nessun edge si connette da
  uno di essi e fidarsene permetterebbe a chiunque di dichiarare il
  proprio IP client. Un tuo load balancer va inserito in
  `shieldon.trusted_proxies.proxies`.
- **Remove** (`edge:delete`) chiede prima conferma e almeno un intervallo
  deve rimanere.
- **Refresh** (`edge:update`, 6 al minuto) scarica la lista pubblicata
  da Cloudflare o AWS (il file di Azure cambia indirizzo ogni settimana:
  usa `shieldon:edge-ranges azure --file`; Google non ne pubblica alcuna).
- **Reset** (`edge:update`) elimina la copia, così tornano ad applicarsi
  gli intervalli inclusi; è offerto ogni volta che una copia è salvata,
  compresa una copia non leggibile, così una copia corrotta può essere
  ripulita dal pannello.

Ogni modifica viene apportata agli intervalli in vigore e salvata per
intero, contrassegnata con la sua data. Un aggiornamento sostituisce la
lista con quella del provider, modifiche incluse, e la pagina lo indica.
Ogni modifica viene scritta nel database e nello store di cache delle
impostazioni, quindi ogni server la usa entro un minuto, senza deploy.
Aggiunte, rimozioni e ripristini sono limitati a 30 al minuto.

## Provider

I nomi dei provider sono `cloudflare`, `aws`, `google` (o `gcp`) e
`azure`. Ciascuna sezione indica la configurazione con i privilegi
minimi, i campi e i limiti entro cui mantenere `max_entries`. Il modo in
cui ciascun driver dialoga con l'API del proprio provider è descritto in
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Una **IP list** a livello di account, utilizzata da una **WAF custom rule**
su ogni zona che deve bloccare i client.

1. Crea una custom list di tipo IP nell'account (Manage Account >
   Configurations > Lists), per esempio `shieldon_bans`. Non usarla per
   nient'altro: la sincronizzazione rimuove tutto ciò che non vi ha
   inserito.
2. Aggiungi una WAF custom rule alla zona, espressione
   `ip.src in $shieldon_bans`, azione Block
   ([uso delle liste nelle espressioni](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Crea un token API con il solo permesso **Account Filter Lists Edit**
   per quell'account
   ([permessi degli endpoint items](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Configura `cloudflare_api_token`, `cloudflare_account_id` e
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; 32 caratteri
   esadecimali ciascuno per gli ID; l'ID della lista si trova nell'URL
   della lista nella dashboard oppure tramite
   `GET /accounts/{account_id}/rules/lists`).

Limiti ([custom lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[disponibilità](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Una IP list accetta indirizzi e intervalli IPv4 da /8 a /32 e
  indirizzi e intervalli IPv6 da /12 a /128; quelli più ampi vengono
  rifiutati.
- Voci complessive tra tutte le custom list: 10.000 su Free, Pro e
  Business, 500.000 su Enterprise; una sola custom list su Free. Imposta
  `max_entries` al di sotto del limite del tuo piano meno quanto occupano
  le altre liste.
- Al massimo 1.000.000 di modifiche di voci e al massimo 30.000 richieste
  API che modificano voci in 12 ore. Ogni batch corrisponde a una
  richiesta, quindi mantieni grande la dimensione del batch: con il
  valore predefinito di 1000 e un'esecuzione ogni cinque minuti nessuno
  dei due limiti è vicino, ma un batch di dimensione 1 potrebbe
  raggiungere il limite di richieste.
- Cloudflare non documenta alcun massimo di voci per richiesta; la
  dimensione del batch (1000 per impostazione predefinita, al massimo
  10.000) è una scelta del driver stesso.

### AWS WAF

Due **IP set**, uno `IPV4` e uno `IPV6` (un IP set contiene una sola
versione di indirizzo), ciascuno richiamato da una IP set reference
statement in una regola Block della web ACL. Un solo driver gestisce
entrambi, quindi nessun ban viene segnalato come non supportato; forniscigli
un solo set e i ban dell'altra versione verranno esclusi come
`unsupported`.

1. Crea gli IP set nella Region della web ACL (per CloudFront, scope
   `CLOUDFRONT` in `us-east-1`), per esempio `shieldon-v4` (IPv4) e
   `shieldon-v6` (IPv6), vuoti. Non usarli per nient'altro.
2. Aggiungi una regola alla web ACL: corrispondenza "IP set" su ciascun
   set, azione Block (oppure una sola regola con una condizione OR su
   entrambi).
3. Crea un'identità IAM per la sincronizzazione con questa sola policy (i
   due ARN si trovano nella pagina di ciascun IP set):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Con `aws_scope` `CLOUDFRONT` i set sono globali, quindi i loro ARN
   sono `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([azioni, risorse e chiavi di condizione per AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Configura `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` con `aws_ipv4_set_id`, `aws_ipv6_set_name` con
   `aws_ipv6_set_id` e `aws_scope` (`REGIONAL`, predefinito, oppure
   `CLOUDFRONT`) (`SHIELDON_EDGE_AWS_*`). Con credenziali temporanee,
   imposta anche `aws_session_token`; tali credenziali scadono, quindi
   ciò che esegue la sincronizzazione deve aggiornarle.

Sono supportate le Region commerciali e GovCloud (`us-gov-*`)
([endpoint AWS WAF](https://docs.aws.amazon.com/general/latest/gr/waf.html));
Cina (`cn-*`) e Region isolate (`*-iso*-*`) vengono rifiutate come
errore di impostazione di `aws_region`. Gli indirizzi escono in notazione
CIDR (`192.0.2.44/32`); è accettato qualsiasi intervallo tranne `/0`.

Limiti ([quote AWS WAF](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10.000 indirizzi in notazione CIDR per IP set (fisso; il driver rifiuta
di scriverne di più, quindi mantieni `max_entries` entro 10.000 per
versione); 100 IP set per account e Region per impostazione predefinita;
una chiamata al secondo a un'azione Update e cinque al secondo a un'azione
Get, per account e Region, entro cui la dimensione del batch di 10.000
(valore predefinito e massimo) mantiene ampiamente ogni esecuzione.

### Google Cloud Armor

Una regola di policy di sicurezza Cloud Armor contiene solo dieci
intervalli ([quote](https://docs.cloud.google.com/armor/quotas)), quindi
i ban vengono inviati ad **address group** di Network Security
richiamati da un'unica regola deny. Un gruppo è IPv4 o IPv6, fissato alla
creazione così come la sua capacità
([panoramica](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
quindi il driver ne gestisce due, uno per versione (uno dei due può
essere omesso). Gli address group richiedono **Cloud Armor Enterprise** e
funzionano solo con policy di sicurezza di backend globali. Il driver
esegue l'autenticazione con la chiave del service account, che richiede
l'estensione `openssl` di PHP.

Configurazione ([configurare gli address group](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Abilita la Network Security API (`networksecurity.googleapis.com`).
2. Crea i gruppi, ad esempio:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Aggiungi una regola deny alla policy di sicurezza di backend, con
   espressione
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Crea un service account e una relativa chiave JSON, e assegnagli sul
   progetto un ruolo personalizzato con i soli permessi
   `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` e
   `networksecurity.operations.get` (i permessi indicati dai riferimenti
   di [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   e [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems),
   oltre alla lettura delle operazioni avviate). Funziona anche il ruolo
   predefinito Compute Network Admin, ma concede molto di più.
5. Configura `google_credentials` (la chiave JSON stessa, oppure il
   percorso del file che la contiene, leggibile solo dalla
   sincronizzazione), `google_ipv4_group` e/o `google_ipv6_group`, e
   facoltativamente `google_project_id` (per impostazione predefinita il
   `project_id` della chiave) e `google_location` (`global`)
   (`SHIELDON_EDGE_GOOGLE_*`).

Limiti ([quote](https://docs.cloud.google.com/armor/quotas)): un gruppo
contiene fino alla capacità impostata alla creazione, al massimo 150.000
intervalli IPv4 o 50.000 intervalli IPv6; una chiamata modifica al massimo
50.000 intervalli IPv4 o 20.000 IPv6, quindi la dimensione del batch
(1000 per impostazione predefinita) è al massimo 20.000. La capacità di
tutti i gruppi con ambito di progetto conta anche rispetto a una quota
per progetto e per organizzazione, in cui un intervallo IPv6 vale tre
volte. Mantieni `max_entries` entro la capacità dei gruppi; oltre tale
limite Google rifiuta la modifica e il risultato lo segnala.

### Azure WAF

Regole personalizzate con una condizione `IPMatch` in una policy WAF di
**Front Door** o **Application Gateway**. Il driver possiede le regole
chiamate `{prefix}1`, `{prefix}2`, ... (`ShieldonBans1`, ... per
impostazione predefinita) con le priorità a partire da
`azure_first_priority` in su (da 90 a 99 per impostazione predefinita),
e lascia invariata ogni altra regola e impostazione letta dalla policy.
Una regola contiene al massimo 600 intervalli, quindi i ban vengono
suddivisi su tante regole quante ne servono, fino a `azure_max_rules`
(10 per impostazione predefinita).

1. Crea (o scegli) la policy WAF associata all'endpoint Front Door o
   all'Application Gateway. Mantieni libere le priorità da
   `azure_first_priority` a `azure_first_priority + azure_max_rules - 1`:
   la sincronizzazione rifiuta di essere eseguita finché un'altra regola
   ne occupa una.
2. Registra un'app in Entra ID, crea un client secret per essa e assegna
   al suo service principal, sulla sola policy, un ruolo personalizzato
   con:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     e `/write`;
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     e `/write`
   ([permessi di rete](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Configura `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, predefinito, oppure
   `application_gateway`), e facoltativamente `azure_rule_prefix`,
   `azure_first_priority`, `azure_max_rules`, `azure_values_per_rule`,
   `azure_match_variable` e `azure_ipv6` (vedi sotto)
   (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php` elenca quelli letti
   da `.env`).

L'indirizzo confrontato da una regola:

- Front Door dispone di `SocketAddr`, l'indirizzo che si è connesso a
  Front Door, e `RemoteAddr`, l'indirizzo originale del client, di
  solito ricavato da `X-Forwarded-For`, che il client può scrivere
  ([regole di restrizione IP](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` è il peer TCP, che Front Door inoltra come
  `X-Azure-SocketIP` e accoda come voce più a destra in
  `X-Forwarded-For`; `RemoteAddr` corrisponde a `X-Azure-ClientIP`, che
  secondo Microsoft "can be arbitrarily overwritten by a user"
  ([header HTTP di Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  Il driver usa `SocketAddr` per impostazione predefinita, un valore che
  un client vietato non può modificare. `azure_match_variable` deve
  coincidere con l'header da cui Shieldon legge l'IP del client: con
  `SocketAddr`, leggi `X-Azure-SocketIP` (o la voce più a destra di
  `X-Forwarded-For`), mai `X-Azure-ClientIP`, altrimenti Shieldon vieta
  un indirizzo scritto dal client e la regola edge ne confronta un altro
  (un `X-Forwarded-For` falsificato potrebbe persino far bloccare
  l'indirizzo di qualcun altro). Il preset di proxy attendibili `azure`
  legge `X-Azure-SocketIP`. Imposta `RemoteAddr` solo quando davanti a
  Front Door si trova un proxy attendibile e Shieldon legge l'indirizzo
  inoltrato da quest'ultimo.
- Le regole di Application Gateway confrontano `RemoteAddr`, l'indirizzo
  della connessione, e il suo `IPMatch` accetta solo IPv4
  ([regole personalizzate](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  i ban IPv6 vengono esclusi come `unsupported`.
- La documentazione di riferimento di Front Door non indica se `IPMatch`
  accetti IPv6, quindi i ban IPv6 vengono esclusi anche lì a meno che
  non sia impostato `azure_ipv6`; provalo sulla tua policy prima di
  impostarlo, poiché una scrittura rifiutata ferma anche i ban IPv4.

Limiti ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 regole personalizzate per policy su entrambi, condivise con le tue
regole; 600 intervalli IP per regola personalizzata (Front Door classic) o
per condizione di corrispondenza (Front Door Standard e Premium); 540
intervalli IP per condizione di corrispondenza su Application Gateway,
600 con CRS 3.2 o DRS. `azure_values_per_rule` è 600 su Front Door e 540
su Application Gateway per impostazione predefinita (al massimo 600), e
le priorità di Application Gateway vanno da 1 a 100. Il driver rifiuta
di scrivere più di `azure_max_rules × azure_values_per_rule` voci
(6.000 o 5.400 per impostazione predefinita); mantieni `max_entries` al
di sotto di questo valore.

## Il vero IP del client dietro un edge

Dietro un edge, la connessione proviene dall'edge stesso: ogni ban
cadrebbe sull'indirizzo dell'edge. Imposta `SHIELDON_TRUSTED_PROXY_PRESET`
(`shieldon.trusted_proxies.preset`) sull'edge utilizzato e Shieldon
leggerà il client dall'header dell'edge solo quando la connessione
proviene dagli intervalli pubblicati dall'edge (o dai proxy elencati in
`shieldon.trusted_proxies.proxies`), scorrendo `X-Forwarded-For` da
destra. Un preset alla volta: gli edge inviano header diversi.

| Preset | Header | Intervalli attendibili | Fonti |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Gli intervalli IP di Cloudflare | [HTTP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | I server di CloudFront rivolti all'origine (`CLOUDFRONT_ORIGIN_FACING`) | [Custom origin behaviour](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [sintassi ip-ranges.json](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (o `gcp`) | `X-Forwarded-For`, meno l'indirizzo del load balancer stesso | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | Il service tag `AzureFrontDoor.Backend` | [Front Door headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [origin security](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [download service tags](https://www.microsoft.com/download/details.aspx?id=56519) |

- Il load balancer di Google accoda `client, load-balancer` a
  `X-Forwarded-For`, quindi il preset salta una voce dopo ogni hop
  proveniente dagli intervalli di Google, e solo in quel caso; un tuo
  reverse proxy davanti a PHP non sposta il client.
- `X-Azure-SocketIP` è l'indirizzo confrontato dalle regole `SocketAddr`
  di Front Door; `X-Azure-ClientIP`, scrivibile dal client, non viene
  mai letto.
- Un AWS Application Load Balancer non dispone di intervalli pubblicati:
  aggiungi le sue sottoreti a `proxies`. Dietro CloudFront e un ALB, il
  preset si fida di entrambi.
- Gli intervalli sono inclusi in Shieldon con la relativa data di
  pubblicazione. `php artisan shieldon:edge-ranges [preset]` scarica le
  liste di Cloudflare e AWS (oppure legge il file dei service tag di
  Azure con `--file`, poiché Microsoft lo pubblica dietro una pagina di
  download) e le salva nel database (una riga della tabella
  `shieldon_files`), che prevale poi sui dati inclusi. Ogni server legge
  quell'unica copia, quindi eseguilo su un solo server, settimanalmente.
  Una richiesta legge la copia dallo store di cache delle impostazioni
  (dalla tabella in caso di miss, poi una volta ogni `cache_ttl`), e un
  aggiornamento la scrive subito in cache; un worker a lunga esecuzione
  la mantiene in memoria per un minuto. Nulla viene scaricato durante
  una richiesta. Google documenta i propri intervalli solo in testo,
  quindi cambiano con una nuova release di Shieldon.
- `shieldon:doctor` avvisa quando gli intervalli in uso hanno più di 90
  giorni oppure la copia salvata non può essere letta o usata. Il
  pannello mostra la stessa copia e la modifica
  ([Intervalli di rete edge](#intervalli-di-rete-edge)); un aggiornamento
  successivo sostituisce tali modifiche.

Questo riguarda solo il `Visitor` di Shieldon. `TrustProxies` e
`Request::ip()` di Laravel non vengono toccati, quindi configurali anche
per il resto dell'applicazione (per Cloudflare, fidati dei suoi
intervalli e leggi `CF-Connecting-IP`, oppure usa un pacchetto che lo
faccia). Con un load balancer tra l'edge e PHP, consulta
[Esecuzione su più server](several-servers.md).

## Vedi anche

- [fail2ban](fail2ban.md): blocco su un singolo server raggiunto
  direttamente, senza un edge.
- [EDGE.md](../../3.x/design/EDGE.md): il design della sincronizzazione,
  per chi contribuisce.
- [Comandi Artisan](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
