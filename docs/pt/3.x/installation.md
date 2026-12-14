# Instalação

[Toda a documentação](README.md)

Este guia instala o Shieldon em uma aplicação Laravel: o pacote, suas tabelas, o middleware, o endereço do cliente atrás de um proxy, o worker de fila, a limpeza agendada e a primeira conta do painel administrativo. Ele termina com as verificações a executar e o que fazer após atualizar o Shieldon. Para um site sem Laravel, consulte [Sem Laravel](without-laravel.md).

## Requisitos

- PHP 8.2 ou superior.
- Laravel 12 ou 13 (Laravel 13 requer PHP 8.3).
- Um banco de dados para as regras armazenadas, logs e configurações: MySQL, MariaDB, PostgreSQL ou SQLite.
- Um armazenamento de cache compartilhado por todos os workers (Redis, Memcached, banco de dados; arquivo em um único servidor) para os contadores. O driver `array` esquece tudo após cada requisição, então nada jamais dispararia.
- A extensão GD para o CAPTCHA de imagem padrão e o quebra-cabeça deslizante; o CAPTCHA de prova de trabalho não precisa de nada; Google reCAPTCHA e Cloudflare Turnstile precisam de suas chaves. Consulte [Drivers de CAPTCHA](captcha.md).

Opcional:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) para o [servidor MCP](mcp.md) utilizado por agentes de IA.
- A extensão openssl para o [firewall de borda](edge-firewalls.md) do Google Cloud Armor, que autentica usando a chave de uma conta de serviço.

## Instalar o pacote

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` publica `config/shieldon.php` e os arquivos compilados do painel administrativo. Ele mantém um arquivo de configuração publicado anteriormente, a menos que você passe `--force`; os arquivos do painel são sempre atualizados. Executado em um terminal, ele oferece rodar as migrações e criar a primeira conta do painel.

## Migrações

As migrações não são publicadas: `php artisan migrate` as executa diretamente do pacote, portanto, após atualizar o Shieldon, `php artisan migrate` é tudo o que é necessário para trazer suas novas tabelas e colunas.

Para alterar uma migração, publique-as antes do primeiro `migrate`:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Cada migração publicada é executada no lugar da do pacote. Cópias publicadas após o primeiro `migrate` carregam novos timestamps e tentariam criar as tabelas novamente. Definir `shieldon.database.migrations` como `false` as exclui totalmente do `migrate`, para uma aplicação que gerencia as suas próprias.

Os nomes das tabelas ficam em `shieldon.database.tables`, e `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) escolhe uma conexão diferente da padrão. A migração cria as tabelas com os nomes configurados no momento em que é executada: após alterar um nome, renomeie a tabela ou reverta a migração e execute-a novamente.

> **Execute a migração antes de habilitar o middleware.** Os estágios padrão leem a tabela de regras do Shieldon em cada requisição, e cada requisição precisa de suas configurações. Até que as tabelas existam, e sempre que o banco de dados estiver fora do ar, as requisições que passam pelo middleware falham com um erro em vez de passarem sem verificação: o firewall falha de forma fechada (*fail closed*). `php artisan shieldon:doctor` verifica as tabelas, as configurações, os estágios, o armazenamento de contadores, o driver de CAPTCHA e o painel; a [página System](admin-panel.md) do painel executa as mesmas verificações.

## Proteger suas rotas

Proteja suas rotas com o middleware `shieldon`. Para todo o site, anexe-o ao grupo `web` em `bootstrap/app.php`, após o middleware de sessão (os filtros de sessão precisam dele):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

ou apenas em algumas rotas:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Anexá-lo ao grupo `web` deixa `routes/api.php` de fora, que é o que clientes de API precisam caso você ative o [cookie JavaScript](javascript-cookie.md). Duas partes do Shieldon operam fora desse middleware por conta própria: as rotas de armadilha do [honeypot](honeypot.md) e o middleware global `CatchProbes`, que permite ao estágio de [sondas de scanner](scanner-probes.md) enxergar caminhos que nenhuma rota responde.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) desativa o firewall sem remover o middleware.

## Atrás de um CDN ou balanceador de carga

Atrás de um CDN ou balanceador de carga, a conexão vem do proxy, não do visitante. Enquanto o Shieldon não for informado, todo visitante terá o endereço do proxy: todos compartilham o mesmo conjunto de contadores, alguns minutos movimentados desafiam todo mundo e um banimento recai sobre o proxy — e, com ele, sobre todos os visitantes. Configure isso antes de habilitar o middleware:

- **Atrás de uma borda** (Cloudflare, Amazon CloudFront, balanceador de carga do Google, Azure Front Door), informe-a no `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  O Shieldon passa então a ler o endereço do cliente a partir do cabeçalho da borda, e apenas quando a conexão vier das faixas publicadas da borda. A predefinição é exclusiva do Shieldon: para `Request::ip()` em outras partes da sua aplicação, configure também o `TrustProxies` do Laravel. Consulte [O IP real do cliente atrás de uma borda](edge-firewalls.md).
- **Atrás de um balanceador de carga ou proxy reverso próprio**, configure o `TrustProxies` do Laravel com os endereços dele; o Shieldon lê `Request::ip()`. Com uma borda também na frente dele, consulte [Execução em vários servidores](several-servers.md).

`php artisan shieldon:doctor` verifica a predefinição e há quanto tempo suas faixas foram atualizadas.

## Executar um worker de fila

Requisições bloqueadas são registradas e notificações são enviadas por jobs em fila, nunca enquanto o visitante aguarda; portanto, execute um worker de fila:

```bash
php artisan queue:work
```

Na conexão `sync`, o trabalho acontece durante a requisição de qualquer maneira. `shieldon.logs.queue` e `shieldon.notifications.queue` definem a conexão e a fila (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Durante um ataque, isso representa um job por requisição bloqueada: dê a ele uma fila própria caso seus outros jobs não possam esperar atrás dele.

## Agendar a limpeza

Agende `shieldon:prune` em `routes/console.php`. Ele exclui regras expiradas, logs antigos, entradas antigas do log de auditoria e solicitações antigas de aprovação:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` faz diferença quando há vários servidores; consulte [Execução em vários servidores](several-servers.md).

## Criar a primeira conta do painel

A primeira conta do painel é um Owner, e somente o Artisan pode criá-la (`shieldon:install` oferece fazer isso):

```bash
php artisan shieldon:admin create admin
```

Depois faça login em `/shieldon/login`. Consulte [Contas do painel](panel-accounts.md) para as demais contas, papéis e autenticação de dois fatores, ou para permitir a entrada dos usuários da sua própria aplicação.

## Verificar a configuração

```bash
php artisan shieldon:doctor
```

O doctor verifica as tabelas, as configurações, os estágios, o armazenamento de contadores, o driver de CAPTCHA, os alertas, os firewalls de borda e o painel, e avisa sobre qualquer coisa que só funcione em um servidor. `--edge` também consulta cada firewall de borda para obter sua lista. A [página System](admin-panel.md) do painel executa as mesmas verificações.

## Após atualizar o Shieldon (3.x)

Após `composer update`:

1. Execute `php artisan migrate` para as novas tabelas e colunas.
2. Republique os arquivos compilados do painel (o painel avisa quando estão desatualizados):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` faz o mesmo.
3. Com rotas ou configuração em cache, gere o cache novamente (`php artisan optimize`).

Para migrar um site 2.x, consulte [UPGRADE.md](../../../UPGRADE.md).

## Veja também

- [Como funciona](how-it-works.md): o que o middleware faz com cada requisição.
- [Configuração](configuration.md): cada seção de `config/shieldon.php`.
- [Painel administrativo](admin-panel.md): o que o painel exibe.
