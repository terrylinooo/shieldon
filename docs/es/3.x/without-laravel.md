# Sin Laravel

[Toda la documentación](README.md)

`Shieldon\Core` solo necesita PHP e interfaces PSR, por lo que Shieldon también funciona en WordPress o en cualquier aplicación PHP. Construyes tú mismo las etapas, los almacenes y el `Firewall`, y luego actúas según el veredicto. Esta página muestra un controlador frontal en PHP plano, añade luego el honeypot, las sondas de escáneres, las alertas de bloqueo, la sincronización con firewalls perimetrales y la IP real del cliente detrás de un borde, y termina con notas para WordPress.

- [Un controlador frontal](#un-controlador-frontal)
- [Honeypot](#honeypot)
- [Sondas de escáneres](#sondas-de-escáneres)
- [Alertas](#alertas)
- [Firewall perimetral](#firewall-perimetral)
- [WordPress](#wordpress)

## Un controlador frontal

Un controlador frontal en PHP plano con los almacenes en SQLite:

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

### Notas

- Los almacenes PDO funcionan con MySQL, MariaDB, PostgreSQL y SQLite; la conexión debe lanzar excepciones en errores (el comportamiento predeterminado desde PHP 8). El prefijo de tabla es el segundo argumento de `Database` (`shieldon_` por defecto).
- Con una caché PSR-16, usa `SimpleCacheCounterStore` para los contadores en su lugar. `VisitorFactory::fromServerRequest()` construye el visitante desde una petición PSR-7, y `Psr18FormPoster` permite que reCAPTCHA y Turnstile verifiquen a través de cualquier cliente PSR-18.
- Pasa un despachador de eventos PSR-14 a `Firewall` y a las acciones para registrar a los visitantes bloqueados o enviar alertas (consulta [Alertas](#alertas)). `Shieldon\Core\Dispatch\EventDispatcher` es uno minimalista si tu plataforma no tiene ninguno. Los almacenes en `Shieldon\Core\Storage` incluyen `PdoLogRepository` para los registros.
- Programa `PruneExpired` (reglas caducadas y registros antiguos) y `PdoCounterStore::prune()` (contadores caducados) en lugar de ejecutarlos en las peticiones, en un único servidor.
- En varios servidores, comparte la base de datos y el almacén de contadores; consulta [Ejecución en varios servidores](several-servers.md).
- Comprueba un veredicto con `$verdict->isAllowed()`; consulta [Extensión](extending.md) para saber por qué.
- Con el filtro de cookie de JavaScript, imprime `$cookieFilter->script($nonce)` en el `<head>` de tus páginas; consulta [La cookie de JavaScript](javascript-cookie.md).

## Honeypot

Crea una sola vez el archivo de trampas con `TrapGenerator` y guárdalo con `TrapFile`, coloca `HoneypotRule` en el pipeline debajo de la regla de IP y de las reglas almacenadas, y proporciona al `Firewall` un `RequestedBans` para guardar los bloqueos que pida la etapa (un argumento con nombre: es el último). Tu enrutador debe enviar la ruta de cada trampa al firewall (cualquier método), y tu compilación debe incluir las rutas en tus scripts (`TrapFile::load()?->traps`, una lista de objetos `Trap` cuyo `path` es la URL; `null` cuando el archivo falta o no se puede usar):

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

Cualquier etapa tuya puede pedir un bloqueo de la misma manera: devuelve `Verdict::deny($reason, ban: BanRequest::for(3600))` (o `BanRequest::forGood()`), y descríbela con `bans: true` para que la comprobación de orden avise cuando se ejecute por encima de una etapa que deja pasar visitantes. `BanRequest::for(3600)->waitingFor(3, 600)` espera la tercera petición de ese tipo de la dirección en 600 segundos; `RequestedBans` las cuenta en el almacén de contadores que le proporciones, y bloquea en la primera si no tiene ninguno.

## Sondas de escáneres

`DefaultCatalogue::groups()` es el catálogo incluido sin los grupos desactivados por defecto (`php_files`); pasa los nombres a omitir en su lugar, o añade tus propios grupos. `ProbeRule` solo comprueba las peticiones que le llegan, así que ejecuta el firewall en cada petición o al menos en aquellas a las que tu enrutador responda con un 404. Pasa un `AppRoutes` (un método: la ruta que responde a la ruta del visitante, o `null`) para que tus rutas prevalezcan sobre los patrones; `StaticAppRoutes` acepta una lista de rutas, escritas como patrones. Mantén ahí las rutas propias de la aplicación y usa las `exceptions` del catálogo para las demás (una página que sirve el servidor web, un enlace antiguo que sigue activo); la petición pasa en ambos casos:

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

## Alertas

Core envía alertas de bloqueo a un webhook de Slack o Discord y a un chat de Telegram mediante cualquier cliente HTTP PSR-18, por ejemplo `composer require guzzlehttp/guzzle` (Guzzle incluye también las factorías PSR-17) o `symfony/http-client` con `nyholm/psr7`. Conéctalo a los eventos del firewall:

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

- Mantén las URL de webhook y el token del bot en tu configuración, fuera de la raíz web: son secretos. Nunca aparecen en lo que lanzan o registran los remitentes, ni en `var_dump()` o `print_r()` sobre ellos, y `serialize()` rechaza los remitentes. Los remitentes los guardan en un `Shieldon\Core\Alerts\Secret`, que se encarga de ello; un remitente propio también puede guardar su secreto en uno.
- El constructor de un remitente lanza `InvalidAlertSetting` (una `InvalidArgumentException`, cuyo `key` nombra el ajuste, como `telegram_bot_token`) cuando su URL, token o id de chat es inválido (una URL `http://`, una URL con nombre de usuario o contraseña, un token con una errata). `AlertChannels::fromSettings()` lo captura: ese canal se omite, el error va al registro de errores de PHP (o a su tercer argumento, un closure `report`), y los demás canales y la petición continúan. Un ajuste vacío o ausente omite su canal silenciosamente; un canal de Telegram con solo uno de sus dos ajustes se notifica. Las demás claves se ignoran, así que puedes pasar todo tu array de configuración, y `telegram_api_base` apunta Telegram hacia tu propio servidor de Bot API o un proxy. Para canales propios, `AlertChannels::build()` recibe un closure por canal, por nombre, y captura igual. El nombre de un canal no debe estar vacío, ser un número ni empezar por `@`; `build()` omite tal canal del mismo modo.
- `AlertComposer` (una zona horaria desconocida), `AlertThrottle` (un `window` o `lookback` menor que uno, un `lookback` mayor que 1000, un `window` multiplicado por `lookback + 1` mayor que 366 días, un `scope` inválido) y `SendBanAlerts` (un tipo desconocido) también lanzan `InvalidAlertSetting`, a propósito, para que una errata nunca se reemplace silenciosamente. Los construyes en cada petición, así que un valor erróneo ahí hace fallar todas las peticiones: pasa constantes, como arriba, y cuando los valores vengan de ajustes de tus usuarios, valídalos primero o constrúyelos dentro de un `try` recurriendo a los valores predeterminados.
- `kinds` toma por defecto únicamente bloqueos permanentes (`BanEscalated`), como en 2.x. Acepta casos de `AlertKind` o sus valores, los nombres que usa `config/shieldon.php` (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`), de modo que un archivo de configuración puede listarlos como cadenas.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` envía la alerta de cada bloqueo mientras la petición espera, de modo que una oleada de bloqueos ralentizaría el sitio e inundaría los canales. Úsalo solo para tipos que una oleada no pueda provocar, como `ManualBan` únicamente.
- Con el limitador de frecuencia, un bloqueo envía como máximo dos mensajes por canal (el resumen de ventanas anteriores y después su propia alerta), así que la petición que lo causó espera en el peor caso alrededor de 2 × canales × el tiempo de espera del cliente. Mantén el tiempo de espera corto, o envía las alertas después de la respuesta (abajo). Sin ningún canal configurado, las alertas no hacen nada y no tocan ningún almacén.
- El limitador cuenta en el `CounterStore`, así que todo trabajador PHP que lo comparta comparte el límite. Las ventanas son fijas y siguen al reloj (10:00, 10:10, ...), no al primer bloqueo, de modo que dos alertas a ambos lados de un límite pueden llegar con menos de un segundo de diferencia. Las cuentas se guardan por duración de ventana, así que al cambiar `window`, los resúmenes que aún esperaban bajo la duración anterior se descartan. Dos listeners sobre un mismo almacén también comparten sus cuentas, por lo que solo uno de ellos enviaría alertas: da a cada `AlertThrottle` su propio `scope`, como `scope: 'security'`. El resumen de una ventana sale con la primera alerta de una ventana posterior; para enviarlo incluso cuando no siga ningún bloqueo, llama a `$alerts->flush()` desde una tarea programada al menos una vez por ventana. Construye el `SendBanAlerts` de la tarea igual que en las peticiones, con el mismo almacén, el mismo `window`, `scope` y `kinds`, por ejemplo desde un único archivo de arranque compartido: las cuentas tienen clave por `scope` y ventana, así que una tarea construida de otro modo no encuentra nada y los resúmenes se descartan sin aviso. Un resumen espera seis ventanas (una hora) para ello; ajusta `lookback` en `AlertThrottle` para conservarlo más tiempo. Con `PdoCounterStore` solo un trabajador envía la primera alerta de una ventana y cada resumen; con `SimpleCacheCounterStore`, que lee y luego escribe, dos trabajadores de vez en cuando envían ambos una, y una cuenta puede quedar corta. Cuando falla el almacén, no se envía ninguna alerta (enviar sin el conteo podría inundar los canales); el fallo se registra.
- No se reintenta nada. El limitador cuenta una alerta antes de enviarla, así que cuando falla la primera alerta de una ventana, su resumen sigue diciendo «N more», y un resumen que falla no vuelve a enviarse. El fallo se registra, y los registros del firewall listan cada bloqueo.
- Un canal que falla no detiene a los demás, y no se lanza nada hacia la petición: los fallos van al registro de errores de PHP, o al closure `report` que pases (`fn (Throwable $e, string $channel) => ...`; el almacén del limitador y el escritor informan como `@throttle` y `@writer`, razón por la cual el nombre de un canal no puede empezar por `@`). Un fallo nombra el canal y lo que respondió el servicio («Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found»). El registro de errores solo cita los mensajes propios de Core; para cualquier otra cosa, como la excepción de un cliente HTTP de tu propio remitente que pueda citar una URL, nombra únicamente la clase. Con un logger PSR-3, pasa un closure que registre el mismo texto seguro, `Shieldon\Core\Alerts\AlertLog::describe($e)`, en lugar de `$e->getMessage()`: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Para comprobar los canales, envía un mensaje de prueba: `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` devuelve el fallo de cada canal, o `null` cuando se entregó.
- El argumento `url` de `AlertComposer` añade la dirección de tu sitio a la línea «Site» («Shop (https://shop.example)»), pero no al asunto.
- Para redactar las alertas a tu manera, pasa `messages` a `AlertComposer`, con las claves de `AlertComposer::MESSAGES` (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...), o un closure que las devuelva, invocado solo cuando se redacta una alerta; o implementa `Shieldon\Core\Contracts\AlertWriter`.
- Los mensajes son texto plano en todas partes: Slack los recibe como bloques de texto plano, Discord con su Markdown escapado, Telegram sin formato, de modo que un `*` o `_` en el nombre de tu sitio se muestra tal cual.
- Para otro servicio, implementa `Shieldon\Core\Contracts\AlertSender` y añádelo a `AlertChannels`. Para publicar a través de otro cliente HTTP, implementa `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` acepta tu propio servidor Bot API o un proxy como cuarto argumento, `apiBase`. Pon las credenciales de un proxy en el cliente HTTP, no en la URL, que el remitente rechaza si las incluye.
- Discord no menciona a nadie, diga lo que diga el texto. Telegram no tiene tal interruptor: un `@username` en el nombre de tu sitio o en tus propios mensajes notifica a ese miembro del chat.

### Envío de alertas después de la respuesta

Para evitar por completo que el visitante espere a los canales, retén los eventos de bloqueo con `DeferredAlerts` y envía sus alertas una vez enviada la respuesta. Bajo PHP-FPM, `fastcgi_finish_request()` termina primero la respuesta; el trabajador sigue ocupado hasta que se envían las alertas, así que el tiempo de espera del cliente sigue importando:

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

La función de cierre también se ejecuta después de `exit`, así que la página de bloqueo del firewall sale primero.

## Firewall perimetral

Los bloqueos permanentes pueden enviarse a una lista de IP de Cloudflare, conjuntos de IP de AWS WAF, grupos de direcciones de Google Cloud Armor o reglas personalizadas de Azure WAF (Front Door o Application Gateway), de modo que esos clientes sean descartados en el borde antes de llegar a tu servidor. `EdgeSync` reconcilia: cada ejecución lee la lista, la compara con los bloqueos permanentes activos y aplica la diferencia, así que los bloqueos levantados y caducados salen de la lista, y una ejecución fallida o una edición manual se corrigen en la siguiente. Dale a Shieldon una lista propia, bloqueada por una regla WAF; [Firewalls perimetrales](edge-firewalls.md) explica la configuración de cada proveedor, sus claves de ajuste (`aws_*`, `google_*`, `azure_*` junto a las `cloudflare_*` de abajo), los permisos mínimos a conceder y los límites, y [EDGE.md](../../3.x/design/EDGE.md) el diseño. No se necesita ningún SDK en la nube. Ejecútalo desde cron, por ejemplo cada cinco minutos, con los mismos `$config` y `$rules` que tu controlador frontal:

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

- Solo se envían los bloqueos permanentes: bloqueos manuales, bloqueos escalados y bloqueos que una etapa solicitó sin caducidad (`DesiredBlocklist::pushes()`); los bloqueos temporales permanecen en el firewall, cuyo CAPTCHA los levanta, igual que los bloqueos de una etapa con caducidad, como el día del honeypot. Las direcciones privadas, loopback, de documentación y otras de propósito especial nunca se envían, ni nada en `neverBlock` o `allowed`; pasa `isTrustedBot: $trustedBotRule->isVerified(...)` para mantener también fuera de la lista a los rastreadores de confianza.
- `run()` nunca lanza excepciones: el resultado de cada proveedor indica qué cambió y, en caso de fallo, por qué, con las credenciales redactadas. Nada de esto se ejecuta en la ruta de las peticiones, así que una caída en el borde nunca ralentiza tu sitio.
- Ejecuta una sola sincronización a la vez por lista.

### La IP real del cliente detrás de un borde

Detrás de un borde, construye el visitante con `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (o `Aws`, `Google`, `Azure`) en lugar de los proxies de confianza de arriba. Lee la cabecera del borde únicamente cuando la conexión procede de los rangos publicados del borde o de los proxies que enumeres; consulta [Firewalls perimetrales](edge-firewalls.md) para ver la cabecera y los rangos de cada preajuste. Los rangos vienen incluidos con Shieldon. Para usar unos más recientes, pasa `EdgeRanges::load($edge, $directory)` como su `ranges`, leídos desde archivos actualizados; `EdgeRanges::write()` escribe uno (atómicamente), y lo mismo hace `php artisan shieldon:edge-ranges --path=<dir>` donde Laravel esté disponible. Los archivos son por servidor: actualízalos en cada uno o guarda el directorio en almacenamiento compartido ([Ejecución en varios servidores](several-servers.md)).

## WordPress

Ejecuta el mismo código desde un plugin de uso obligatorio (`wp-content/mu-plugins/shieldon.php`), de modo que se ejecute antes que otros plugins y temas. Construye la conexión `PDO` a partir de `DB_HOST`, `DB_NAME`, `DB_USER` y `DB_PASSWORD`, pasa `$wpdb->prefix.'shieldon_'` como prefijo de tabla, crea las tablas al activar el plugin y excluye `wp-admin` y `wp-cron.php` si tus propios inicios de sesión nunca deben ser desafiados. Usa `wp_die()` con un código de estado en lugar de `exit` para mostrar las páginas con el estilo del sitio. Para las alertas, pasa el nombre del sitio, su zona horaria y las traducciones a `AlertComposer`. WordPress guarda el nombre escapado en HTML («Terry&#039;s Blog»), y las alertas son texto plano, así que decodifícalo. El firewall se ejecuta antes de `init`, cuando WordPress 6.7 y posteriores advierten sobre cargar traducciones y pueden no tenerlas aún, así que pasa las traducciones como un closure, invocado cuando se redacta una alerta, y mantén el inglés hasta que se haya ejecutado `init`:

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

Los bloqueos que realiza el firewall mientras inspecciona la petición ocurren antes de `init`, así que sus alertas salen en inglés; los bloqueos manuales desde tus pantallas de administración y los resúmenes enviados desde WP-Cron salen traducidos.

### Resúmenes de alertas desde WP-Cron

Llama a `$alerts->flush()` desde un evento de WP-Cron en un intervalo personalizado no mayor que la ventana del limitador, con `$alerts` construido por el mismo código que en las vistas de página (el mismo almacén, `window`, `scope` y `kinds`). WP-Cron se ejecuta en las vistas de página, así que en un sitio con poco tráfico un resumen puede llegar tarde; uno que espere más que el `lookback` del limitador (una hora por defecto) se descarta, así que súbelo, o ejecuta `wp-cron.php` desde el cron del sistema si tu sitio puede pasar tanto tiempo sin una visita.

## Véase también

- [Cómo funciona](how-it-works.md): las etapas y veredictos.
- [Extensión](extending.md): tus propias etapas.
- [Ejecución en varios servidores](several-servers.md).
