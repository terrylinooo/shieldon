# Sem Laravel

[Toda a documentação](README.md)

`Shieldon\Core` precisa apenas do PHP e de interfaces PSR, portanto o
Shieldon também roda no WordPress ou em qualquer aplicação PHP. Você
monta os estágios, os stores e o `Firewall` por conta própria, e então
age sobre o veredicto. Esta página mostra um front controller em PHP
puro, depois adiciona o honeypot, as sondas de varredura, alertas de
banimento, a sincronização do firewall de borda e o IP real do cliente
atrás de uma borda, e termina com observações para WordPress.

- [Um front controller](#um-front-controller)
- [Honeypot](#honeypot)
- [Sondas de varredura](#sondas-de-varredura)
- [Alertas](#alertas)
- [Firewall de borda](#firewall-de-borda)
- [WordPress](#wordpress)

## Um front controller

Um front controller em PHP puro com os stores em SQLite:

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

### Observações

- Os stores PDO funcionam com MySQL, MariaDB, PostgreSQL e SQLite; a
  conexão deve lançar exceções em caso de erro (o padrão desde o PHP 8).
  O prefixo das tabelas é o segundo argumento de `Database` (`shieldon_`
  por padrão).
- Com um cache PSR-16, use `SimpleCacheCounterStore` para os contadores.
  `VisitorFactory::fromServerRequest()` constrói o visitante a partir de
  uma requisição PSR-7, e `Psr18FormPoster` permite que o reCAPTCHA e o
  Turnstile façam a verificação por qualquer cliente PSR-18.
- Passe um despachante de eventos PSR-14 para `Firewall` e para as ações
  para registrar visitantes bloqueados ou enviar alertas (veja
  [Alertas](#alertas)). `Shieldon\Core\Dispatch\EventDispatcher` é uma
  implementação mínima caso sua plataforma não possua uma. Os stores em
  `Shieldon\Core\Storage` incluem `PdoLogRepository` para os logs.
- Agende `PruneExpired` (regras expiradas e logs antigos) e
  `PdoCounterStore::prune()` (contadores expirados) em vez de executá-los
  nas requisições, em um único servidor.
- Em vários servidores, compartilhe o banco de dados e o store de
  contadores; veja [Executando em vários servidores](several-servers.md).
- Teste um veredicto com `$verdict->isAllowed()`; veja
  [Estendendo o Shieldon](extending.md) para entender o motivo.
- Com o filtro de cookie JavaScript, imprima
  `$cookieFilter->script($nonce)` no `<head>` das suas páginas; veja
  [O cookie JavaScript](javascript-cookie.md).

## Honeypot

Gere o arquivo de armadilhas uma vez com `TrapGenerator` e salve-o com
`TrapFile`, coloque `HoneypotRule` no pipeline abaixo da regra de IP e
das regras armazenadas, e forneça ao `Firewall` um `RequestedBans` para
armazenar os banimentos que o estágio solicitar (um argumento nomeado: é o
último). Seu roteador deve enviar o caminho de cada armadilha ao firewall
(qualquer método), e seu build deve incluir os caminhos nos seus scripts
(`TrapFile::load()?->traps`, uma lista de objetos `Trap` cujo `path` é a
URL; `null` quando o arquivo está ausente ou inutilizável):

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

Qualquer estágio seu pode solicitar um banimento da mesma forma: retorne
`Verdict::deny($reason, ban: BanRequest::for(3600))` (ou
`BanRequest::forGood()`), e descreva-o com `bans: true` para que a
verificação de ordem avise quando ele estiver acima de um estágio que
deixa visitantes passarem. `BanRequest::for(3600)->waitingFor(3, 600)`
aguarda a terceira requisição desse tipo vinda do endereço em até 600
segundos; `RequestedBans` as conta no store de contadores que você
fornecer, e bane na primeira quando não houver um store.

## Sondas de varredura

`DefaultCatalogue::groups()` retorna o catálogo embarcado sem os grupos
desativados por padrão (`php_files`); passe os nomes a omitir no lugar,
ou adicione seus próprios grupos. `ProbeRule` verifica apenas as
requisições que chegam até ele, portanto execute o firewall em toda
requisição ou, no mínimo, naquelas em que seu roteador responde com 404.
Passe um `AppRoutes` (um método: a rota que responde ao caminho do
visitante, ou `null`) para deixar suas rotas prevalecerem sobre os
padrões; `StaticAppRoutes` recebe uma lista de caminhos, escritos como
padrões. Mantenha lá os caminhos próprios da aplicação e use `exceptions`
do catálogo para os demais (uma página servida pelo servidor web, um
link antigo mantido ativo); a requisição passa em ambos os casos:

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

O Core envia alertas de banimento para um webhook do Slack ou do Discord
e para um chat do Telegram por qualquer cliente HTTP PSR-18, por exemplo
`composer require guzzlehttp/guzzle` (o Guzzle também traz as factories
PSR-17) ou `symfony/http-client` com `nyholm/psr7`. Conecte-o aos eventos
do firewall:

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

- Mantenha as URLs de webhook e o token do bot na sua configuração, fora
  da raiz web: eles são segredos. Eles nunca aparecem no que os
  remetentes lançam ou registram em log, nem em `var_dump()` ou
  `print_r()` deles, e `serialize()` recusa os remetentes. Os remetentes
  os guardam em um `Shieldon\Core\Alerts\Secret`, que faz isso; um
  remetente próprio seu também pode guardar seu segredo em um.
- O construtor de um remetente lança `InvalidAlertSetting` (uma
  `InvalidArgumentException`, cujo `key` nomeia a configuração, como
  `telegram_bot_token`) quando a URL, o token ou o ID do chat está mal
  formado (uma URL `http://`, uma URL com nome de usuário ou senha, um
  token com erro de digitação). `AlertChannels::fromSettings()` captura
  isso: o canal é deixado de fora, o erro vai para o log de erros do PHP
  (ou para o seu terceiro argumento, uma closure `report`), e os demais
  canais e a requisição seguem normalmente. Uma configuração vazia ou
  ausente deixa seu canal de fora silenciosamente; um canal do Telegram
  com apenas uma de suas duas configurações é relatado. Outras chaves são
  ignoradas, então você pode passar todo o seu array de configuração, e
  `telegram_api_base` aponta o Telegram para o seu próprio servidor Bot
  API ou um proxy. Para canais próprios, `AlertChannels::build()` recebe
  uma closure por canal, pelo nome, e captura da mesma forma. O nome de
  um canal não pode ser vazio, um número nem começar com `@`; `build()`
  deixa esse canal de fora da mesma maneira.
- `AlertComposer` (um fuso horário desconhecido), `AlertThrottle` (um
  `window` ou `lookback` menor que um, um `lookback` acima de 1000, um
  `window` multiplicado por `lookback + 1` maior que 366 dias, um
  `scope` mal formado) e `SendBanAlerts` (um tipo desconhecido) também
  lançam `InvalidAlertSetting`, propositalmente, para que um erro de
  digitação nunca seja substituído silenciosamente. Você os constrói a
  cada requisição, então um valor inválido ali faz todas as requisições
  falharem: passe constantes, como acima, e quando os valores vierem das
  configurações dos seus usuários, valide-os primeiro ou construa-os
  dentro de um `try` com fallback para os padrões.
- `kinds` tem como padrão apenas banimentos permanentes (`BanEscalated`),
  como na versão 2.x. Ele aceita casos de `AlertKind` ou seus valores, os
  nomes que `config/shieldon.php` usa (`'ban_escalated'`,
  `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`,
  `'stage_ban'`), de modo que um arquivo de configuração pode listá-los
  como strings.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])`
  envia o alerta de cada banimento enquanto a requisição aguarda, então
  uma enxurrada de banimentos deixaria o site lento e inundaria os
  canais. Use-o apenas para tipos que uma enxurrada não pode causar,
  como `ManualBan` sozinho.
- Com o throttle, um banimento envia no máximo duas mensagens por canal
  (o resumo das janelas anteriores e, depois, o próprio alerta), então a
  requisição que o causou espera, no pior caso, cerca de 2 × canais × o
  timeout do cliente. Mantenha o timeout curto ou envie os alertas após
  a resposta (abaixo). Sem nenhum canal configurado, os alertas não
  fazem nada e não acessam nenhum store.
- O throttle conta no `CounterStore`, então todo worker PHP que o
  compartilha também compartilha o limite. As janelas são fixas e
  seguem o relógio (10:00, 10:10, ...), não o primeiro banimento, portanto
  dois alertas em lados opostos de uma fronteira podem sair com menos de
  um segundo de diferença. As contagens são mantidas por duração de
  janela, então, quando você altera `window`, os resumos que ainda
  aguardam sob a duração antiga são descartados. Dois listeners em um
  mesmo store também compartilham suas contagens, de modo que apenas um
  deles alertaria: dê a cada `AlertThrottle` seu próprio `scope`, como
  `scope: 'security'`. O resumo de uma janela sai com o primeiro alerta
  de uma janela posterior; para enviá-lo mesmo quando nenhum banimento
  se seguir, chame `$alerts->flush()` em uma tarefa agendada ao menos uma
  vez por janela. Construa o `SendBanAlerts` da tarefa como as
  requisições fazem, com o mesmo store, o mesmo `window`, `scope` e
  `kinds`, por exemplo a partir de um arquivo de bootstrap compartilhado:
  as contagens são indexadas por escopo e janela, então uma tarefa
  construída de outro modo não encontra nada e os resumos são
  descartados sem aviso. Um resumo aguarda seis janelas (uma hora) por
  isso; defina `lookback` em `AlertThrottle` para mantê-lo por mais
  tempo. Com `PdoCounterStore`, apenas um worker envia o primeiro alerta
  de uma janela e cada resumo; com `SimpleCacheCounterStore`, que lê e
  depois grava, dois workers de vez em quando enviam um cada, e uma
  contagem pode sair menor. Quando o store falha, nenhum alerta é enviado
  (enviar sem a contagem poderia inundar os canais); a falha é
  registrada em log.
- Nada é tentado novamente. O throttle contabiliza um alerta antes de
  enviá-lo, portanto, quando o primeiro alerta de uma janela falha, o
  resumo ainda diz "N more", e um resumo que falha não é enviado
  novamente. A falha é registrada em log, e os logs do firewall listam
  todos os banimentos.
- Um canal que falha não interrompe os outros, e nada é lançado para
  dentro da requisição: falhas vão para o log de erros do PHP, ou para a
  closure `report` que você passar
  (`fn (Throwable $e, string $channel) => ...`; o store do throttle e o
  escritor relatam como `@throttle` e `@writer`, razão pela qual o nome de
  um canal não pode começar com `@`). Uma falha informa o canal e o que o
  serviço respondeu ("Shieldon could not send an alert through ops:
  Telegram answered with HTTP 400: Bad Request: chat not found"). O log
  de erros só cita as mensagens do próprio Core; para qualquer outra
  coisa, como uma exceção de cliente HTTP de um remetente seu que possa
  citar uma URL, ele registra apenas o nome da classe. Com um logger
  PSR-3, passe uma closure que registre o mesmo texto seguro,
  `Shieldon\Core\Alerts\AlertLog::describe($e)`, em vez de
  `$e->getMessage()`:
  `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Para testar os canais, envie uma mensagem de teste:
  `$channels->send((new AlertComposer)->test(new DateTimeImmutable))`
  retorna a falha de cada canal, ou `null` quando foi entregue.
- O argumento `url` de `AlertComposer` adiciona o endereço do seu site à
  linha "Site" ("Shop (https://shop.example)"), mas não ao assunto.
- Para redigir os alertas do seu jeito, passe `messages` para
  `AlertComposer`, com as chaves como em `AlertComposer::MESSAGES`
  (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...), ou uma
  closure que as retorne, chamada apenas quando um alerta for escrito;
  ou implemente `Shieldon\Core\Contracts\AlertWriter`.
- As mensagens são texto simples em todo lugar: o Slack as recebe como
  blocos de texto simples, o Discord com seu Markdown escapado, o
  Telegram sem formatação, de modo que um `*` ou `_` no nome do seu site
  aparece exatamente como é.
- Para outro serviço, implemente `Shieldon\Core\Contracts\AlertSender` e
  adicione-o a `AlertChannels`. Para enviar por outro cliente HTTP,
  implemente `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` aceita seu próprio servidor Bot API ou um proxy
  como quarto argumento, `apiBase`. Coloque as credenciais de um proxy no
  cliente HTTP, não na URL, que o remetente recusa caso as contenha.
- O Discord não marca ninguém (`@everyone`/`@here`/usuários), diga o
  texto o que disser. O Telegram não possui essa chave: um `@username` no
  nome do seu site ou nas suas próprias mensagens notifica esse membro
  do chat.

### Enviando alertas após a resposta

Para evitar que o visitante espere pelos canais, retenha os eventos de
banimento com `DeferredAlerts` e envie os alertas assim que a resposta
sair. Sob PHP-FPM, `fastcgi_finish_request()` encerra a resposta
primeiro; o worker continua ocupado até os alertas serem enviados,
portanto o timeout do cliente ainda importa:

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

A função de shutdown também roda após `exit`, então a página de
bloqueio do firewall sai primeiro.

## Firewall de borda

Banimentos permanentes podem ser enviados para uma lista de IPs do
Cloudflare, IP sets do AWS WAF, grupos de endereços do Google Cloud
Armor ou regras personalizadas do Azure WAF (Front Door ou Application
Gateway), para que esses clientes sejam descartados na borda antes de
alcançarem seu servidor. `EdgeSync` faz a reconciliação: cada execução lê
a lista, compara com os banimentos permanentes ativos e aplica a
diferença, de modo que banimentos removidos e expirados saem da lista, e
uma execução que falhou ou uma edição manual é corrigida pela próxima.
Dê ao Shieldon uma lista própria, bloqueada por uma regra de WAF;
[Firewalls de borda](edge-firewalls.md) explica a configuração de cada
provedor, suas chaves de configuração (`aws_*`, `google_*`, `azure_*` ao
lado das `cloudflare_*` abaixo), as permissões mínimas a conceder e os
limites, e [EDGE.md](../../3.x/design/EDGE.md) explica o design. Nenhum
SDK de nuvem é necessário. Execute-o pelo cron, por exemplo a cada cinco
minutos, com os mesmos `$config` e `$rules` do seu front controller:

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

- Apenas banimentos permanentes são enviados: banimentos manuais,
  banimentos escalados e banimentos solicitados por um estágio sem
  expiração (`DesiredBlocklist::pushes()`); banimentos temporários ficam
  no firewall, cujo CAPTCHA os remove, assim como banimentos de estágio
  com expiração, como o dia do honeypot. Endereços privados, loopback, de
  documentação e outros de propósito especial nunca são enviados, nem
  nada que esteja em `neverBlock` ou `allowed`; passe
  `isTrustedBot: $trustedBotRule->isVerified(...)` para manter também
  rastreadores confiáveis fora da lista.
- `run()` nunca lança exceções: o resultado de cada provedor informa o
  que mudou e, em caso de falha, o motivo, com as credenciais ocultadas.
  Nada aqui roda no caminho da requisição, então uma indisponibilidade na
  borda nunca deixa seu site lento.
- Execute uma sincronização por vez por lista.

### O IP real do cliente atrás de uma borda

Atrás de uma borda, construa o visitante com
`VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (ou
`Aws`, `Google`, `Azure`) em vez dos proxies confiáveis acima. Ele só
lê o cabeçalho da borda quando a conexão vem das faixas publicadas da
borda ou dos proxies que você listar; veja
[Firewalls de borda](edge-firewalls.md) para o cabeçalho e as faixas de
cada preset. As faixas acompanham o Shieldon. Para usar faixas mais
recentes, passe `EdgeRanges::load($edge, $directory)` em `ranges`, lidas
de arquivos atualizados; `EdgeRanges::write()` grava um arquivo (de
forma atômica), assim como `php artisan shieldon:edge-ranges --path=<dir>`
onde o Laravel estiver disponível. Os arquivos ficam por servidor:
atualize-os em cada um ou mantenha o diretório em armazenamento
compartilhado ([Executando em vários servidores](several-servers.md)).

## WordPress

Execute o mesmo código a partir de um plugin must-use
(`wp-content/mu-plugins/shieldon.php`), para que ele rode antes de
outros plugins e temas. Crie a conexão `PDO` usando `DB_HOST`, `DB_NAME`,
`DB_USER` e `DB_PASSWORD`, passe `$wpdb->prefix.'shieldon_'` como prefixo
das tabelas, crie as tabelas na ativação do plugin e deixe `wp-admin` e
`wp-cron.php` de fora se seus próprios logins nunca puderem ser
desafiados. Use `wp_die()` com um código de status em vez de `exit` para
exibir as páginas no estilo do site. Para alertas, passe o nome do site,
o fuso horário e as traduções para `AlertComposer`. O WordPress armazena o
nome com escape HTML ("Terry&#039;s Blog"), e os alertas são texto
simples, portanto decodifique-o. O firewall roda antes de `init`, quando
o WordPress 6.7 e posteriores emitem aviso sobre o carregamento de
traduções e podem ainda não tê-las disponíveis, portanto passe as
traduções como uma closure, chamada quando um alerta for escrito, e
mantenha o inglês até `init` ter sido executado:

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

Banimentos que o firewall faz enquanto inspeciona a requisição acontecem
antes de `init`, portanto seus alertas ficam em inglês; banimentos
manuais pelas suas telas administrativas e os resumos enviados pelo
WP-Cron são traduzidos.

### Resumos de alertas pelo WP-Cron

Chame `$alerts->flush()` a partir de um evento do WP-Cron com intervalo
personalizado não maior que a janela do throttle, com `$alerts`
construído pelo mesmo código usado nas visualizações de página (o mesmo
store, `window`, `scope` e `kinds`). O WP-Cron roda durante acessos às
páginas, então em um site com pouco movimento um resumo pode chegar
atrasado; um resumo que aguarde mais tempo que o `lookback` do throttle
(uma hora por padrão) é descartado, então aumente-o, ou execute
`wp-cron.php` pelo cron do sistema, caso seu site possa ficar todo esse
tempo sem nenhuma visita.

## Veja também

- [Como funciona](how-it-works.md): os estágios e veredictos.
- [Estendendo o Shieldon](extending.md): estágios próprios seus.
- [Executando em vários servidores](several-servers.md).
