# Installazione

[Tutta la documentazione](README.md)

Questa guida installa Shieldon in un'applicazione Laravel: il pacchetto, le sue tabelle, il middleware, l'indirizzo del client dietro un proxy, il worker delle code, la pulizia pianificata e il primo account del pannello di amministrazione. Termina con le verifiche da eseguire e cosa fare dopo l'aggiornamento di Shieldon. Per un sito senza Laravel, consulta [Senza Laravel](without-laravel.md).

## Requisiti

- PHP 8.2 o successivo.
- Laravel 12 o 13 (Laravel 13 richiede PHP 8.3).
- Un database per le regole, i log e le impostazioni salvate: MySQL, MariaDB, PostgreSQL o SQLite.
- Un cache store condiviso da ogni worker (Redis, Memcached, database; file su un singolo server) per i contatori. Lo store `array` dimentica tutto dopo ogni richiesta, quindi non scatterebbe mai alcun limite.
- L'estensione GD per il CAPTCHA a immagine predefinito e per il puzzle a scorrimento; il CAPTCHA proof-of-work non richiede nulla; Google reCAPTCHA e Cloudflare Turnstile richiedono le rispettive chiavi. Consulta [Driver CAPTCHA](captcha.md).

Opzionali:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) per il [server MCP](mcp.md) utilizzato dagli agenti IA.
- L'estensione openssl per il [firewall edge](edge-firewalls.md) Google Cloud Armor, che effettua l'autenticazione con la chiave di un service account.

## Installare il pacchetto

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` pubblica `config/shieldon.php` e i file compilati del pannello di amministrazione. Mantiene un file di configurazione già pubblicato in precedenza, a meno che non si passi `--force`; i file del pannello vengono sempre aggiornati. Eseguito in un terminale, propone di eseguire le migrazioni e di creare il primo account del pannello.

## Migrazioni

Le migrazioni non vengono pubblicate: `php artisan migrate` le esegue direttamente dal pacchetto, quindi dopo aver aggiornato Shieldon è sufficiente eseguire `php artisan migrate` per aggiungere le nuove tabelle e colonne.

Per modificare una migrazione, pubblicala prima del primo `migrate`:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Ogni migrazione pubblicata viene eseguita al posto di quella del pacchetto. Le copie pubblicate dopo il primo `migrate` hanno nuovi timestamp e proverebbero a creare nuovamente le tabelle. Impostando `shieldon.database.migrations` su `false`, le migrazioni vengono escluse del tutto da `migrate`, per un'applicazione che gestisce le proprie.

Le tabelle sono nominate in `shieldon.database.tables`, e `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) sceglie una connessione diversa da quella predefinita. La migrazione crea le tabelle con i nomi impostati al momento dell'esecuzione: dopo aver cambiato un nome, rinomina la tabella oppure esegui il rollback della migrazione e rilanciala.

> **Esegui la migrazione prima di abilitare il middleware.** Le fasi predefinite leggono la tabella delle regole di Shieldon a ogni richiesta e ogni richiesta necessita delle sue impostazioni. Finché le tabelle non esistono, e ogni volta che il database non è disponibile, le richieste che attraversano il middleware falliscono con un errore anziché passare senza controllo: il firewall applica il principio fail-closed. `php artisan shieldon:doctor` verifica le tabelle, le impostazioni, le fasi, lo store dei contatori, il driver CAPTCHA e il pannello; la [pagina System](admin-panel.md) del pannello esegue gli stessi controlli.

## Proteggere le rotte

Proteggi le tue rotte con il middleware `shieldon`. Per l'intero sito, aggiungilo in coda al gruppo `web` in `bootstrap/app.php`, dopo il middleware di sessione (i filtri di sessione ne hanno bisogno):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

oppure solo su alcune rotte:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Aggiungerlo in coda al gruppo `web` lascia fuori `routes/api.php`, che è ciò di cui hanno bisogno i client API se attivi il [cookie JavaScript](javascript-cookie.md). Due parti di Shieldon vengono eseguite autonomamente al di fuori di questo middleware: le rotte trappola dell'[honeypot](honeypot.md) e il middleware globale `CatchProbes` che consente alla fase delle [sonde degli scanner](scanner-probes.md) di vedere i percorsi a cui nessuna rotta risponde.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) disattiva il firewall senza rimuovere il middleware.

## Dietro un CDN o un load balancer

Dietro un CDN o un load balancer, la connessione arriva dal proxy, non dal visitatore. Finché non viene configurato in Shieldon, ogni visitatore ha l'indirizzo del proxy: tutti condividono lo stesso insieme di contatori, pochi minuti di traffico intenso sfidano tutti e un ban colpisce il proxy, e con esso tutti i visitatori. Configuralo prima di abilitare il middleware:

- **Dietro un edge** (Cloudflare, Amazon CloudFront, il load balancer di Google, Azure Front Door), indicalo in `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon legge quindi l'indirizzo del client dall'header dell'edge, e solo quando la connessione proviene dagli intervalli IP pubblicati dall'edge. Il preset è specifico di Shieldon: per usare `Request::ip()` altrove nella tua applicazione, configura anche `TrustProxies` di Laravel. Consulta [Il vero IP del client dietro un edge](edge-firewalls.md).
- **Dietro un load balancer o un reverse proxy personale**, configura `TrustProxies` di Laravel con i relativi indirizzi; Shieldon legge `Request::ip()`. Se c'è anche un edge davanti, consulta [Esecuzione su più server](several-servers.md).

`php artisan shieldon:doctor` verifica il preset e quanto sono recenti i suoi intervalli IP.

## Eseguire un worker delle code

Le richieste bloccate vengono registrate nei log e le notifiche vengono inviate tramite job in coda, mai mentre il visitatore attende, quindi avvia un worker delle code:

```bash
php artisan queue:work
```

Con la connessione `sync`, il lavoro viene comunque eseguito durante la richiesta. `shieldon.logs.queue` e `shieldon.notifications.queue` scelgono la connessione e la coda (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Durante un attacco si genera un job per ogni richiesta bloccata: assegnagli una coda dedicata se gli altri tuoi job non devono restare in attesa dietro di essi.

## Pianificare la pulizia

Pianifica `shieldon:prune` in `routes/console.php`. Elimina le regole scadute, i log vecchi, le vecchie voci del registro di audit e le vecchie richieste di approvazione:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` è importante quando sono presenti più server; consulta [Esecuzione su più server](several-servers.md).

## Creare il primo account del pannello

Il primo account del pannello è un Owner e solo Artisan può crearlo (`shieldon:install` offre di farlo):

```bash
php artisan shieldon:admin create admin
```

Poi accedi su `/shieldon/login`. Consulta [Account del pannello](panel-accounts.md) per gli altri account, i ruoli e l'autenticazione a due fattori, oppure per consentire l'accesso agli utenti della tua stessa applicazione.

## Verificare la configurazione

```bash
php artisan shieldon:doctor
```

Il doctor controlla le tabelle, le impostazioni, le fasi, lo store dei contatori, il driver CAPTCHA, gli avvisi, i firewall edge e il pannello, e segnala tutto ciò che funziona solo su un singolo server. `--edge` richiede anche a ciascun firewall edge la propria lista. La [pagina System](admin-panel.md) del pannello esegue gli stessi controlli.

## Dopo l'aggiornamento di Shieldon (3.x)

Dopo `composer update`:

1. Esegui `php artisan migrate` per le nuove tabelle e colonne.
2. Ripubblica i file compilati del pannello (il pannello avvisa quando non sono aggiornati):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` fa la stessa cosa.
3. Se usi rotte o configurazione in cache, rigenera la cache (`php artisan optimize`).

Per migrare un sito dalla versione 2.x, consulta [UPGRADE.md](../../../UPGRADE.md).

## Vedi anche

- [Come funziona](how-it-works.md): cosa fa il middleware con ciascuna richiesta.
- [Configurazione](configuration.md): ogni sezione di `config/shieldon.php`.
- [Pannello di amministrazione](admin-panel.md): cosa mostra il pannello.
