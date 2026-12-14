# Ohne Laravel

[Alle Dokumentationen](README.md)

`Shieldon\Core` benötigt lediglich PHP und PSR-Schnittstellen, sodass Shieldon auch in WordPress oder jeder beliebigen PHP-Anwendung läuft. Sie bauen die Stufen, die Stores und die `Firewall` selbst zusammen und reagieren anschließend auf das Verdikt. Diese Seite zeigt einen Front-Controller in reinem PHP, ergänzt danach Honeypot, Scanner-Sonden, Sperr-Benachrichtigungen, die Edge-Firewall-Synchronisierung sowie die Ermittlung der echten Client-IP hinter einer Edge und schließt mit Hinweisen zu WordPress.

- [Ein Front-Controller](#ein-front-controller)
- [Honeypot](#honeypot)
- [Scanner-Sonden](#scanner-sonden)
- [Benachrichtigungen](#benachrichtigungen)
- [Edge-Firewall](#edge-firewall)
- [WordPress](#wordpress)

## Ein Front-Controller

Ein Front-Controller in reinem PHP mit den Stores in SQLite:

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

### Hinweise

- Die PDO-Stores arbeiten mit MySQL, MariaDB, PostgreSQL und SQLite; die Verbindung muss bei Fehlern Exceptions werfen (Standard seit PHP 8). Das Tabellenpräfix ist das zweite Argument von `Database` (standardmäßig `shieldon_`).
- Bei einem PSR-16-Cache verwenden Sie für die Zähler stattdessen `SimpleCacheCounterStore`. `VisitorFactory::fromServerRequest()` erzeugt den Besucher aus einem PSR-7-Request, und `Psr18FormPoster` ermöglicht die Verifizierung von reCAPTCHA und Turnstile über jeden beliebigen PSR-18-Client.
- Übergeben Sie einen PSR-14-Event-Dispatcher an `Firewall` und die Actions, um blockierte Besucher zu protokollieren oder Benachrichtigungen zu versenden (siehe [Benachrichtigungen](#benachrichtigungen)). `Shieldon\Core\Dispatch\EventDispatcher` dient als minimale Implementierung, falls Ihre Plattform keinen mitbringt. Die Stores unter `Shieldon\Core\Storage` enthalten `PdoLogRepository` für die Protokolle.
- Planen Sie `PruneExpired` (abgelaufene Regeln und alte Protokolle) sowie `PdoCounterStore::prune()` (abgelaufene Zähler) zeitlich ein, statt sie auf einem einzelnen Server während eingehender Anfragen auszuführen.
- Teilen Sie auf mehreren Servern die Datenbank und den Zähler-Store; siehe [Betrieb auf mehreren Servern](several-servers.md).
- Prüfen Sie ein Verdikt mit `$verdict->isAllowed()`; den Grund erklärt [Erweitern](extending.md).
- Wenn Sie den JavaScript-Cookie-Filter verwenden, geben Sie `$cookieFilter->script($nonce)` im `<head>` Ihrer Seiten aus; siehe [Das JavaScript-Cookie](javascript-cookie.md).

## Honeypot

Erstellen Sie die Fallendatei einmalig mit `TrapGenerator` und speichern Sie sie mit `TrapFile`, setzen Sie `HoneypotRule` in der Pipeline unterhalb der IP-Regel und der gespeicherten Regeln ein und übergeben Sie der `Firewall` eine Instanz von `RequestedBans`, damit sie die von der Stufe angeforderten Sperren speichert (benanntes Argument, es ist der letzte Parameter). Ihr Router muss den Pfad jeder Falle (bei jeder HTTP-Methode) an die Firewall weiterleiten, und Ihr Build muss die Pfade in Ihre Skripte einbinden (`TrapFile::load()?->traps`, eine Liste von `Trap`-Objekten, deren `path` die URL ist; `null`, wenn die Datei fehlt oder unbrauchbar ist):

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

Jede eigene Stufe kann auf dieselbe Weise eine Sperre anfordern: Geben Sie `Verdict::deny($reason, ban: BanRequest::for(3600))` (oder `BanRequest::forGood()`) zurück und beschreiben Sie sie mit `bans: true`, damit die Reihenfolgeprüfung warnt, wenn sie oberhalb einer Stufe läuft, die Besucher durchlässt. `BanRequest::for(3600)->waitingFor(3, 600)` wartet auf die dritte derartige Anfrage von derselben Adresse innerhalb von 600 Sekunden; `RequestedBans` zählt diese im übergebenen Zähler-Store und sperrt ohne Zähler-Store sofort bei der ersten Anfrage.

## Scanner-Sonden

`DefaultCatalogue::groups()` liefert den mitgelieferten Katalog ohne die standardmäßig abgeschalteten Gruppen (`php_files`); übergeben Sie stattdessen die auszulassenden Gruppennamen oder ergänzen Sie eigene Gruppen. `ProbeRule` prüft nur Anfragen, die sie erreichen – lassen Sie die Firewall daher bei jeder Anfrage laufen oder zumindest bei all jenen, die Ihr Router mit 404 beantwortet. Übergeben Sie `AppRoutes` (eine Methode: die Route, die auf den Pfad eines Besuchers antwortet, oder `null`), damit Ihre Routen Vorrang vor den Mustern haben; `StaticAppRoutes` nimmt eine Liste von Pfaden entgegen, die als Muster notiert sind. Halten Sie dort die eigenen Pfade Ihrer App und nutzen Sie die `exceptions` des Katalogs für alle übrigen Fälle (eine Seite, die der Webserver direkt ausliefert, ein weiter bestehender alter Link); auf beiden Wegen passiert die Anfrage ungehindert:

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

## Benachrichtigungen

Core sendet Sperr-Benachrichtigungen über jeden PSR-18-HTTP-Client an einen Slack- oder Discord-Webhook sowie an einen Telegram-Chat, etwa mit `composer require guzzlehttp/guzzle` (Guzzle bringt auch die PSR-17-Factories mit) oder `symfony/http-client` samt `nyholm/psr7`. Verknüpfen Sie dies mit den Ereignissen der Firewall:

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

- Bewahren Sie Webhook-URLs und den Bot-Token in Ihrer Konfiguration außerhalb des Web-Roots auf: Es sind Geheimnisse. Sie tauchen niemals in Exceptions oder Protokollausgaben der Sender auf, ebenso wenig in `var_dump()` oder `print_r()`, und `serialize()` lehnt die Sender ab. Die Sender speichern sie in einer `Shieldon\Core\Alerts\Secret`-Instanz, die genau dafür sorgt; ein eigener Sender kann sein Geheimnis ebenfalls darin ablegen.
- Der Konstruktor eines Senders wirft `InvalidAlertSetting` (eine `InvalidArgumentException`, deren `key` die Einstellung benennt, etwa `telegram_bot_token`), wenn URL, Token oder Chat-ID ungültig formatiert sind (eine `http://`-URL, eine URL mit Benutzername oder Passwort, ein Token mit Tippfehler). `AlertChannels::fromSettings()` fängt dies ab: Der betreffende Kanal wird ausgelassen, der Fehler geht ins PHP-Fehlerprotokoll (oder an das als drittes Argument übergebene `report`-Closure), und die übrigen Kanäle sowie die Anfrage laufen normal weiter. Eine leere oder fehlende Einstellung lässt den Kanal stillschweigend aus; ein Telegram-Kanal mit nur einer der beiden Einstellungen wird gemeldet. Andere Schlüssel werden ignoriert, sodass Sie Ihr gesamtes Konfigurations-Array übergeben können, und `telegram_api_base` richtet Telegram auf Ihren eigenen Bot-API-Server oder einen Proxy aus. Für eigene Kanäle nimmt `AlertChannels::build()` ein Closure pro benanntem Kanal entgegen und fängt Fehler auf dieselbe Weise ab. Der Name eines Kanals darf weder leer sein noch eine Zahl sein oder mit `@` beginnen; `build()` lässt einen solchen Kanal ebenfalls aus.
- `AlertComposer` (bei unbekannter Zeitzone), `AlertThrottle` (bei `window` oder `lookback` unter 1, `lookback` über 1000, `window` mal `lookback + 1` länger als 366 Tage, fehlerhaft formatiertem `scope`) und `SendBanAlerts` (bei unbekannter Art) werfen ebenfalls bewusst `InvalidAlertSetting`, damit ein Tippfehler niemals stillschweigend ersetzt wird. Da Sie diese Objekte bei jeder Anfrage erzeugen, lässt ein fehlerhafter Wert dort jede Anfrage scheitern: Übergeben Sie Konstanten wie oben gezeigt, und falls Werte aus Benutzereinstellungen stammen, validieren Sie sie vorab oder erzeugen Sie sie in einem `try`-Block mit Fallback auf die Standardwerte.
- `kinds` umfasst standardmäßig nur dauerhafte Sperren (`BanEscalated`), wie in 2.x. Es akzeptiert `AlertKind`-Fälle oder deren Werte – dieselben Namen, die `config/shieldon.php` verwendet (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`) –, sodass eine Konfigurationsdatei sie als Zeichenketten aufführen kann.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` versendet die Benachrichtigung jeder Sperre noch während der wartenden Anfrage; eine Sperrwelle würde die Website daher verlangsamen und die Kanäle überfluten. Verwenden Sie dies nur für Arten, die keine Welle auslösen kann, etwa ausschließlich `ManualBan`.
- Mit Drosselung sendet eine Sperre höchstens zwei Nachrichten pro Kanal (die Zusammenfassung früherer Zeitfenster und dann ihre eigene Benachrichtigung), sodass die auslösende Anfrage schlimmstenfalls etwa `2 × Kanäle × Timeout des Clients` wartet. Halten Sie das Timeout kurz oder versenden Sie die Benachrichtigungen nach der Antwort (siehe unten). Ist kein Kanal konfiguriert, tun die Benachrichtigungen nichts und greifen auf keinen Store zu.
- Die Drosselung zählt im `CounterStore`, sodass sich alle PHP-Worker, die ihn nutzen, das Limit teilen. Zeitfenster sind fest und folgen der Uhrzeit (10:00, 10:10, ...), nicht der ersten Sperre, sodass zwei Benachrichtigungen diesseits und jenseits einer Fenstergrenze weniger als eine Sekunde auseinanderliegen können. Die Zähler werden je Fensterlänge geführt; ändern Sie `window`, verfallen die noch unter der alten Länge wartenden Zusammenfassungen. Zwei Listener auf demselben Store teilen sich ebenfalls ihre Zähler, sodass nur einer von beiden benachrichtigen würde: Geben Sie jedem `AlertThrottle` seinen eigenen `scope`, etwa `scope: 'security'`. Die Zusammenfassung eines Zeitfensters geht mit der ersten Benachrichtigung eines späteren Fensters hinaus; um sie auch dann zu versenden, wenn keine Sperre folgt, rufen Sie mindestens einmal pro Zeitfenster `$alerts->flush()` aus einem geplanten Job heraus auf. Erzeugen Sie das `SendBanAlerts`-Objekt des Jobs genauso wie bei den Anfragen – mit demselben Store, demselben `window`, `scope` und `kinds`, zum Beispiel über eine gemeinsame Bootstrap-Datei: Die Zähler werden nach `scope` und `window` geschlüsselt, sodass ein anders konfigurierter Job nichts findet und die Zusammenfassungen kommentarlos verworfen werden. Eine Zusammenfassung wartet dafür sechs Zeitfenster (eine Stunde); setzen Sie `lookback` bei `AlertThrottle`, um sie länger aufzubewahren. Mit `PdoCounterStore` sendet genau ein Worker die erste Benachrichtigung eines Fensters und jede Zusammenfassung; mit `SimpleCacheCounterStore`, der erst liest und dann schreibt, senden gelegentlich zwei Worker jeweils eine Nachricht, und ein Zähler kann zu niedrig ausfallen. Fällt der Store aus, wird keine Benachrichtigung gesendet (ein Versand ohne Zähler könnte die Kanäle überfluten); der Ausfall wird protokolliert.
- Es gibt keine Wiederholungsversuche. Die Drosselung zählt eine Benachrichtigung bereits vor dem Versand: Schlägt die erste Benachrichtigung eines Fensters fehl, nennt dessen Zusammenfassung trotzdem „N weitere“, und eine fehlgeschlagene Zusammenfassung wird nicht erneut gesendet. Der Fehlschlag wird protokolliert, und die Firewall-Protokolle führen ohnehin jede Sperre auf.
- Ein fehlgeschlagener Kanal stoppt die übrigen nicht, und in die Anfrage wird keine Exception geworfen: Fehler gehen ins PHP-Fehlerprotokoll oder an das von Ihnen übergebene `report`-Closure (`fn (Throwable $e, string $channel) => ...`; der Store der Drosselung und der Writer melden unter `@throttle` und `@writer`, weshalb ein Kanalname nicht mit `@` beginnen darf). Ein Fehlschlag nennt den Kanal und die Antwort des Dienstes („Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found“). Das Fehlerprotokoll zitiert nur die eigenen Meldungen von Core; bei allem anderen – etwa einer HTTP-Client-Exception Ihres eigenen Senders, die eine URL enthalten könnte – wird allein der Klassenname genannt. Bei einem PSR-3-Logger übergeben Sie ein Closure, das denselben sicheren Text `Shieldon\Core\Alerts\AlertLog::describe($e)` statt `$e->getMessage()` protokolliert: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Um die Kanäle zu prüfen, senden Sie eine Testnachricht: `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` liefert für jeden Kanal den Fehlschlag oder `null` bei erfolgreicher Zustellung zurück.
- Das Argument `url` von `AlertComposer` ergänzt in der Zeile „Site“ die Adresse Ihrer Website („Shop (https://shop.example)“), nicht jedoch im Betreff.
- Um Benachrichtigungen selbst zu formulieren, übergeben Sie `messages` an `AlertComposer` mit denselben Schlüsseln wie `AlertComposer::MESSAGES` (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...) oder ein Closure, das sie zurückgibt und nur beim Verfassen einer Benachrichtigung aufgerufen wird; oder implementieren Sie `Shieldon\Core\Contracts\AlertWriter`.
- Die Nachrichten sind überall reiner Text: Slack erhält sie als Klartext-Blöcke, Discord mit maskiertem Markdown, Telegram ohne Formatierung, sodass ein `*` oder `_` im Namen Ihrer Website unverändert erscheint.
- Für einen weiteren Dienst implementieren Sie `Shieldon\Core\Contracts\AlertSender` und fügen ihn zu `AlertChannels` hinzu. Um über einen anderen HTTP-Client zu senden, implementieren Sie `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` akzeptiert als viertes Argument `apiBase` Ihren eigenen Bot-API-Server oder einen Proxy. Hinterlegen Sie Proxy-Zugangsdaten im HTTP-Client und niemals in der URL, da der Sender URLs mit Zugangsdaten abweist.
- Discord erwähnt niemanden, egal was im Text steht. Telegram kennt keinen solchen Schalter: Ein `@username` im Namen Ihrer Website oder in Ihren eigenen Texten benachrichtigt das betreffende Chat-Mitglied.

### Benachrichtigungen nach der Antwort senden

Damit der Besucher überhaupt nicht auf die Kanäle warten muss, halten Sie die Sperr-Ereignisse mit `DeferredAlerts` zurück und versenden deren Benachrichtigungen erst nach Auslieferung der Antwort. Unter PHP-FPM beendet `fastcgi_finish_request()` zuerst die Antwort; der Worker bleibt bis zum Versand der Benachrichtigungen belegt, das Timeout des Clients bleibt also weiterhin wichtig:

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

Die Shutdown-Funktion läuft auch nach `exit`, sodass die Sperrseite der Firewall zuerst ausgeliefert wird.

## Edge-Firewall

Dauerhafte Sperren können an eine Cloudflare-IP-Liste, AWS-WAF-IP-Sets, Google-Cloud-Armor-Adressgruppen oder benutzerdefinierte Regeln von Azure WAF (Front Door oder Application Gateway) übertragen werden, sodass diese Clients bereits an der Edge verworfen werden, bevor sie Ihren Server erreichen. `EdgeSync` gleicht den Zustand ab: Jeder Lauf liest die Liste aus, vergleicht sie mit den aktiven dauerhaften Sperren und wendet die Differenz an, sodass aufgehobene und abgelaufene Sperren wieder aus der Liste verschwinden und ein fehlgeschlagener Lauf oder eine manuelle Änderung beim nächsten Lauf korrigiert wird. Geben Sie Shieldon eine eigene Liste, die von genau einer WAF-Regel blockiert wird; [Edge-Firewalls](edge-firewalls.md) erklärt die Einrichtung jedes Anbieters, seine Einstellungsschlüssel (`aws_*`, `google_*`, `azure_*` neben den `cloudflare_*`-Schlüsseln unten), die minimal erforderlichen Berechtigungen und die Limits, und [EDGE.md](../../3.x/design/EDGE.md) beschreibt das Design. Es ist kein Cloud-SDK erforderlich. Führen Sie das Skript per Cron aus, etwa alle fünf Minuten, mit demselben `$config` und `$rules` wie Ihr Front-Controller:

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

- Es werden ausschließlich dauerhafte Sperren übertragen: manuelle Sperren, eskalierte Sperren und von einer Stufe ohne Ablaufdatum angeforderte Sperren (`DesiredBlocklist::pushes()`); vorübergehende Sperren verbleiben in der Firewall, deren CAPTCHA sie aufhebt, ebenso wie befristete Sperren einer Stufe, etwa die eintägige Sperre des Honeypots. Private, Loopback-, Dokumentations- und sonstige Sonderadressen werden niemals übertragen, ebenso wenig Einträge aus `neverBlock` oder `allowed`; übergeben Sie `isTrustedBot: $trustedBotRule->isVerified(...)`, um auch vertrauenswürdige Crawler von der Liste fernzuhalten.
- `run()` wirft niemals eine Exception: Das Ergebnis jedes Anbieters nennt die vorgenommenen Änderungen und im Fehlerfall den Grund mit geschwärzten Zugangsdaten. Nichts davon läuft im Pfad eingehender Anfragen, sodass ein Ausfall an der Edge Ihre Website niemals verlangsamt.
- Führen Sie pro Liste jeweils nur eine Synchronisierung gleichzeitig aus.

### Die echte Client-IP hinter einer Edge

Hinter einer Edge erstellen Sie den Besucher mit `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (oder `Aws`, `Google`, `Azure`) statt mit den obigen Trusted Proxies. Die Factory liest den Header der Edge nur dann aus, wenn die Verbindung aus den veröffentlichten Adressbereichen der Edge oder von einem der von Ihnen aufgeführten Proxys stammt; siehe [Edge-Firewalls](edge-firewalls.md) für Header und Adressbereiche jedes Presets. Die Bereiche werden mit Shieldon ausgeliefert. Um aktuellere Bereiche zu nutzen, übergeben Sie `EdgeRanges::load($edge, $directory)` als `ranges`, gelesen aus aktualisierten Dateien; `EdgeRanges::write()` schreibt eine solche Datei (atomar), ebenso wie `php artisan shieldon:edge-ranges --path=<dir>`, sofern Laravel zur Verfügung steht. Die Dateien liegen pro Server vor: Aktualisieren Sie sie auf jedem Server oder legen Sie das Verzeichnis auf einem gemeinsamen Speicher ab ([Betrieb auf mehreren Servern](several-servers.md)).

## WordPress

Führen Sie denselben Code aus einem Must-Use-Plugin (`wp-content/mu-plugins/shieldon.php`) heraus aus, sodass er vor anderen Plugins und Themes läuft. Bauen Sie die `PDO`-Verbindung aus `DB_HOST`, `DB_NAME`, `DB_USER` und `DB_PASSWORD`, übergeben Sie `$wpdb->prefix.'shieldon_'` als Tabellenpräfix, legen Sie die Tabellen bei der Plugin-Aktivierung an und nehmen Sie `wp-admin` sowie `wp-cron.php` aus, falls eigene Anmeldungen niemals per Challenge geprüft werden sollen. Verwenden Sie `wp_die()` mit einem Statuscode statt `exit`, um Seiten im Stil der Website darzustellen. Für Benachrichtigungen übergeben Sie Namen, Zeitzone und Übersetzungen der Website an `AlertComposer`. WordPress speichert den Website-Namen HTML-maskiert („Terry&#039;s Blog“), die Benachrichtigungen sind jedoch reiner Text – dekodieren Sie ihn also. Die Firewall läuft vor `init`, wenn WordPress 6.7 und neuer vor dem Laden von Übersetzungen warnen und diese eventuell noch nicht vorliegen; übergeben Sie die Übersetzungen daher als Closure, das erst beim Schreiben einer Benachrichtigung aufgerufen wird, und belassen Sie es bis zum Auslösen von `init` bei Englisch:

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

Sperren, die die Firewall während der Prüfung der Anfrage verhängt, entstehen vor `init`, ihre Benachrichtigungen sind daher auf Englisch; manuelle Sperren aus Ihren Admin-Seiten sowie über WP-Cron versendete Zusammenfassungen werden übersetzt.

### Zusammenfassungen von Benachrichtigungen über WP-Cron

Rufen Sie `$alerts->flush()` aus einem WP-Cron-Ereignis in einem eigenen Intervall auf, das nicht länger ist als das Drosselungsfenster, wobei `$alerts` durch denselben Code erzeugt wird wie bei Seitenaufrufen (derselbe Store, dasselbe `window`, `scope` und `kinds`). WP-Cron läuft bei Seitenaufrufen; auf einer wenig besuchten Website kann eine Zusammenfassung daher verspätet eintreffen. Wartet sie länger als der `lookback` der Drosselung (standardmäßig eine Stunde), wird sie verworfen – erhöhen Sie diesen Wert also oder führen Sie `wp-cron.php` über den System-Cron aus, wenn Ihre Website so lange ohne Besuch bleiben kann.

## Siehe auch

- [Funktionsweise](how-it-works.md): die Stufen und Verdikte.
- [Erweitern](extending.md): eigene Prüfstufen.
- [Betrieb auf mehreren Servern](several-servers.md).
