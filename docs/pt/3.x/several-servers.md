# Executando em vários servidores

[Toda a documentação](README.md)

O Shieldon funciona da mesma forma em um servidor e em vários servidores de
aplicação, VMs ou contêineres atrás de um balanceador de carga, desde que
compartilhem o estado descrito abaixo. Esta página lista qual estado fica
onde, o que precisa ser compartilhado, o que quebra quando não é e como
executar workers de fila, o agendador e proxies confiáveis entre
servidores.

Um único servidor não precisa de nada disso: os padrões funcionam ali, e
`php artisan shieldon:doctor` apenas avisa (ele nunca falha) sobre o que
quebraria assim que um segundo servidor entrasse.

## Em resumo

Atrás de um balanceador de carga, todo servidor precisa compartilhar um
único banco de dados, um único armazenamento de cache com bloqueios
atômicos (`redis`, `memcached`, `database` ou `dynamodb`) para os
contadores, o cache de configurações e o bloqueio de sincronização de borda,
e a mesma `APP_KEY`. Caso contrário, cada servidor conta por conta própria
e um cliente que distribua suas requisições entre eles passa abaixo dos
limites. Execute os comandos agendados com `->onOneServer()`.

Configurações, a ordem do pipeline e os componentes criados no painel são
armazenados em cache em `settings.cache_store` e atualizados quando mudam:
com um armazenamento compartilhado por todos os servidores, a próxima
requisição vê a alteração; com um cache por servidor (`file`, `array`), ou
enquanto um deploy em rolling update ainda executa o código antigo, um
servidor pode atrasar até um `settings.cache_ttl`.

## Onde fica cada estado

| Estado | Onde (Laravel) | Compartilhado por |
|---|---|---|
| Regras (banimentos, permissões, banimentos temporários e suas tentativas de escalonamento) | banco de dados, `shieldon_rules` | o banco de dados |
| Logs | banco de dados, `shieldon_logs` (gravado por um job em fila) | o banco de dados |
| Configurações editadas no painel, ordem do pipeline e chaves liga/desliga | banco de dados, `shieldon_settings`, em cache em `shieldon.settings.cache_store` | o banco de dados; o armazenamento de cache para que alterações cheguem a todos os servidores de imediato |
| Componentes criados no painel | banco de dados, `shieldon_components`, em cache como as configurações | o banco de dados; o armazenamento de cache |
| Contas do painel, log de auditoria, chaves de API, requisições aguardando aprovação | banco de dados, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | o banco de dados |
| Logotipo do painel, faixas de borda atualizadas | banco de dados, `shieldon_files` (as faixas em cache como as configurações) | o banco de dados |
| Estado da sincronização de borda (última execução, entradas armazenadas) | banco de dados, `shieldon_edge_syncs`, `shieldon_edge_entries` | o banco de dados |
| Contadores de filtro (frequência, cookie, referer, multissessão), sondas contadas antes de um banimento, pools de limite de sessão, tokens de CAPTCHA usados, limite de erros do slider, cotas de consulta de rastreadores confiáveis, throttling de alertas | armazenamento de cache `shieldon.counters.cache_store` (`CounterStore`) | o armazenamento de cache |
| Respostas DNS para as regras de rastreador confiável e rDNS | armazenamento de cache `shieldon.dns.cache_store` | nada necessário: um cache por servidor apenas consulta novamente |
| Bloqueio da sincronização de borda | armazenamento de cache `shieldon.edge.lock_store` | o armazenamento de cache |
| Bloqueios em torno de alterações no pipeline e requisições de aprovação | armazenamento de cache `shieldon.settings.cache_store` | o armazenamento de cache |
| Id da sessão (os filtros de multissessão e limite de sessão contam por ele) | o cookie de sessão do visitante, criptografado com `APP_KEY`; as contagens ficam no armazenamento de contadores | a mesma `APP_KEY` em todos os servidores (qualquer driver de sessão) |
| Tokens de CAPTCHA | o formulário do visitante, assinado com `APP_KEY` (ou `SHIELDON_CAPTCHA_SECRET`) | a mesma chave em todos os servidores |
| Cópias redimensionadas dos fundos do slider | `shieldon.captcha.drivers.slider.cache_path`, no disco de cada servidor | nada necessário: cada servidor decodifica uma imagem uma vez |
| Arquivo de armadilhas do honeypot | `shieldon.honeypot.file`, versionado com a aplicação; suas rotas no cache de rotas | o deploy: todo servidor recebe o mesmo arquivo e executa `route:cache` com ele |

A [página Sistema](admin-panel.md) do painel mostra as primeiras linhas
desta tabela para a instalação atual, em "Where data is kept": o
armazenamento de cache dos contadores e das configurações com seu driver,
a conexão e a tabela do banco de dados das regras, logs e configurações, ou
a classe vinculada no lugar do armazenamento do Shieldon, e se todos os
servidores compartilham cada um (`file` é marcado como "one server only",
`array` como "counts nothing"). A [API REST](api.md) serve isso como
`storage` em `GET /system`.

Os CAPTCHAs de imagem, prova de trabalho e deslizante não guardam nada na
sessão: seus tokens são assinados para o IP do visitante e marcados como
usados no armazenamento de contadores, portanto um token emitido por um
servidor só é aceito por outro quando todos os servidores têm a mesma
`APP_KEY` (ou o `secret` do driver em `shieldon.captcha.drivers`) e o mesmo
armazenamento de contadores. O limite de erros do slider e seus tokens
também vivem no armazenamento de contadores, funcionando assim entre
servidores que o compartilham. reCAPTCHA e Turnstile são verificados junto
ao provedor.

Desenhar um CAPTCHA consome CPU em toda página de desafio, medido no
contêiner de testes (PHP 8.4, sem extensão de cobertura): cerca de 1,0 ms
para o CAPTCHA de imagem, cerca de 3,6 ms para o slider (duas imagens, uma
página de cerca de 30 KB), nada para a prova de trabalho, cujo custo fica
no navegador. Um fundo de slider do próprio site é decodificado uma vez por
servidor (um PNG de 12 MP leva de 95 a 145 ms e 83 MB), e depois uma cópia
redimensionada é lida de `slider.cache_path`
(`storage/framework/cache/shieldon`, no disco de cada servidor). Veja
[Drivers de CAPTCHA](captcha.md).

## O que precisa ser compartilhado

- **Um único banco de dados** para todos os servidores (a conexão padrão
  ou `SHIELDON_DB_CONNECTION`). Execute as migrations uma vez.
- **Um único armazenamento de cache com bloqueios atômicos** para os
  contadores, o cache de configurações e o bloqueio de sincronização de
  borda: `redis`, `memcached` ou `database` (e `dynamodb`). Os
  [bloqueios atômicos](https://laravel.com/docs/12.x/cache#atomic-locks)
  do Laravel e `onOneServer()` precisam que todos os servidores conversem
  com o mesmo servidor de cache central. Aponte
  `shieldon.counters.cache_store`, `shieldon.settings.cache_store` e
  `shieldon.edge.lock_store` para ele, ou deixe-os nulos e torne-o o
  armazenamento padrão (`CACHE_STORE`).
- **A mesma `APP_KEY`** (e `SHIELDON_CAPTCHA_SECRET` quando definido) em
  todos os servidores. Os filtros de sessão (`MultiSessionFilter`,
  `SessionLimitFilter`) contam pelo id da sessão no cookie do visitante,
  nunca pelo que a sessão guarda, e o Laravel mantém um id válido vindo do
  cookie em qualquer servidor que o descriptografe, mesmo quando o driver
  de sessão daquele servidor não tem dados para ele. Portanto, eles
  precisam do armazenamento compartilhado de contadores e de uma única
  `APP_KEY`, não de um driver de sessão compartilhado nem de sessões
  fixas (sticky sessions); sua aplicação ainda pode querer um driver de
  sessão compartilhado para os próprios dados. A mesma chave também
  descriptografa as credenciais de borda salvas no painel.

## O que quebra quando não é compartilhado

- **Contadores no armazenamento `file` (ou `array`).** Cada servidor conta
  por conta própria. Um atacante que distribui requisições por N servidores
  envia N vezes o limite antes de um filtro disparar; um token de CAPTCHA
  já usado em um servidor é aceito novamente em outro, e cada servidor gasta
  sua própria cota de consulta de rastreadores confiáveis. `array` é pior:
  ele esquece após cada requisição, então nada dispara mesmo em um único
  servidor.
- **Configurações em cache no armazenamento `file`.** Uma alteração feita
  no painel é gravada no cache do servidor que a atendeu; os outros mantêm
  as configurações antigas até que a entrada expire
  (`shieldon.settings.cache_ttl`, uma hora por padrão). Defina `cache_ttl`
  como 0 para ler a tabela em toda requisição, ou compartilhe o
  armazenamento. Os bloqueios em torno das alterações do pipeline e das
  requisições de aprovação valem em apenas um servidor.
- **O bloqueio de borda no armazenamento `file` ou `array`.** Dois
  servidores (ou, com `array`, dois processos) podem sincronizar ao mesmo
  tempo. A sincronização converge mesmo assim, mas alguns provedores
  recusam alterações concorrentes (a Cloudflare permite uma operação em
  lote por vez; o AWS WAF e o Azure verificam um token de bloqueio).
- **Uma `APP_KEY` diferente em cada servidor.** Um servidor que não
  consegue descriptografar o cookie de sessão inicia uma nova sessão, que
  o filtro multissessão conta como outra sessão e o limite de sessão como
  outro assento: visitantes reais são desafiados ou colocados na fila. Um
  token de CAPTCHA assinado em um servidor é recusado em outro.

`php artisan shieldon:doctor` avisa sobre cada armazenamento acima; ele não
consegue verificar se todos os servidores têm a mesma `APP_KEY`.

## Workers de fila

Logs, notificações e a sincronização de borda após um banimento são jobs
em fila. Execute workers em quantos servidores desejar, todos na mesma
conexão de fila (`redis`, `database`, `sqs`, ...): cada job roda uma vez,
no worker que o pegar. `SendAlertSummaries` e `SyncEdgeFirewall`
reivindicam seu trabalho nos armazenamentos compartilhados de contadores e
bloqueio, de modo que dois workers nunca enviam o mesmo resumo nem
sincronizam ao mesmo tempo. Na conexão `sync`, o trabalho roda durante a
requisição no servidor que a recebeu.

## Agendamento

Execute o agendador do Laravel (`php artisan schedule:run` a cada minuto)
em todos os servidores ou em um só. Com vários, marque as tarefas que atuam
sobre o banco de dados compartilhado ou sobre um provedor para que rodem
uma vez por cluster.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
precisa que o armazenamento de cache padrão seja `database`, `memcached`,
`dynamodb` ou `redis`, compartilhado por todos os servidores (ou
`Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` também adquire o próprio bloqueio de borda, então
  uma segunda execução que inicie mesmo assim é ignorada (saída 0);
  `onOneServer()` impede que ela sequer inicie.
- `shieldon:edge-ranges` armazena as faixas no banco de dados (a tabela
  `shieldon_files`), onde todos os servidores leem a mesma cópia, portanto
  basta um servidor atualizá-las. Todo servidor vê uma atualização
  imediatamente quando o armazenamento de cache de configurações é
  compartilhado, ou quando sua cópia em cache expira (`cache_ttl`); um
  worker de longa duração (Octane) relê o cache no máximo uma vez por
  minuto. Apenas `--path`, que grava um arquivo para PHP puro, é por
  servidor: execute-o em cada servidor ou coloque o diretório em um
  armazenamento compartilhado.

## Proxies confiáveis atrás de um balanceador de carga e de uma borda

O endereço do cliente precisa sobreviver a cada salto:

- **Apenas um balanceador de carga.** Configure o `TrustProxies` do
  Laravel com os endereços ou a sub-rede do balanceador de carga; o
  Shieldon lê `Request::ip()`.
- **Uma borda (Cloudflare, CloudFront, Google, Azure Front Door) na frente
  de um balanceador de carga.** Defina `SHIELDON_TRUSTED_PROXY_PRESET`
  para a borda e liste a sub-rede do balanceador de carga em
  `shieldon.trusted_proxies.proxies`: o Shieldon passa então a confiar nas
  faixas da borda e no seu balanceador de carga, percorrendo
  `X-Forwarded-For` da direita para a esquerda além de ambos. Veja
  [Firewalls de borda](edge-firewalls.md).
- Configure `TrustProxies` para o restante da aplicação também, e torne os
  servidores acessíveis apenas através do balanceador de carga, ou um
  cliente poderá se conectar diretamente e informar qualquer endereço que
  quiser nos cabeçalhos.
- Liste os endereços dos servidores, do balanceador de carga e do gateway
  NAT em `shieldon.edge.never_block` e na lista de permissão de IPs, para
  que nunca sejam enviados à borda nem banidos.

## Sem Laravel

As mesmas regras valem para um site em PHP puro:

- Mantenha as regras, logs, configurações e estado da sincronização de
  borda em um único banco de dados por meio dos repositórios PDO
  (`PdoRuleRepository`, `PdoLogRepository`, `PdoSettingsRepository`,
  `PdoEdgeStateRepository`).
- Mantenha os contadores em um armazenamento compartilhado por todos os
  servidores: `PdoCounterStore` no mesmo banco de dados (atômico) ou
  `SimpleCacheCounterStore` em um cache PSR-16 compartilhado como Redis
  (leitura-e-escrita, então requisições concorrentes podem perder uma
  contagem). Um cache por servidor (APCu, arquivos) conta separadamente em
  cada servidor, como acima.
- Dê a `ImageCaptcha`, `ProofOfWorkCaptcha` ou `SliderCaptcha` o mesmo
  segredo em todos os servidores.
- Execute `EdgeSync` e `PruneExpired` pelo cron em um servidor, ou mantenha
  um bloqueio próprio em torno deles.
- `EdgeRanges::load($edge, $directory)` lê arquivos no disco local:
  atualize-os em cada servidor (`EdgeRanges::write()`) ou mantenha o
  diretório em armazenamento compartilhado. `EdgeRanges::toArray()` e
  `fromArray()` permitem manter as faixas atualizadas em um armazenamento
  próprio.

## Veja também

- [Instalação](installation.md).
- [Sem Laravel](without-laravel.md).
