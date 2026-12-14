# Senza Laravel

[Tutta la documentazione](README.md)

`Shieldon\Core` richiede soltanto PHP e le interfacce PSR, quindi Shieldon funziona anche in WordPress o in qualsiasi altra applicazione PHP. Costruisci manualmente le fasi, gli archivi e il `Firewall`, poi agisci in base al verdetto. Questa pagina mostra un front controller in PHP puro, poi aggiunge l'honeypot, le sonde degli scanner, gli avvisi di blocco, la sincronizzazione con i firewall edge e il rilevamento dell'IP reale del client dietro una rete edge, concludendo con le note per WordPress.

- [Un front controller](#un-front-controller)
- [Honeypot](#honeypot)
- [Sonde degli scanner](#sonde-degli-scanner)
- [Avvisi](#avvisi)
- [Firewall edge](#firewall-edge)
- [WordPress](#wordpress)

## Un front controller

Un front controller in PHP puro con gli archivi su SQLite:

```php
use Shieldon\Core\Enums\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Firewall;
use Shieldon\Core\Http\VisitorFactory;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;

require __DIR__.'/vendor/autoload.php';

$config = require __DIR__.'/../app-config.php'; // your own settings, outside the web root

$db = new Database(new PDO('sqlite:/var/lib/myapp/shieldon.sqlite'));
// Once, when installing, and again after an upgrade (it adds what is missing): (new PdoSchema($db))->create();

$clock = new SystemClock;
$rules = new PdoRuleRepository($db, $clock);
$counters = new PdoCounterStore($db, $clock);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']), // e.g. ['127.0.0.1', '203.0.113.7']
    new RuleListRule($rules, $clock),
    new UserAgentRule(deny: ['Ahrefs', 'MJ12bot']),
    new FrequencyFilter($counters, $clock, perSecond: 5, perMinute: 60),
]);

$firewall = new Firewall($pipeline, temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600));

session_start();
// List your load balancer or CDN here, or the client IP is REMOTE_ADDR.
$visitor = (new VisitorFactory(trustedProxies: []))->fromGlobals();
$verdict = $firewall->inspect($visitor);

if ($verdict->action === Action::Challenge) {
    // A random secret of at least 16 bytes. Or ProofOfWorkCaptcha or
    // SliderCaptcha, with the same arguments. A driver that implements
    // HasStyles (the slider) needs $captcha->styles() in a <style> in
    // the page's <head>, with the CSP nonce if there is one.
    $captcha = new ImageCaptcha($config['captcha_secret'], $counters, $clock);
    $retry = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shieldon_challenge']);

    if ($retry) {
        $outcome = (new ResolveChallenge($rules, $pipeline))($visitor, $captcha, $_POST);

        if ($outcome === ChallengeOutcome::Passed) {
            header('Location: '.$_SERVER['REQUEST_URI'], true, 303);
            exit;
        }
    }

    http_response_code(403);
    echo '<form method="post"><input type="hidden" name="shieldon_challenge" value="1">',
        // Also: the CSP nonce, and texts by driver ("image.label",
        // "pow.working", "noscript"; see FormOptions) instead of English.
        $captcha->form($visitor, new FormOptions('en', retry: $retry)),
        '<button>Continue</button></form>';
    exit;
}

if (! $verdict->isAllowed()) {
    $retryAfter = $verdict->visibleContext()['retry_after'] ?? null;

    if ($retryAfter !== null) {
        header('Retry-After: '.$retryAfter);
    }

    http_response_code($verdict->action === Action::Queue ? 503 : 403);
    exit('Access denied.');
}

// ... your application
```

### Note

- Gli archivi PDO funzionano con MySQL, MariaDB, PostgreSQL e SQLite; la connessione deve lanciare eccezioni in caso di errore (il comportamento predefinito da PHP 8). Il prefisso delle tabelle è il secondo argomento di `Database` (`shieldon_` per impostazione predefinita).
- Con una cache PSR-16, usa invece `SimpleCacheCounterStore` per i contatori. `VisitorFactory::fromServerRequest()` costruisce il visitatore a partire da una richiesta PSR-7 e `Psr18FormPoster` permette a reCAPTCHA e Turnstile di effettuare la verifica tramite qualsiasi client PSR-18.
- Passa un event dispatcher PSR-14 a `Firewall` e alle azioni per registrare i visitatori bloccati o inviare avvisi (vedi [Avvisi](#avvisi)). `Shieldon\Core\Dispatch\EventDispatcher` ne fornisce uno minimale se la tua piattaforma non ne ha uno. Gli archivi in `Shieldon\Core\Storage` includono `PdoLogRepository` per i log.
- Pianifica `PruneExpired` (regole scadute e vecchi log) e `PdoCounterStore::prune()` (contatori scaduti) anziché eseguirli durante le richieste, su un solo server.
- Su più server, condividi il database e l'archivio dei contatori; vedi [Esecuzione su più server](several-servers.md).
- Verifica sempre un verdetto con `$verdict->isAllowed()`; vedi [Estensione](extending.md) per il motivo.
- Con il filtro cookie JavaScript, stampa `$cookieFilter->script($nonce)` nell'`<head>` delle tue pagine; vedi [Il cookie JavaScript](javascript-cookie.md).

## Honeypot

Genera il file delle trappole una volta sola con `TrapGenerator` e salvalo con `TrapFile`, inserisci `HoneypotRule` nella pipeline sotto la regola IP e le regole memorizzate, e passa al `Firewall` un'istanza di `RequestedBans` per salvare i blocchi richiesti dalla fase (un argomento nominato: è l'ultimo). Il tuo router deve inviare il percorso di ogni trappola al firewall (con qualsiasi metodo HTTP), e la tua build deve inserire i percorsi negli script (`TrapFile::load()?->traps`, una lista di oggetti `Trap` il cui campo `path` è l'URL; `null` quando il file manca o non è utilizzabile):

```php
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Rules\RequestedBans;

$traps = new TrapFile(__DIR__.'/../shieldon-honeypot.json');
// Once: $traps->write((new TrapGenerator)->generate(12)); // the default keywords

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // null bans for good. No crawler is spared: pass crawlers (TrustedBot::defaults())
    // only with a TrustedBotRule above that denies impostors.
    new HoneypotRule($traps, banSeconds: 86400),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600),
    requestedBans: new RequestedBans($rules, $clock),
);
```

Qualsiasi tua fase può chiedere un blocco allo stesso modo: restituisci `Verdict::deny($reason, ban: BanRequest::for(3600))` (o `BanRequest::forGood()`) e descrivila con `bans: true` affinché il controllo dell'ordine segnali un avviso quando viene eseguita prima di una fase che lascia passare i visitatori. `BanRequest::for(3600)->waitingFor(3, 600)` attende la terza richiesta di questo tipo dallo stesso indirizzo entro 600 secondi; `RequestedBans` le conteggia nell'archivio dei contatori che gli passi e applica il blocco già alla prima se non ne passi uno.

## Sonde degli scanner

`DefaultCatalogue::groups()` restituisce il catalogo incluso escludendo i gruppi disattivati per impostazione predefinita (`php_files`); passa i nomi da escludere al suo posto, oppure aggiungi i tuoi gruppi. `ProbeRule` verifica solo le richieste che lo raggiungono, quindi esegui il firewall su ogni richiesta o almeno su quelle a cui il router risponde con un 404. Passa un `AppRoutes` (un solo metodo: la route che risponde al percorso del visitatore, oppure `null`) per far sì che le tue route prevalgano sui pattern; `StaticAppRoutes` accetta un elenco di percorsi scritti come pattern. Tieni lì i percorsi propri dell'applicazione e usa `exceptions` del catalogo per gli altri (una pagina servita dal web server, un vecchio link mantenuto attivo); in entrambi i casi la richiesta passa:

```php
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\StaticAppRoutes;
use Shieldon\Core\Rules\RequestedBans;

$probes = new ProbeCatalogue(
    // The groups in the order they are tried, your own patterns first.
    ['custom' => ['/old-admin/'], ...DefaultCatalogue::groups([DefaultCatalogue::PHP_FILES, 'devices'])],
    exceptions: ['/blog/wp-content/'],
);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // A ban of a day at the third probe within 10 minutes; banCrossSite: true
    // also bans what a browser requested for another site.
    new ProbeRule($probes, banSeconds: 86400, banAfter: 3, banWindow: 600, routes: new StaticAppRoutes(['/info.php', '/admin/'])),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    // The counter store counts the probes before the ban, an IPv6 client by its /64.
    requestedBans: new RequestedBans($rules, $clock, $counters, ipv6Prefix: 64),
);
```

## Avvisi

Core invia gli avvisi di blocco a un webhook Slack o Discord e a una chat Telegram tramite qualsiasi client HTTP PSR-18, ad esempio `composer require guzzlehttp/guzzle` (Guzzle include anche le factory PSR-17) oppure `symfony/http-client` con `nyholm/psr7`. Collegalo agli eventi del firewall:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Dispatch\EventDispatcher;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\VisitorBlocked;

// A short timeout: the request that caused the ban waits for the channels.
// No redirects: a webhook never redirects, and following one would post
// the alert to another host.
$factory = new HttpFactory;
$poster = new Psr18WebhookPoster(new Client(['timeout' => 3, 'allow_redirects' => false]), $factory, $factory);

// Only the channels you configured: an empty or missing setting leaves its
// channel out. A malformed one (a token with a typo) costs its own channel,
// logged, not the request. Telegram needs both its token and the chat id.
$channels = AlertChannels::fromSettings($poster, [
    'slack_webhook_url' => getenv('SHIELDON_SLACK_WEBHOOK_URL') ?: null,
    'discord_webhook_url' => getenv('SHIELDON_DISCORD_WEBHOOK_URL') ?: null,
    'telegram_bot_token' => getenv('SHIELDON_TELEGRAM_BOT_TOKEN') ?: null,
    'telegram_chat_id' => getenv('SHIELDON_TELEGRAM_CHAT_ID') ?: null,
]);

$alerts = SendBanAlerts::throttled(
    $channels,
    // One alert per kind every 10 minutes, then "N more bans during this period".
    new AlertThrottle($counters, $clock, window: 600),
    new AlertComposer(site: 'example.com', timezone: 'Asia/Taipei'),
    kinds: [AlertKind::BanEscalated, AlertKind::TemporaryBan, AlertKind::ManualBan],
);

// The alerts' listeners and your own, such as a log of blocked visitors.
$logBlocked = fn (VisitorBlocked $event) => error_log('Shieldon blocked '.$event->visitor->ip);
$events = new EventDispatcher($alerts->listeners(), [VisitorBlocked::class => [$logBlocked]]);

$firewall = new Firewall($pipeline, $events, new TemporaryBans($rules, $clock, seconds: 3600));
$ban = new BanIp($rules, $clock, $events); // manual bans alert too
```

- Conserva gli URL dei webhook e il token del bot nella tua configurazione, fuori dalla web root: sono segreti. Non compaiono mai in ciò che i mittenti lanciano o registrano nei log, né in `var_dump()` o `print_r()`, e `serialize()` li rifiuta. I mittenti li custodiscono in un oggetto `Shieldon\Core\Alerts\Secret`, che si occupa di questo; anche un tuo mittente personalizzato può custodirvi il proprio segreto.
- Il costruttore di un mittente lancia `InvalidAlertSetting` (una `InvalidArgumentException`, la cui proprietà `key` indica l'impostazione, come `telegram_bot_token`) quando il suo URL, token o chat ID non è valido (un URL `http://`, un URL con nome utente o password, un token con un refuso). `AlertChannels::fromSettings()` intercetta l'eccezione: il canale viene escluso, l'errore va nel log errori di PHP (o al suo terzo argomento, una closure `report`), e gli altri canali e la richiesta proseguono regolarmente. Un'impostazione vuota o mancante esclude silenziosamente il canale; un canale Telegram con una sola delle due impostazioni viene segnalato. Le altre chiavi vengono ignorate, così puoi passare l'intero array di configurazione, mentre `telegram_api_base` indirizza Telegram verso il tuo server Bot API o un proxy. Per canali personalizzati, `AlertChannels::build()` accetta una closure per canale, per nome, e gestisce le eccezioni allo stesso modo. Il nome di un canale non può essere vuoto, un numero né iniziare con `@`; `build()` esclude un canale simile allo stesso modo.
- Anche `AlertComposer` (un fuso orario sconosciuto), `AlertThrottle` (un `window` o `lookback` inferiore a uno, un `lookback` superiore a 1000, `window` per `lookback + 1` superiore a 366 giorni, uno `scope` non valido) e `SendBanAlerts` (un tipo sconosciuto) lanciano intenzionalmente `InvalidAlertSetting`, così un refuso non viene mai sostituito in silenzio. Poiché li costruisci a ogni richiesta, un valore errato in questi punti fa fallire ogni richiesta: passa costanti, come mostrato sopra, e quando i valori arrivano dalle impostazioni degli utenti validali prima oppure costruiscili in un blocco `try` ricorrendo poi ai valori predefiniti.
- `kinds` include per impostazione predefinita soltanto i blocchi permanenti (`BanEscalated`), come nella 2.x. Accetta casi di `AlertKind` o i loro valori, ovvero i nomi usati da `config/shieldon.php` (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`), così un file di configurazione può elencarli come stringhe.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` invia l'avviso di ogni blocco mentre la richiesta attende, quindi un'ondata di blocchi rallenterebbe il sito e inonderebbe i canali. Usalo solo per tipi che non possono essere causati da un'ondata di traffico, come `ManualBan` da solo.
- Con il throttle attivo, un blocco invia al massimo due messaggi per canale (il riepilogo delle finestre precedenti, poi il proprio avviso), quindi la richiesta che lo ha causato attende al massimo circa 2 × canali × timeout del client. Mantieni breve il timeout oppure invia gli avvisi dopo la risposta (vedi sotto). Se nessun canale è configurato, gli avvisi non fanno nulla e non toccano alcun archivio.
- Il throttle effettua i conteggi nel `CounterStore`, quindi ogni worker PHP che lo condivide condivide il limite. Le finestre sono fisse e seguono l'orologio (10:00, 10:10, ...), non il primo blocco, per cui due avvisi ai due lati di un confine di finestra possono arrivare a meno di un secondo di distanza. I conteggi sono conservati per durata della finestra, quindi quando modifichi `window`, i riepiloghi ancora in attesa sotto la vecchia durata vengono scartati. Due listener sullo stesso archivio condividono anch'essi i conteggi, quindi solo uno dei due invierebbe l'avviso: assegna a ciascun `AlertThrottle` un proprio `scope`, come `scope: 'security'`. Il riepilogo di una finestra viene inviato insieme al primo avviso di una finestra successiva; per inviarlo anche quando non segue alcun blocco, chiama `$alerts->flush()` da un job pianificato almeno una volta per finestra. Costruisci il `SendBanAlerts` del job esattamente come fanno le richieste, con lo stesso archivio, lo stesso `window`, `scope` e `kinds`, ad esempio da un unico file di bootstrap condiviso: i conteggi hanno come chiave `scope` e `window`, quindi un job costruito diversamente non trova nulla e i riepiloghi vengono scartati in silenzio. Un riepilogo attende sei finestre (un'ora) per questo invio; imposta `lookback` su `AlertThrottle` per conservarlo più a lungo. Con `PdoCounterStore` un solo worker invia il primo avviso di una finestra e ciascun riepilogo; con `SimpleCacheCounterStore`, che legge e poi scrive, di tanto in tanto due worker possono inviarne uno ciascuno e un conteggio può risultare leggermente inferiore. Quando l'archivio fallisce, non viene inviato alcun avviso (inviare senza il conteggio potrebbe inondare i canali); il guasto viene registrato nel log.
- Non viene effettuato alcun nuovo tentativo. Il throttle conteggia un avviso prima che venga inviato, quindi se il primo avviso di una finestra fallisce, il riepilogo dirà comunque "N more", e un riepilogo non riuscito non viene inviato nuovamente. Il guasto viene registrato nel log e i log del firewall elencano comunque ogni blocco.
- Un canale che fallisce non blocca gli altri e nella richiesta non viene lanciata alcuna eccezione: gli errori vanno nel log errori di PHP, oppure alla closure `report` che passi (`fn (Throwable $e, string $channel) => ...`; l'archivio del throttle e il writer segnalano come `@throttle` e `@writer`, motivo per cui il nome di un canale non può iniziare con `@`). Un errore indica il canale e la risposta del servizio ("Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"). Il log errori cita soltanto i messaggi propri di Core; per qualsiasi altra eccezione, come quella di un client HTTP proveniente da un tuo mittente che potrebbe includere un URL, riporta soltanto il nome della classe. Con un logger PSR-3, passa una closure che registri lo stesso testo sicuro, `Shieldon\Core\Alerts\AlertLog::describe($e)`, anziché `$e->getMessage()`: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Per verificare i canali, invia un messaggio di prova: `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` restituisce l'errore di ciascun canale, oppure `null` quando la consegna è riuscita.
- L'argomento `url` di `AlertComposer` aggiunge l'indirizzo del tuo sito alla riga "Site" ("Shop (https://shop.example)"), ma non all'oggetto.
- Per personalizzare il testo degli avvisi, passa `messages` a `AlertComposer`, indicizzato come `AlertComposer::MESSAGES` (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...), oppure una closure che li restituisca, invocata solo quando viene composto un avviso; in alternativa implementa `Shieldon\Core\Contracts\AlertWriter`.
- I messaggi sono in testo semplice ovunque: Slack li riceve come blocchi di testo semplice, Discord con il Markdown sottoposto a escape e Telegram senza formattazione, così un `*` o un `_` nel nome del sito appare esattamente com'è.
- Per un altro servizio, implementa `Shieldon\Core\Contracts\AlertSender` e aggiungilo ad `AlertChannels`. Per inviare tramite un altro client HTTP, implementa `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` accetta il tuo server Bot API o un proxy come quarto argomento, `apiBase`. Inserisci le credenziali di un eventuale proxy nel client HTTP, non nell'URL, che il mittente rifiuta se le contiene.
- Discord non invia menzioni a nessuno, qualunque cosa contenga il testo. Telegram non dispone di una simile impostazione: un `@username` nel nome del sito o nei tuoi messaggi notifica quel membro della chat.

### Invio degli avvisi dopo la risposta

Per evitare del tutto al visitatore l'attesa dei canali, trattieni gli eventi di blocco con `DeferredAlerts` e invia i relativi avvisi una volta spedita la risposta. Sotto PHP-FPM, `fastcgi_finish_request()` chiude prima la risposta; il worker resta comunque occupato finché gli avvisi non vengono inviati, quindi il timeout del client continua a essere rilevante:

```php
use Shieldon\Core\Alerts\DeferredAlerts;

$deferred = new DeferredAlerts($alerts);
$events = new EventDispatcher($deferred->listeners(), [VisitorBlocked::class => [$logBlocked]]);

register_shutdown_function(function () use ($deferred): void {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    $deferred->send();
});
```

La funzione di shutdown viene eseguita anche dopo `exit`, quindi la pagina di blocco del firewall esce per prima.

## Firewall edge

I blocchi permanenti possono essere inviati a una IP list di Cloudflare, a IP set di AWS WAF, a gruppi di indirizzi di Google Cloud Armor oppure a regole personalizzate di Azure WAF (Front Door o Application Gateway), in modo che tali client vengano scartati all'edge prima ancora di raggiungere il tuo server. `EdgeSync` riconcilia lo stato: ogni esecuzione legge l'elenco, lo confronta con i blocchi permanenti attivi e applica la differenza, così i blocchi revocati e scaduti lasciano l'elenco e un'esecuzione fallita o una modifica manuale vengono corrette da quella successiva. Assegna a Shieldon un elenco dedicato, bloccato da un'unica regola WAF; [Firewall edge](edge-firewalls.md) spiega la configurazione di ciascun provider, le sue chiavi di impostazione (`aws_*`, `google_*`, `azure_*` accanto a quelle `cloudflare_*` qui sotto), i permessi minimi da concedere e i limiti, mentre [EDGE.md](../../3.x/design/EDGE.md) ne illustra il design. Non serve alcun SDK cloud. Eseguilo da cron, ad esempio ogni cinque minuti, con gli stessi `$config` e `$rules` del tuo front controller:

<!-- tests/Core/PlainPhpEdgeTest.php runs this example. -->
```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\Psr18EdgeHttp;

$factory = new HttpFactory;
$http = new Psr18EdgeHttp(new Client(['timeout' => 10, 'allow_redirects' => false]), $factory, $factory);

$sync = new EdgeSync(
    new DesiredBlocklist(
        $rules,
        // Never pushed: your own servers and load balancers, and the list IpRule allows.
        new EdgeSafety(neverBlock: ['198.51.100.10', '2001:db8::10'], allowed: $config['ip_allow']),
        maxEntries: 5000, // the most recent bans first; keep it within your plan's list limit
    ),
    EdgeProviders::fromSettings($http, [
        'cloudflare_api_token' => getenv('SHIELDON_CLOUDFLARE_API_TOKEN') ?: null,
        'cloudflare_account_id' => getenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID') ?: null,
        'cloudflare_list_id' => getenv('SHIELDON_CLOUDFLARE_LIST_ID') ?: null,
    ]),
);

// php shieldon-edge.php --dry-run shows the difference and changes nothing.
foreach ($sync->run(dryRun: in_array('--dry-run', $argv, true)) as $result) {
    echo $result->summary(), PHP_EOL;
}
```

- Vengono inviati solo i blocchi permanenti: blocchi manuali, blocchi passati a permanenti e blocchi richiesti da una fase senza scadenza (`DesiredBlocklist::pushes()`); i blocchi temporanei restano sul firewall, dove il CAPTCHA può revocarli, e lo stesso vale per i blocchi a tempo richiesti da una fase, come il blocco di un giorno dell'honeypot. Gli indirizzi privati, di loopback, di documentazione e per altri usi speciali non vengono mai inviati, né alcunché presente in `neverBlock` o `allowed`; passa `isTrustedBot: $trustedBotRule->isVerified(...)` per escludere dall'elenco anche i crawler attendibili.
- `run()` non lancia mai eccezioni: il risultato di ciascun provider indica cosa è cambiato e, in caso di errore, il motivo, con le credenziali oscurate. Nulla di tutto questo gira sul percorso della richiesta, quindi un disservizio dell'edge non rallenta mai il tuo sito.
- Esegui una sola sincronizzazione alla volta per elenco.

### L'IP reale del client dietro un edge

Dietro una rete edge, costruisci il visitatore con `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (oppure `Aws`, `Google`, `Azure`) invece di usare i proxy attendibili visti sopra. Legge l'header dell'edge soltanto quando la connessione proviene dagli intervalli pubblicati dall'edge o dai proxy che elenchi tu; vedi [Firewall edge](edge-firewalls.md) per l'header e gli intervalli di ogni preset. Gli intervalli sono distribuiti con Shieldon. Per usarne di più aggiornati, passa `EdgeRanges::load($edge, $directory)` come parametro `ranges`, letto da file aggiornati; `EdgeRanges::write()` ne scrive uno (in modo atomico), così come fa `php artisan shieldon:edge-ranges --path=<dir>` dove è disponibile Laravel. I file sono locali a ciascun server: aggiornali su ognuno, oppure mantieni la directory su uno storage condiviso ([Esecuzione su più server](several-servers.md)).

## WordPress

Esegui lo stesso codice da un plugin must-use (`wp-content/mu-plugins/shieldon.php`), così gira prima degli altri plugin e dei temi. Costruisci la connessione `PDO` a partire da `DB_HOST`, `DB_NAME`, `DB_USER` e `DB_PASSWORD`, passa `$wpdb->prefix.'shieldon_'` come prefisso delle tabelle, crea le tabelle all'attivazione del plugin ed escludi `wp-admin` e `wp-cron.php` se i tuoi accessi amministrativi non devono mai essere sottoposti a verifica. Usa `wp_die()` con un codice di stato invece di `exit` per mostrare le pagine nello stile del sito. Per gli avvisi, passa a `AlertComposer` il nome del sito, il fuso orario e le traduzioni. WordPress memorizza il nome con escape HTML ("Terry&#039;s Blog"), mentre gli avvisi sono in testo semplice, quindi decodificalo. Il firewall viene eseguito prima di `init`, momento in cui WordPress 6.7 e successivi segnalano un avviso sul caricamento delle traduzioni e potrebbero non averle ancora pronte: passa dunque le traduzioni tramite una closure, invocata quando viene composto un avviso, e mantieni l'inglese finché `init` non è stato eseguito:

```php
new AlertComposer(
    wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
    wp_timezone(),
    fn (): array => did_action('init') === 0 ? [] : [
        'subject.ban_escalated' => __(':app: :ip is now banned for good', 'my-plugin'),
        'subject.temporary_ban' => __(':app: :ip is banned for a while', 'my-plugin'),
        // ...
    ],
);
```

I blocchi effettuati dal firewall durante l'ispezione della richiesta avvengono prima di `init`, quindi i relativi avvisi sono in inglese; i blocchi manuali dalle schermate di amministrazione e i riepiloghi inviati da WP-Cron vengono invece tradotti.

### Riepiloghi degli avvisi da WP-Cron

Chiama `$alerts->flush()` da un evento WP-Cron su un intervallo personalizzato non più lungo della finestra del throttle, con `$alerts` costruito dallo stesso codice usato sulle visualizzazioni di pagina (lo stesso archivio, `window`, `scope` e `kinds`). WP-Cron viene eseguito alle visualizzazioni di pagina, quindi su un sito poco frequentato un riepilogo può arrivare in ritardo; un riepilogo che attende più a lungo del `lookback` del throttle (un'ora per impostazione predefinita) viene scartato, quindi aumenta tale valore oppure esegui `wp-cron.php` dal cron di sistema se il tuo sito può rimanere così a lungo senza visite.

## Vedi anche

- [Come funziona](how-it-works.md): le fasi e i verdetti.
- [Estensione](extending.md): le tue fasi personalizzate.
- [Esecuzione su più server](several-servers.md).
