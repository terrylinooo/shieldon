# Sans Laravel

[Toute la documentation](README.md)

`Shieldon\Core` n'a besoin que de PHP et des interfaces PSR ; Shieldon fonctionne donc aussi sous WordPress ou dans n'importe quelle application PHP. Vous assemblez vous-même les étapes, les magasins et le `Firewall`, puis vous agissez selon le verdict. Cette page présente un contrôleur frontal en PHP pur, ajoute ensuite le honeypot, les sondes de scanners, les alertes de bannissement, la synchronisation avec les pare-feu périphériques et la véritable IP client derrière un réseau périphérique, puis s'achève par des notes pour WordPress.

- [Un contrôleur frontal](#un-contrôleur-frontal)
- [Honeypot](#honeypot)
- [Sondes de scanners](#sondes-de-scanners)
- [Alertes](#alertes)
- [Pare-feu périphérique](#pare-feu-périphérique)
- [WordPress](#wordpress)

## Un contrôleur frontal

Un contrôleur frontal en PHP pur avec les magasins dans SQLite :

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

### Notes

- Les magasins PDO fonctionnent avec MySQL, MariaDB, PostgreSQL et SQLite ; la connexion doit lever des exceptions en cas d'erreur (comportement par défaut depuis PHP 8). Le préfixe des tables est le deuxième argument de `Database` (`shieldon_` par défaut).
- Avec un cache PSR-16, utilisez plutôt `SimpleCacheCounterStore` pour les compteurs. `VisitorFactory::fromServerRequest()` construit le visiteur à partir d'une requête PSR-7, et `Psr18FormPoster` permet à reCAPTCHA et Turnstile de vérifier via n'importe quel client PSR-18.
- Passez un répartiteur d'événements PSR-14 à `Firewall` et aux actions pour journaliser les visiteurs bloqués ou envoyer des alertes (voir [Alertes](#alertes)). `Shieldon\Core\Dispatch\EventDispatcher` en fournit une implémentation minimale si votre plateforme n'en possède pas. Les magasins de `Shieldon\Core\Storage` incluent `PdoLogRepository` pour les journaux.
- Planifiez `PruneExpired` (règles expirées et anciens journaux) et `PdoCounterStore::prune()` (compteurs expirés) plutôt que de les exécuter lors des requêtes, sur un serveur unique.
- Sur plusieurs serveurs, partagez la base de données et le magasin de compteurs ; voir [Exécution sur plusieurs serveurs](several-servers.md).
- Testez un verdict avec `$verdict->isAllowed()` ; voir [Extension](extending.md) pour la raison.
- Avec le filtre par cookie JavaScript, affichez `$cookieFilter->script($nonce)` dans le `<head>` de vos pages ; voir [Le cookie JavaScript](javascript-cookie.md).

## Honeypot

Générez le fichier de pièges une fois avec `TrapGenerator` et enregistrez-le avec `TrapFile`, placez `HoneypotRule` dans le pipeline en dessous de la règle IP et des règles enregistrées, et fournissez à `Firewall` un `RequestedBans` pour enregistrer les bannissements demandés par l'étape (argument nommé : c'est le dernier). Votre routeur doit diriger le chemin de chaque piège vers le pare-feu (quelle que soit la méthode HTTP), et votre build doit injecter ces chemins dans vos scripts (`TrapFile::load()?->traps`, une liste d'objets `Trap` dont `path` est l'URL ; `null` lorsque le fichier est absent ou inutilisable) :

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

N'importe laquelle de vos étapes peut demander un bannissement de la même façon : renvoyez `Verdict::deny($reason, ban: BanRequest::for(3600))` (ou `BanRequest::forGood()`), et décrivez-la avec `bans: true` afin que la vérification d'ordre avertisse lorsqu'elle s'exécute au-dessus d'une étape qui laisse passer des visiteurs. `BanRequest::for(3600)->waitingFor(3, 600)` attend la troisième demande de ce type provenant de l'adresse en moins de 600 secondes ; `RequestedBans` les compte dans le magasin de compteurs que vous lui donnez, et bannit dès la première en l'absence de magasin.

## Sondes de scanners

`DefaultCatalogue::groups()` fournit le catalogue livré sans les groupes désactivés par défaut (`php_files`) ; passez plutôt les noms à exclure, ou ajoutez vos propres groupes. `ProbeRule` n'inspecte que les requêtes qui l'atteignent : exécutez donc le pare-feu sur chaque requête, ou au moins sur celles auxquelles votre routeur répond par une erreur 404. Passez un `AppRoutes` (une méthode : la route qui répond au chemin d'un visiteur, ou `null`) pour laisser vos routes l'emporter sur les motifs ; `StaticAppRoutes` accepte une liste de chemins, écrits sous forme de motifs. Placez-y les propres chemins de l'application et utilisez les `exceptions` du catalogue pour les autres (une page servie par le serveur web, un ancien lien conservé) ; une requête passe dans les deux cas :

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


## Alertes

Core envoie des alertes de bannissement vers un webhook Slack ou Discord et vers un salon Telegram via n'importe quel client HTTP PSR-18, par exemple `composer require guzzlehttp/guzzle` (Guzzle inclut également les fabriques PSR-17) ou `symfony/http-client` avec `nyholm/psr7`. Branchez-le sur les événements du pare-feu :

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

- Conservez les URL de webhook et le jeton du bot dans votre configuration, hors de la racine web : ce sont des secrets. Ils n'apparaissent jamais dans ce que lèvent ou journalisent les émetteurs, ni dans `var_dump()` ou `print_r()` de ceux-ci, et `serialize()` refuse les émetteurs. Les émetteurs les conservent dans un `Shieldon\Core\Alerts\Secret`, qui assure ce comportement ; votre propre émetteur peut également y conserver son secret.
- Le constructeur d'un émetteur lève `InvalidAlertSetting` (une `InvalidArgumentException` dont `key` nomme le paramètre, par exemple `telegram_bot_token`) lorsque son URL, son jeton ou son identifiant de salon est mal formé (une URL `http://`, une URL contenant un nom d'utilisateur ou un mot de passe, un jeton comportant une faute de frappe). `AlertChannels::fromSettings()` intercepte cette exception : le canal est ignoré, l'erreur est envoyée au journal d'erreurs PHP (ou à son troisième argument, une fermeture `report`), et les autres canaux ainsi que la requête poursuivent leur exécution. Un paramètre vide ou absent ignore silencieusement son canal ; un canal Telegram n'ayant qu'un seul de ses deux paramètres est signalé. Les autres clés sont ignorées : vous pouvez donc passer tout votre tableau de configuration, et `telegram_api_base` pointe Telegram vers votre propre serveur Bot API ou un proxy. Pour vos propres canaux, `AlertChannels::build()` accepte une fermeture par canal, par nom, et intercepte les erreurs de la même manière. Le nom d'un canal ne doit être ni vide, ni un nombre, ni commencer par `@` ; `build()` ignore un tel canal de la même façon.
- `AlertComposer` (fuseau horaire inconnu), `AlertThrottle` (`window` ou `lookback` inférieur à un, `lookback` supérieur à 1000, `window` multiplié par `lookback + 1` dépassant 366 jours, `scope` mal formé) et `SendBanAlerts` (type inconnu) lèvent également `InvalidAlertSetting`, volontairement, afin qu'une faute de frappe ne soit jamais silencieusement remplacée. Vous les construisez à chaque requête, une valeur erronée ferait donc échouer chaque requête : passez des constantes, comme ci-dessus, et lorsque les valeurs proviennent des paramètres de vos utilisateurs, validez-les d'abord, ou construisez-les dans un `try` en revenant aux valeurs par défaut.
- `kinds` ne contient par défaut que les bannissements permanents (`BanEscalated`), comme en 2.x. Il accepte des cas `AlertKind` ou leurs valeurs — les noms qu'utilise `config/shieldon.php` (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`) — afin qu'un fichier de configuration puisse les lister sous forme de chaînes.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` envoie l'alerte de chaque bannissement pendant que la requête attend ; un afflux de bannissements ralentirait donc le site et inonderait les canaux. Ne l'utilisez que pour des types qu'un afflux ne peut pas provoquer, comme `ManualBan` seul.
- Avec la limitation de fréquence, un bannissement envoie au plus deux messages par canal (le résumé des fenêtres précédentes, puis sa propre alerte), de sorte que la requête à l'origine attend au pire environ 2 × canaux × le délai d'expiration du client. Gardez ce délai court, ou envoyez les alertes après la réponse (ci-dessous). Sans aucun canal configuré, les alertes ne font rien et ne sollicitent aucun magasin.
- La limitation compte dans le `CounterStore`, de sorte que chaque worker PHP qui le partage partage la limite. Les fenêtres sont fixes et suivent l'horloge (10:00, 10:10, ...), et non le premier bannissement : deux alertes situées de part et d'autre d'une limite de fenêtre peuvent donc partir à moins d'une seconde d'intervalle. Les compteurs sont conservés par durée de fenêtre : si vous modifiez `window`, les résumés encore en attente sous l'ancienne durée sont abandonnés. Deux écouteurs sur un même magasin partagent aussi leurs compteurs, si bien qu'un seul des deux alerterait : donnez à chaque `AlertThrottle` son propre `scope`, par exemple `scope: 'security'`. Le résumé d'une fenêtre part avec la première alerte d'une fenêtre ultérieure ; pour l'envoyer même lorsqu'aucun bannissement ne suit, appelez `$alerts->flush()` depuis une tâche planifiée au moins une fois par fenêtre. Construisez le `SendBanAlerts` de la tâche exactement comme celui des requêtes, avec le même magasin, les mêmes `window`, `scope` et `kinds`, par exemple à partir d'un fichier d'amorçage partagé : les compteurs sont indexés par portée et par fenêtre, si bien qu'une tâche construite autrement ne trouve rien et les résumés sont perdus sans un mot. Un résumé attend six fenêtres (une heure) pour cela ; ajustez `lookback` sur `AlertThrottle` pour le conserver plus longtemps. Avec `PdoCounterStore`, un seul worker envoie la première alerte d'une fenêtre et chaque résumé ; avec `SimpleCacheCounterStore`, qui lit puis écrit, il arrive parfois que deux workers en envoient chacun un, ou qu'un décompte soit légèrement inférieur. Lorsque le magasin échoue, aucune alerte n'est envoyée (envoyer sans compteur risquerait d'inonder les canaux) ; l'échec est journalisé.
- Aucune nouvelle tentative n'est effectuée. La limitation comptabilise une alerte avant son envoi : si la première alerte d'une fenêtre échoue, son résumé indique tout de même « N de plus », et un résumé qui échoue n'est pas renvoyé. L'échec est journalisé et les journaux du pare-feu listent chaque bannissement.
- Un canal en échec n'arrête pas les autres et rien n'est levé vers la requête : les échecs vont dans le journal d'erreurs PHP, ou vers la fermeture `report` que vous passez (`fn (Throwable $e, string $channel) => ...` ; le magasin du limiteur et le rédacteur signalent sous `@throttle` et `@writer`, raison pour laquelle un nom de canal ne peut pas commencer par `@`). Un échec nomme le canal et la réponse du service (« Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found »). Le journal d'erreurs ne cite que les propres messages de Core ; pour tout le reste, comme une exception d'un client HTTP provenant de votre propre émetteur (qui pourrait citer une URL), seule la classe est nommée. Avec un journaliseur PSR-3, passez une fermeture qui journalise ce même texte sûr, `Shieldon\Core\Alerts\AlertLog::describe($e)`, plutôt que `$e->getMessage()` : `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Pour vérifier les canaux, envoyez un message de test : `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` renvoie l'échec de chaque canal, ou `null` lorsqu'il a bien été remis.
- L'argument `url` de `AlertComposer` ajoute l'adresse de votre site sur la ligne « Site » (« Shop (https://shop.example) »), mais pas dans le sujet.
- Pour formuler les alertes à votre manière, passez `messages` à `AlertComposer`, indexé comme `AlertComposer::MESSAGES` (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...), ou une fermeture qui les renvoie, appelée uniquement lorsqu'une alerte est rédigée ; ou implémentez `Shieldon\Core\Contracts\AlertWriter`.
- Les messages sont en texte brut partout : Slack les reçoit comme blocs de texte brut, Discord avec son Markdown échappé, Telegram sans mise en forme, de sorte qu'un `*` ou `_` dans le nom de votre site s'affiche tel quel.
- Pour un autre service, implémentez `Shieldon\Core\Contracts\AlertSender` et ajoutez-le à `AlertChannels`. Pour publier via un autre client HTTP, implémentez `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` accepte votre propre serveur Bot API ou un proxy en quatrième argument, `apiBase`. Placez les identifiants d'un éventuel proxy dans le client HTTP, jamais dans l'URL, que l'émetteur refuse s'ils y figurent.
- Discord ne mentionne personne, quel que soit le texte. Telegram ne dispose pas d'un tel interrupteur : un `@username` dans le nom de votre site ou dans vos propres messages notifie ce membre du salon.

### Envoyer les alertes après la réponse

Pour que le visiteur n'attende jamais les canaux, retenez les événements de bannissement avec `DeferredAlerts` et envoyez leurs alertes une fois la réponse partie. Sous PHP-FPM, `fastcgi_finish_request()` termine d'abord la réponse ; le worker reste occupé jusqu'à l'envoi des alertes, le délai d'expiration du client reste donc important :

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

La fonction d'arrêt s'exécute aussi après `exit`, de sorte que la page de blocage du pare-feu part en premier.

## Pare-feu périphérique

Les bannissements permanents peuvent être transmis vers une liste d'IP Cloudflare, des ensembles d'IP AWS WAF, des groupes d'adresses Google Cloud Armor ou des règles personnalisées Azure WAF (Front Door ou Application Gateway), afin que ces clients soient rejetés en périphérie avant même d'atteindre votre serveur. `EdgeSync` réconcilie : chaque exécution lit la liste, la compare aux bannissements permanents actifs et applique la différence, de sorte que les bannissements levés ou expirés quittent la liste, et qu'une exécution échouée ou une modification manuelle soit corrigée à la suivante. Donnez à Shieldon une liste qui lui soit propre, bloquée par une règle WAF ; [Pare-feu périphériques](edge-firewalls.md) explique la configuration de chaque fournisseur, ses clés de paramètres (`aws_*`, `google_*`, `azure_*` à côté des clés `cloudflare_*` ci-dessous), les permissions minimales à accorder et les limites, et [EDGE.md](../../3.x/design/EDGE.md) décrit la conception. Aucun SDK cloud n'est nécessaire. Exécutez-le via cron, par exemple toutes les cinq minutes, avec les mêmes `$config` et `$rules` que votre contrôleur frontal :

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

- Seuls les bannissements permanents sont transmis : bannissements manuels, bannissements par escalade et bannissements demandés par une étape sans expiration (`DesiredBlocklist::pushes()`) ; les bannissements temporaires restent gérés par le pare-feu, dont le CAPTCHA les lève, tout comme les bannissements avec expiration demandés par une étape, comme la journée du honeypot. Les adresses privées, de bouclage, de documentation et autres plages à usage spécial ne sont jamais transmises, ni rien qui figure dans `neverBlock` ou `allowed` ; passez `isTrustedBot: $trustedBotRule->isVerified(...)` pour tenir également les robots vérifiés à l'écart de la liste.
- `run()` ne lève jamais d'exception : le résultat de chaque fournisseur indique ce qui a changé et, en cas d'échec, pourquoi, avec les identifiants masqués. Rien de tout cela ne s'exécute sur le chemin des requêtes : une panne en périphérie ne ralentit donc jamais votre site.
- N'exécutez qu'une seule synchronisation à la fois par liste.

### La véritable IP client derrière un réseau périphérique

Derrière un réseau périphérique, construisez le visiteur avec `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (ou `Aws`, `Google`, `Azure`) à la place des proxys de confiance ci-dessus. Il ne lit l'en-tête du réseau périphérique que lorsque la connexion provient des plages publiées de ce réseau ou des proxys que vous listez ; voir [Pare-feu périphériques](edge-firewalls.md) pour l'en-tête et les plages de chaque préréglage. Les plages sont livrées avec Shieldon. Pour en utiliser de plus récentes, passez `EdgeRanges::load($edge, $directory)` dans `ranges`, lues depuis des fichiers actualisés ; `EdgeRanges::write()` en écrit un (de manière atomique), tout comme `php artisan shieldon:edge-ranges --path=<dir>` lorsque Laravel est disponible. Les fichiers sont locaux à chaque serveur : actualisez-les sur chacun, ou placez le répertoire sur un stockage partagé ([Exécution sur plusieurs serveurs](several-servers.md)).

## WordPress

Exécutez le même code depuis un plugin indispensable (`wp-content/mu-plugins/shieldon.php`), afin qu'il s'exécute avant les autres plugins et thèmes. Construisez la connexion `PDO` à partir de `DB_HOST`, `DB_NAME`, `DB_USER` et `DB_PASSWORD`, passez `$wpdb->prefix.'shieldon_'` comme préfixe de tables, créez les tables à l'activation du plugin, et excluez `wp-admin` et `wp-cron.php` si vos propres connexions ne doivent jamais être soumises à un défi. Utilisez `wp_die()` avec un code de statut au lieu de `exit` pour afficher les pages dans le style du site. Pour les alertes, passez le nom du site, son fuseau horaire et les traductions à `AlertComposer`. WordPress stocke le nom échappé en HTML (« Terry&#039;s Blog »), alors que les alertes sont en texte brut : décodez-le donc. Le pare-feu s'exécute avant `init`, moment où WordPress 6.7 et ultérieurs avertissent contre le chargement des traductions et peuvent ne pas encore les avoir : passez donc les traductions sous forme de fermeture, appelée lorsqu'une alerte est rédigée, et conservez l'anglais tant que `init` n'a pas été exécuté :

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

Les bannissements effectués par le pare-feu lors de l'inspection de la requête surviennent avant `init`, leurs alertes sont donc en anglais ; les bannissements manuels depuis vos écrans d'administration et les résumés envoyés depuis WP-Cron sont traduits.

### Résumés d'alertes depuis WP-Cron

Appelez `$alerts->flush()` depuis un événement WP-Cron sur un intervalle personnalisé au plus égal à la fenêtre de limitation, avec `$alerts` construit par le même code que lors des affichages de pages (même magasin, `window`, `scope` et `kinds`). WP-Cron s'exécute lors des visites de pages : sur un site peu fréquenté, un résumé peut donc partir en retard ; un résumé qui attend plus longtemps que le `lookback` du limiteur (une heure par défaut) est abandonné ; augmentez-le donc, ou exécutez `wp-cron.php` depuis le cron du système si votre site peut rester aussi longtemps sans visite.

## Voir aussi

- [Fonctionnement](how-it-works.md) : les étapes et verdicts.
- [Extension](extending.md) : vos propres étapes.
- [Exécution sur plusieurs serveurs](several-servers.md).
