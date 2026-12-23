<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <strong>Português</strong> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Um firewall de aplicação web para PHP, com integração de primeira classe para Laravel.

O Shieldon analisa cada requisição antes que ela chegue à sua aplicação. Ele
bloqueia endereços e crawlers indesejados, verifica mecanismos de busca via DNS,
mede a velocidade e os padrões anômalos de navegação de cada cliente e exibe um
CAPTCHA para aqueles que se comportam como scripts. Um visitante que resolve o
desafio continua navegando normalmente; um script que continua sobrecarregando
o servidor pode ser banido de forma permanente. Um painel administrativo mostra
o que foi bloqueado e permite alterar regras e limites sem precisar fazer um
novo deploy.

A lógica de decisão é escrita em PHP puro (`Shieldon\Core`), sem dependência de
framework, portanto também funciona no WordPress ou em qualquer aplicação PHP.
O Laravel conta com middleware, configuração, migrations, comandos Artisan,
eventos, notificações, registro em fila e o painel administrativo
(`Shieldon\Laravel`).

![Painel de controle do painel administrativo do Shieldon: requisições negadas, desafiadas e colocadas em fila nos últimos 7 dias, requisições bloqueadas por dia, regras ativas e configuração.](../docs/images/panel-dashboard.png)

## Como ele protege

![Camadas do Shieldon: as requisições passam pela lista de bloqueio na borda (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), que descarta clientes banidos, depois por uma camada opcional no servidor executando o fail2ban e, em seguida, pelo middleware de firewall e pipeline de inspeção da sua aplicação PHP, retornando permissão, negação 403, desafio CAPTCHA ou fila 503; banimentos que expiram permanecem na aplicação, enquanto banimentos permanentes (por escalonamento, desativado por padrão) e banimentos manuais são enviados para a borda e gravados em um log para o fail2ban.](../docs/images/layers.svg)

Cada requisição percorre um pipeline de estágios dentro da sua aplicação. As
regras decidem com base na aparência da requisição e os filtros com base no
comportamento do cliente. Um cliente suspeito recebe um CAPTCHA e um banimento
temporário; quem insiste é banido permanentemente, e os banimentos permanentes
são enviados para o seu firewall de borda para que o cliente seja descartado
antes mesmo de alcançar o servidor. Em um único servidor sem camada de borda à
frente, o [fail2ban](https://terrylinooo.github.io/shieldon/pt/3.x/fail2ban.html) pode bloqueá-los diretamente no
firewall do próprio servidor. Consulte
[Como funciona](https://terrylinooo.github.io/shieldon/pt/3.x/how-it-works.html).

## Recursos

- **[Regras](https://terrylinooo.github.io/shieldon/pt/3.x/how-it-works.html)**: listas de permissão e bloqueio
  de IPs, banimentos armazenados, user agents, cabeçalhos e DNS reverso.
- **[Crawlers confiáveis](https://terrylinooo.github.io/shieldon/pt/3.x/how-it-works.html)**: Google, Bing e
  outros verificados por DNS; impostores são negados.
- **[Filtros de comportamento](https://terrylinooo.github.io/shieldon/pt/3.x/how-it-works.html)**: taxas de
  requisição, cookie JavaScript, referer, sessões por cliente e visitantes
  online.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/pt/3.x/captcha.html)**: imagem, prova de trabalho ou
  quebra-cabeça deslizante sem serviços de terceiros, ou reCAPTCHA e Turnstile.
- **[Honeypot](https://terrylinooo.github.io/shieldon/pt/3.x/honeypot.html)**: URLs chamariz ocultas no seu
  JavaScript banem os scanners que as requisitarem.
- **[Sondas de scanners](https://terrylinooo.github.io/shieldon/pt/3.x/scanner-probes.html)**: `/.env`,
  `/wp-login.php` e outros caminhos tentados por scanners são negados, e um
  scanner que continua tentando é banido.
- **[Componentes de regras](https://terrylinooo.github.io/shieldon/pt/3.x/rule-components.html)**: reordene e
  alterne os estágios e crie suas próprias regras diretamente no painel.
- **[Firewalls de borda](https://terrylinooo.github.io/shieldon/pt/3.x/edge-firewalls.html)**: banimentos
  permanentes enviados para Cloudflare, AWS WAF, Google Cloud Armor ou Azure WAF.
- **[Alertas](https://terrylinooo.github.io/shieldon/pt/3.x/alerts.html)**: e-mail, Slack, Discord e Telegram,
  com proteção contra inundação de mensagens.
- **[Painel administrativo](https://terrylinooo.github.io/shieldon/pt/3.x/admin-panel.html)**: dashboard,
  regras, logs, configurações, log de auditoria e verificação de saúde, com
  [contas, papéis e autenticação em dois fatores](https://terrylinooo.github.io/shieldon/pt/3.x/panel-accounts.html).
- **[API REST](https://terrylinooo.github.io/shieldon/pt/3.x/api.html)** e
  **[servidor MCP](https://terrylinooo.github.io/shieldon/pt/3.x/mcp.html)**: scripts e agentes de IA operam
  com chaves de API, com aprovações e limites rígidos para agentes.
- **[Vários servidores](https://terrylinooo.github.io/shieldon/pt/3.x/several-servers.html)**: armazenamentos
  compartilhados, uma sincronização agendada e nenhum estado local por servidor.
- **[Sem Laravel](https://terrylinooo.github.io/shieldon/pt/3.x/without-laravel.html)**: o mesmo firewall em
  PHP puro ou WordPress.

## Requisitos

- PHP 8.2 ou superior.
- Laravel 12 ou 13 para a integração com Laravel (Laravel 13 requer PHP 8.3).
- Um banco de dados (MySQL, MariaDB, PostgreSQL ou SQLite) e um driver de cache
  compartilhado por todos os workers para os contadores (Redis, Memcached ou o
  banco de dados; armazenamento em arquivo em um único servidor).
- A extensão GD para o CAPTCHA de imagem padrão.

Consulte [Instalação](https://terrylinooo.github.io/shieldon/pt/3.x/installation.html) para ver os detalhes.

## Início rápido

Instale o pacote, publique seus arquivos e crie suas tabelas:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Execute a migration antes de ativar o middleware: o firewall lê suas tabelas a
cada requisição e bloqueia o acesso em caso de falha se elas não existirem. Em
seguida, proteja todo o site adicionando o middleware ao grupo `web` em
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Atrás de uma CDN ou load balancer, informe o Shieldon primeiro
(`SHIELDON_TRUSTED_PROXY_PRESET` para uma borda como a Cloudflare, ou o
`TrustProxies` do Laravel para um load balancer), caso contrário todos os
visitantes parecerão ter o endereço do proxy e o próprio proxy será banido;
consulte [Instalação](https://terrylinooo.github.io/shieldon/pt/3.x/installation.html).

Execute um queue worker, pois as requisições bloqueadas são registradas por
jobs em fila:

```bash
php artisan queue:work
```

e agende a limpeza em `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Crie a primeira conta do painel administrativo, verifique a configuração e faça
login em `/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

O guia de [Instalação](https://terrylinooo.github.io/shieldon/pt/3.x/installation.html) cobre cada etapa em
detalhes.

## Documentação

O [índice da documentação](https://terrylinooo.github.io/shieldon/pt/3.x/) descreve cada documento e
lista os documentos de arquitetura destinados a colaboradores.

- **Primeiros passos:** [Instalação](https://terrylinooo.github.io/shieldon/pt/3.x/installation.html),
  [Como funciona](https://terrylinooo.github.io/shieldon/pt/3.x/how-it-works.html),
  [Configuração](https://terrylinooo.github.io/shieldon/pt/3.x/configuration.html).
- **Proteção:** [Componentes de regras](https://terrylinooo.github.io/shieldon/pt/3.x/rule-components.html),
  [Honeypot](https://terrylinooo.github.io/shieldon/pt/3.x/honeypot.html),
  [Sondas de scanners](https://terrylinooo.github.io/shieldon/pt/3.x/scanner-probes.html),
  [Banir requisições destinadas a outros sites](https://terrylinooo.github.io/shieldon/pt/3.x/cross-site-bans.html),
  [O cookie JavaScript](https://terrylinooo.github.io/shieldon/pt/3.x/javascript-cookie.html),
  [Drivers de CAPTCHA](https://terrylinooo.github.io/shieldon/pt/3.x/captcha.html).
- **Operações:** [Alertas](https://terrylinooo.github.io/shieldon/pt/3.x/alerts.html),
  [Firewalls de borda](https://terrylinooo.github.io/shieldon/pt/3.x/edge-firewalls.html),
  [Bloqueio no servidor com fail2ban](https://terrylinooo.github.io/shieldon/pt/3.x/fail2ban.html),
  [Execução em vários servidores](https://terrylinooo.github.io/shieldon/pt/3.x/several-servers.html),
  [Limitações conhecidas](https://terrylinooo.github.io/shieldon/pt/3.x/known-limitations.html).
- **Painel administrativo e automação:**
  [Painel administrativo](https://terrylinooo.github.io/shieldon/pt/3.x/admin-panel.html),
  [Contas do painel](https://terrylinooo.github.io/shieldon/pt/3.x/panel-accounts.html),
  [API REST](https://terrylinooo.github.io/shieldon/pt/3.x/api.html),
  [Agentes de IA e MCP](https://terrylinooo.github.io/shieldon/pt/3.x/mcp.html),
  [Comandos Artisan e facade](https://terrylinooo.github.io/shieldon/pt/3.x/artisan.html).
- **Além do Laravel:** [Extensão](https://terrylinooo.github.io/shieldon/pt/3.x/extending.html),
  [Sem Laravel](https://terrylinooo.github.io/shieldon/pt/3.x/without-laravel.html).

## Atualizando a partir da versão 2.x

A versão 3.0 é uma reescrita completa. O arquivo [UPGRADE.md](../UPGRADE.md)
lista o que mudou e como migrar uma instalação 2.x, começando por
`php artisan shieldon:migrate-config`.
O arquivo [CHANGELOG.md](../CHANGELOG.md) lista as alterações de cada lançamento.

## Também disponível para

O núcleo do Shieldon também foi portado para outras três linguagens, cada uma com seu próprio pacote, um middleware genérico e documentação:

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [documentação](https://terrylinooo.github.io/shieldon.py/pt/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [documentação](https://terrylinooo.github.io/shieldon.js/pt/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [documentação](https://terrylinooo.github.io/shieldon.go/pt/) (net/http)

## Autor

Criado por **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Português)](https://terryl.in/pt/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## Licença

MIT
