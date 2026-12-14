# Без Laravel

[Вся документация](README.md)

Пакет `Shieldon\Core` требует только PHP и интерфейсы PSR, поэтому Shieldon работает также в WordPress и любом другом PHP-приложении. Вы сами собираете этапы, хранилища и объект `Firewall`, а затем обрабатываете вынесенный вердикт. На этой странице сначала показан фронт-контроллер на чистом PHP, затем добавляются ловушка honeypot, пробы сканеров, оповещения о блокировках, синхронизация с пограничным межсетевым экраном и определение реального IP-адреса клиента за ним, а в завершение приведены заметки для WordPress.

- [Фронт-контроллер](#фронт-контроллер)
- [Ловушка Honeypot](#ловушка-honeypot)
- [Пробы сканеров](#пробы-сканеров)
- [Оповещения](#оповещения)
- [Пограничный межсетевой экран](#пограничный-межсетевой-экран)
- [WordPress](#wordpress)

## Фронт-контроллер

Фронт-контроллер на чистом PHP с хранилищами в SQLite:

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

### Примечания

- Хранилища PDO работают с MySQL, MariaDB, PostgreSQL и SQLite; подключение должно выбрасывать исключения при ошибках (поведение по умолчанию начиная с PHP 8). Префикс таблиц передаётся вторым аргументом конструктора `Database` (по умолчанию `shieldon_`).
- При наличии кэша PSR-16 вместо этого можно использовать `SimpleCacheCounterStore` для счётчиков. `VisitorFactory::fromServerRequest()` создаёт объект посетителя из запроса PSR-7, а `Psr18FormPoster` позволяет reCAPTCHA и Turnstile выполнять проверку через любой клиент PSR-18.
- Передайте диспетчер событий PSR-14 в `Firewall` и действия, чтобы вести журнал заблокированных посетителей или отправлять оповещения (см. [Оповещения](#оповещения)). Если на вашей платформе нет диспетчера событий, используйте минимальную реализацию `Shieldon\Core\Dispatch\EventDispatcher`. В `Shieldon\Core\Storage` также входит `PdoLogRepository` для хранения журналов.
- Запускайте `PruneExpired` (истёкшие правила и старые записи журнала) и `PdoCounterStore::prune()` (истёкшие счётчики) по расписанию на одном сервере, а не при обработке пользовательских запросов.
- При работе на нескольких серверах используйте общую базу данных и общее хранилище счётчиков; см. [Работа на нескольких серверах](several-servers.md).
- Проверяйте вердикт через `$verdict->isAllowed()`; почему это важно, см. в разделе [Расширение функциональности](extending.md).
- При использовании фильтра JavaScript cookie выводите `$cookieFilter->script($nonce)` в `<head>` ваших страниц; см. [JavaScript cookie](javascript-cookie.md).

## Ловушка Honeypot

Создайте файл ловушек один раз с помощью `TrapGenerator` и сохраните его через `TrapFile`, добавьте `HoneypotRule` в конвейер после правила IP и хранилища правил, а также передайте в `Firewall` объект `RequestedBans` для сохранения блокировок, которые запрашивает этап (именованный аргумент — он последний в конструкторе). Ваш маршрутизатор должен направлять путь каждой ловушки на межсетевой экран (для любого HTTP-метода), а этап сборки должен вставлять эти пути в ваши скрипты (`TrapFile::load()?->traps` — список объектов `Trap`, свойство `path` которых содержит URL; `null`, если файл отсутствует или повреждён):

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

Любой ваш собственный этап может запрашивать блокировку таким же образом: верните `Verdict::deny($reason, ban: BanRequest::for(3600))` (или `BanRequest::forGood()`) и опишите этап с `bans: true`, чтобы проверка порядка предупреждала, если этап стоит выше этапов, пропускающих посетителей. `BanRequest::for(3600)->waitingFor(3, 600)` ждёт третьего такого запроса с этого адреса в течение 600 секунд; `RequestedBans` подсчитывает их в переданном хранилище счётчиков, а без него блокирует с первого запроса.

## Пробы сканеров

`DefaultCatalogue::groups()` возвращает встроенный каталог без групп, отключённых по умолчанию (`php_files`); передайте названия групп, которые нужно исключить, либо добавьте собственные группы. `ProbeRule` проверяет только те запросы, которые доходят до него, поэтому запускайте межсетевой экран на каждом запросе или хотя бы на тех, на которые маршрутизатор отвечает кодом 404. Передайте объект `AppRoutes` (один метод: маршрут, отвечающий на путь посетителя, или `null`), чтобы маршруты вашего приложения имели приоритет над шаблонами каталога; `StaticAppRoutes` принимает список путей в виде шаблонов. Храните собственные пути приложения там, а для остальных случаев (страница, которую отдаёт веб-сервер, или сохранённая старая ссылка) используйте параметр `exceptions` каталога — запрос пропускается в обоих случаях:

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

## Оповещения

Ядро Core отправляет оповещения о блокировках на вебхук Slack или Discord и в чат Telegram через любой HTTP-клиент PSR-18 — например, `composer require guzzlehttp/guzzle` (Guzzle также включает фабрики PSR-17) или `symfony/http-client` вместе с `nyholm/psr7`. Подключите отправку к событиям межсетевого экрана:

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

- Храните URL вебхуков и токен бота в вашей конфигурации за пределами корневого каталога веб-сервера: это секреты. Они никогда не появляются ни в исключениях и логах отправителей, ни в выводе `var_dump()` и `print_r()`, а `serialize()` отклоняется отправителями. Отправители хранят секреты в объекте `Shieldon\Core\Alerts\Secret`, который обеспечивает такое поведение; ваш собственный отправитель тоже может использовать его для своих секретов.
- Конструктор отправителя выбрасывает `InvalidAlertSetting` (подкласс `InvalidArgumentException`, чьё свойство `key` называет параметр, например `telegram_bot_token`), если URL, токен или идентификатор чата заданы некорректно (URL с `http://`, URL с именем пользователя или паролем, токен с опечаткой). `AlertChannels::fromSettings()` перехватывает это исключение: соответствующий канал исключается, ошибка записывается в журнал ошибок PHP (или передаётся третьему аргументу — замыканию `report`), а остальные каналы и сам запрос продолжают работу. Пустое или отсутствующее значение отключает канал без сообщений об ошибке; для Telegram, если задан только один из двух параметров, это фиксируется в отчёте. Прочие ключи игнорируются, поэтому можно передать весь массив конфигурации целиком, а ключ `telegram_api_base` направляет Telegram на ваш собственный сервер Bot API или прокси. Для собственных каналов используйте `AlertChannels::build()`, который принимает по замыканию на канал (по его имени) и перехватывает ошибки аналогично. Имя канала не может быть пустым, числом или начинаться с `@`; `build()` исключает такой канал точно так же.
- `AlertComposer` (неизвестный часовой пояс), `AlertThrottle` (значение `window` или `lookback` меньше единицы, `lookback` больше 1000, произведение `window` на `lookback + 1` дольше 366 дней, некорректный `scope`) и `SendBanAlerts` (неизвестный тип) тоже выбрасывают `InvalidAlertSetting` — намеренно, чтобы опечатка никогда не подменялась значением по умолчанию незаметно. Поскольку вы создаёте их при каждом запросе, неверное значение здесь приведёт к сбою каждого запроса: передавайте константы, как показано выше, а если значения поступают из пользовательских настроек, проверяйте их заранее или оборачивайте создание в `try` с откатом к значениям по умолчанию.
- `kinds` по умолчанию включает только постоянные блокировки (`BanEscalated`), как в 2.x. Принимаются как элементы `AlertKind`, так и их строковые значения, используемые в `config/shieldon.php` (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`), чтобы их можно было перечислять в файле конфигурации в виде строк.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` отправляет оповещение для каждой блокировки во время ожидания запроса, поэтому шквал блокировок замедлит сайт и завалит каналы сообщениями. Используйте этот вариант только для типов, которые не может вызвать массовый поток запросов — например, исключительно для `ManualBan`.
- При включённом троттлинге блокировка отправляет не более двух сообщений на канал (сводку за предыдущие окна, а затем собственное оповещение), поэтому вызвавший её запрос ждёт в худшем случае около `2 × число каналов × таймаут клиента`. Делайте таймаут коротким или отправляйте оповещения уже после отдачи ответа (см. ниже). Если не настроен ни один канал, оповещения не выполняют никакой работы и не обращаются к хранилищу.
- Троттлинг ведёт подсчёт в `CounterStore`, поэтому все воркеры PHP, разделяющие это хранилище, делят общий лимит. Окна фиксированы и привязаны к часам (10:00, 10:10, ...), а не к первой блокировке, поэтому два оповещения по разные стороны границы окна могут прийти с интервалом меньше секунды. Счётчики хранятся раздельно по длительности окна, поэтому при изменении `window` сводки, всё ещё ожидавшие под старой длительностью, отбрасываются. Два слушателя на одном хранилище также делят счётчики между собой, из-за чего оповестить сможет только один из них: задайте каждому `AlertThrottle` собственный `scope`, например `scope: 'security'`. Сводка за окно отправляется вместе с первым оповещением следующего окна; чтобы отправлять её даже тогда, когда новых блокировок нет, вызывайте `$alerts->flush()` из задания по расписанию не реже одного раза за окно. Создавайте `SendBanAlerts` в задании точно так же, как и при обработке запросов — с тем же хранилищем, тем же `window`, `scope` и `kinds`, например через общий файл инициализации: ключи счётчиков зависят от `scope` и `window`, поэтому иначе сконфигурированное задание ничего не найдёт, и сводки будут тихо отброшены. Сводка ожидает отправки в течение шести окон (по умолчанию один час); задайте `lookback` в `AlertThrottle`, чтобы хранить её дольше. При использовании `PdoCounterStore` первое оповещение окна и каждую сводку отправляет строго один воркер; с `SimpleCacheCounterStore`, который сначала читает, а затем записывает, два воркера изредка могут отправить сообщение одновременно, а счётчик может оказаться заниженным. При сбое хранилища оповещение не отправляется (отправка без учёта счётчика могла бы привести к флуду в каналах), а сбой записывается в журнал.
- Повторные попытки не выполняются. Троттлинг засчитывает оповещение ещё до его отправки, поэтому если первое оповещение окна не удалось доставить, в сводке всё равно будет указано «N more», а не доставленная сводка повторно не отправляется. Ошибка записывается в журнал, а в логах межсетевого экрана сохраняются все блокировки.
- Сбой одного канала не останавливает остальные, и в обработку запроса никакие исключения не выбрасываются: ошибки уходят в журнал ошибок PHP или в переданное замыкание `report` (`fn (Throwable $e, string $channel) => ...`; хранилище троттлинга и генератор текста передают ошибки как `@throttle` и `@writer`, поэтому имя канала не может начинаться с `@`). В описании сбоя указывается канал и ответ сервиса («Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found»). В журнал ошибок попадают только собственные сообщения Core; во всех остальных случаях, например при исключении HTTP-клиента в вашем собственном отправителе (которое может содержать URL), логируется только имя класса исключения. При использовании логгера PSR-3 передайте замыкание, которое записывает тот же безопасный текст — `Shieldon\Core\Alerts\AlertLog::describe($e)` вместо `$e->getMessage()`: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Чтобы проверить каналы, отправьте тестовое сообщение: `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` возвращает ошибку по каждому каналу либо `null` при успешной доставке.
- Аргумент `url` у `AlertComposer` добавляет адрес вашего сайта в строку «Site» (`Shop (https://shop.example)`), но не в тему сообщения.
- Чтобы изменить формулировки оповещений под себя, передайте массив `messages` в `AlertComposer` с теми же ключами, что и в `AlertComposer::MESSAGES` (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...), либо замыкание, возвращающее этот массив (вызывается только при фактическом составлении оповещения), либо реализуйте `Shieldon\Core\Contracts\AlertWriter`.
- Везде отправляется обычный текст: Slack получает его как текстовые блоки, Discord — с экранированием Markdown, Telegram — без форматирования, поэтому символы `*` или `_` в названии сайта отображаются как есть.
- Для интеграции с другим сервисом реализуйте `Shieldon\Core\Contracts\AlertSender` и добавьте отправитель в `AlertChannels`. Для отправки через другой HTTP-клиент реализуйте `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` принимает адрес вашего собственного сервера Bot API или прокси четвёртым аргументом `apiBase`. Учётные данные прокси указывайте в настройках HTTP-клиента, а не в URL — отправитель отклоняет URL с учётными данными.
- Discord никого не упоминает (не делает ping), что бы ни содержалось в тексте. У Telegram такого переключателя нет: `@username` в названии сайта или в ваших сообщениях отправит уведомление этому участнику чата.

### Отправка оповещений после ответа

Чтобы посетитель вообще не ждал ответа от каналов оповещения, сохраняйте события блокировки с помощью `DeferredAlerts` и отправляйте оповещения после выдачи HTTP-ответа. В PHP-FPM функция `fastcgi_finish_request()` сначала завершает отправку ответа клиенту; воркер остаётся занятым до завершения отправки оповещений, поэтому таймаут клиента по-прежнему важен:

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

Функция завершения (`shutdown`) выполняется и после `exit`, поэтому страница блокировки от межсетевого экрана уходит клиенту первой.

## Пограничный межсетевой экран

Постоянные блокировки можно автоматически передавать в список IP-адресов Cloudflare, наборы IP в AWS WAF, группы адресов Google Cloud Armor или пользовательские правила Azure WAF (Front Door или Application Gateway), чтобы отсекать таких клиентов на пограничном уровне ещё до того, как трафик дойдёт до вашего сервера. `EdgeSync` работает методом сверки: каждый запуск считывает список у провайдера, сравнивает его с активными постоянными блокировками и применяет разницу, поэтому снятые и истёкшие блокировки удаляются из списка, а последствия сбоя или ручных правок исправляются следующим запуском. Выделите для Shieldon отдельный список, заблокированный одним правилом WAF; в разделе [Пограничные межсетевые экраны](edge-firewalls.md) описаны настройка каждого провайдера, ключи конфигурации (`aws_*`, `google_*`, `azure_*` наряду с `cloudflare_*` ниже), минимально необходимые права доступа и лимиты, а в документе [EDGE.md](../../3.x/design/EDGE.md) — архитектура решения. Никакой облачный SDK не требуется. Запускайте скрипт из cron, например каждые пять минут, с теми же `$config` и `$rules`, что и во фронт-контроллере:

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

- Передаются только постоянные блокировки: ручные блокировки, эскалированные блокировки и блокировки, запрошенные этапом без срока действия (`DesiredBlocklist::pushes()`); временные блокировки остаются на стороне межсетевого экрана приложения, где их можно снять через CAPTCHA, как и блокировки от этапов с заданным сроком (например, суточная блокировка от honeypot). Частные, локальные (loopback), документационные и прочие адреса специального назначения никогда не отправляются, как и адреса из `neverBlock` или `allowed`; передайте `isTrustedBot: $trustedBotRule->isVerified(...)`, чтобы не добавлять в список и доверенных краулеров.
- `run()` никогда не выбрасывает исключений: результат по каждому провайдеру содержит сведения о внесённых изменениях, а при ошибке — её причину со скрытыми учётными данными. На пути обработки пользовательских запросов здесь ничего не выполняется, поэтому сбой на стороне пограничного провайдера никогда не замедлит ваш сайт.
- Для каждого списка запускайте не более одной синхронизации одновременно.

### Реальный IP клиента за пограничным экраном

При работе за пограничным сервисом создавайте объект посетителя через `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (либо `Aws`, `Google`, `Azure`) вместо обычного списка доверенных прокси выше. Заголовок пограничного сервиса читается только тогда, когда соединение пришло из опубликованных диапазонов адресов этого провайдера или от перечисленных вами прокси; используемый заголовок и диапазоны для каждого пресета описаны в разделе [Пограничные межсетевые экраны](edge-firewalls.md). Начальные диапазоны поставляются вместе с Shieldon. Чтобы использовать более свежие данные, передайте `EdgeRanges::load($edge, $directory)` в параметре `ranges`, считываемом из обновляемых файлов; метод `EdgeRanges::write()` записывает такой файл (атомарно), и то же самое делает команда `php artisan shieldon:edge-ranges --path=<dir>` там, где доступен Laravel. Файлы локальны для каждого сервера: обновляйте их на каждом сервере либо храните каталог на общем сетевом диске ([Работа на нескольких серверах](several-servers.md)).

## WordPress

Запускайте тот же код из обязательного плагина (`wp-content/mu-plugins/shieldon.php`), чтобы он отрабатывал раньше остальных плагинов и тем. Сформируйте подключение `PDO` из `DB_HOST`, `DB_NAME`, `DB_USER` и `DB_PASSWORD`, передайте `$wpdb->prefix.'shieldon_'` как префикс таблиц, создайте таблицы при активации плагина и исключите `wp-admin` и `wp-cron.php`, если ваши собственные формы входа не должны проходить проверку. Используйте `wp_die()` с кодом состояния вместо `exit`, чтобы страницы отображались в оформлении сайта. Для оповещений передайте в `AlertComposer` название сайта, часовой пояс и переводы. WordPress хранит название сайта с HTML-экранированием (`"Terry&#039;s Blog"`), а оповещения используют обычный текст, поэтому декодируйте его. Межсетевой экран запускается до хука `init` — в момент, когда WordPress 6.7 и новее выдают предупреждение при загрузке переводов, а сами переводы могут быть ещё не готовы, — поэтому передавайте переводы замыканием, которое вызывается только при формировании оповещения, а до наступления `init` оставляйте английский язык:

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

Блокировки, которые межсетевой экран выносит при проверке запроса, происходят до `init`, поэтому их оповещения отправляются на английском; ручные блокировки из админки и сводки, отправляемые из WP-Cron, переводятся.

### Сводки оповещений из WP-Cron

Вызывайте `$alerts->flush()` из события WP-Cron с пользовательским интервалом, не превышающим окно троттлинга, создавая `$alerts` тем же кодом, что и при обработке просмотров страниц (с тем же хранилищем, `window`, `scope` и `kinds`). WP-Cron запускается при посещениях страниц, поэтому на малопосещаемом сайте сводка может прийти с задержкой; сводка, прождавшая дольше параметра `lookback` троттлинга (по умолчанию один час), отбрасывается, поэтому увеличьте его либо запускайте `wp-cron.php` через системный cron, если сайт может оставаться без посетителей так долго.

## См. также

- [Как это работает](how-it-works.md): этапы и вердикты.
- [Расширение функциональности](extending.md): создание собственных этапов.
- [Работа на нескольких серверах](several-servers.md).
