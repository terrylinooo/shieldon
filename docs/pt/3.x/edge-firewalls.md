# Firewalls de borda

[Toda a documentação](README.md)

O Shieldon decide quem é banido; um firewall de borda (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) pode descartar esses clientes antes que
cheguem ao servidor. Esta página aborda o que é enviado e o que nunca é,
como configurá-lo no Laravel e na página Firewalls de borda do painel, a
configuração e os limites de cada provedor, e a leitura do endereço real
do cliente atrás de uma borda. Fora do Laravel, veja
[Sem Laravel](without-laravel.md); para o design da sincronização, veja
[EDGE.md](../../3.x/design/EDGE.md).

- [O que é enviado](#o-que-é-enviado)
- [O que nunca é enviado](#o-que-nunca-é-enviado)
- [Como funciona a sincronização](#como-funciona-a-sincronização)
- [Configuração](#configuração)
- [A página Firewalls de borda](#a-página-firewalls-de-borda)
- [Provedores](#provedores)
- [O IP real do cliente atrás de uma borda](#o-ip-real-do-cliente-atrás-de-uma-borda)

## O que é enviado

- **Banimentos permanentes e banimentos manuais**: todo banimento manual
  (com ou sem expiração), banimentos temporários escalonados para
  permanentes e banimentos definitivos solicitados por um estágio (do
  [honeypot](honeypot.md), das [sondas de scanner](scanner-probes.md)). Um
  banimento com expiração solicitado por um estágio não é enviado: ele
  causaria rotatividade constante na lista da borda e poderia empurrar os
  banimentos manuais para além do limite.
- **Banimentos temporários permanecem na aplicação.** O firewall desafia
  esses visitantes, e resolver o CAPTCHA remove o banimento, o que um
  cliente descartado na borda nunca conseguiria fazer.
- **Banimentos manuais primeiro, depois os mais recentes, até um limite**
  (`SHIELDON_EDGE_MAX_ENTRIES`, 1.000), para que banimentos automáticos
  nunca ocupem o lugar de um banimento manual. Banimentos mais antigos
  além do limite permanecem no firewall, que continua recusando-os.
  Mantenha o limite dentro da cota do provedor (veja cada
  [provedor](#provedores)).

## O que nunca é enviado

Uma entrada nunca é enviada quando compartilha qualquer endereço com:

- uma faixa de uso especial: espaço privado, loopback, link-local, CGNAT,
  documentação, benchmarking, multicast e reservado;
- `shieldon.edge.never_block`: endereços e faixas listados por você, como
  os endereços do próprio servidor, seus balanceadores de carga e o
  escritório;
- a lista de permissão de IPs em vigor (configurações e arquivo de
  configuração);
- um rastreador verificado por `TrustedBotRule` (`edge.skip_trusted_bots`,
  ativado por padrão).

## Como funciona a sincronização

Cada execução lê a lista do provedor, compara com os banimentos que devem
estar lá e aplica a diferença, de modo que banimentos removidos e expirados
saem da lista, e uma execução com falha, uma indisponibilidade no provedor
ou uma edição manual são corrigidas na execução seguinte. O Shieldon remove
tudo o que ele próprio não colocou lá, portanto **dê ao Shieldon uma lista
exclusiva para ele**, bloqueada por uma regra de WAF. Um provedor fora do
ar nunca atrasa uma requisição: nada aqui roda no caminho da requisição.
Nenhum SDK de nuvem é necessário.

## Configuração

Configure os provedores na página
[Firewalls de borda](#a-página-firewalls-de-borda) do painel (ative um
provedor, preencha os campos, "Test connection", "Sync now") ou informe os
provedores e suas credenciais no `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

As chaves dos outros provedores seguem o mesmo padrão
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
e correspondem um a um aos campos em [Provedores](#provedores):
`shieldon.edge.providers.aws.region` é `SHIELDON_EDGE_AWS_REGION`.
`config/shieldon.php` lista todas as chaves. Um provedor que não possa ser
construído é identificado pela chave de configuração com problema
(`shieldon.edge.providers.cloudflare.list_id`), e os demais continuam
sincronizando. `never_block` aceita endereços e faixas CIDR.

Verifique a configuração e depois veja o que uma sincronização alteraria:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` comprova as credenciais e as permissões sem alterar nada; o
doctor também verifica se cada provedor listado pode ser construído, as
exclusões, o limite, o dry run, a fila e a última execução.

Em seguida, agende a sincronização, uma vez para todos os seus servidores:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` precisa de um armazenamento de cache padrão que todos os
servidores compartilhem; veja
[Executando em vários servidores](several-servers.md).

### O comando de sincronização e a sincronização em fila

- `php artisan shieldon:edge-sync [--dry-run]` reconcilia cada provedor
  listado, imprime uma linha por provedor (`+added -removed`, mantidos,
  deixados de fora, acima do limite; `-v` lista as alterações) e sai com
  1 quando algum falhou.
- Com `edge.sync_on_change` (ativado por padrão), um banimento permanente,
  o desbanimento de um banimento permanente, uma permissão, uma alteração
  na lista de permissão nas configurações (`rules.ip.allow`), um
  escalonamento ou uma limpeza que removeu regras coloca uma sincronização
  na fila após `edge.delay` segundos (10); uma rajada de banimentos
  enfileira apenas um job. O job nunca é repetido em caso de falha: o
  agendamento converge. Uma fila fora do ar é reportada ao manipulador de
  exceções e nunca falha a requisição que baniu. Execute um worker de
  fila: na conexão `sync`, a requisição que bane aguarda o provedor.
- O comando e o job adquirem um único bloqueio de cache
  (`edge.lock_store`, 30 minutos), de modo que nunca rodam ao mesmo tempo
  (em vários servidores, apenas quando `lock_store` é um armazenamento
  compartilhado: redis, memcached, database ou dynamodb; `shieldon:doctor`
  avisa sobre file e array). Um bloqueio ocupado faz o comando pular a
  execução (saída 0) e o job enfileirar outro 30 segundos depois (a menos
  que um banimento já tenha enfileirado um desde então).
- `edge.dry_run` faz toda execução apenas relatar o que alteraria, como
  `--dry-run`.
- Chamadas aos provedores passam pelo cliente HTTP do Laravel (então
  `Http::fake()` funciona nos testes), sem seguir redirecionamentos,
  dentro de `edge.timeout` segundos (10).
- Cada execução é registrada (`shieldon_edge_syncs`,
  `shieldon_edge_entries`; um dry run não é). O painel inicial mostra a
  última execução de cada provedor, e cada banimento permanente na página
  Regras informa se está na borda, parcialmente, aguardando a próxima
  sincronização ou mantido fora dela e o motivo (uma exclusão ou um
  provedor que não pode armazená-lo, como um banimento IPv6 sem um
  conjunto IPv6 na AWS). `GET {panel.path}/api/edge` retorna o mesmo.

## A página Firewalls de borda

![A página Firewalls de borda: abas para Visão geral e cada provedor, a tabela de Status de sincronização mostrando Cloudflare e AWS sincronizados com links para seus endereços armazenados e a tabela de Faixas de rede da borda.](../../images/panel-edge.png)

A página **Firewalls de borda** do painel (`edge:view` para visualizá-la,
`settings:update` para salvar) configura as mesmas chaves sem precisar de
deploy: a chave de cada provedor (`edge.drivers`), `dry_run`,
`sync_on_change`, `skip_trusted_bots`, `max_entries`, `never_block` e cada
campo de cada provedor (`edge.providers.<provider>.<field>`). `delay`,
`timeout`, `lock_store` e `queue` são lidos apenas da configuração. As
mesmas regras da página Configurações se aplicam:

- Um valor salvo ali substitui o de `config/shieldon.php` e `.env` a
  partir da próxima sincronização, sem deploy; "Use config value" esquece
  o valor salvo e traz aquele de volta. Cada campo informa de onde vem o
  seu valor. Com `sync_on_change`, a própria alteração coloca uma
  sincronização na fila.
- Ativar um provedor é recusado quando ele não pode ser construído (um
  campo ausente ou malformado), com a mensagem ao lado do campo.
- Credenciais (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) são
  somente escrita: armazenadas apenas criptografadas com `APP_KEY`, nunca
  enviadas de volta ao navegador, nunca registradas em log e nunca em uma
  mensagem. Ver se uma está definida e de onde vem requer
  `edge_credentials:view`; alterar uma requer `edge_credentials:update` e
  uma [confirmação de senha](panel-accounts.md) recente. A página oferece
  Enter or Replace, Clear (sem credencial, mesmo se o `.env` tiver uma) e
  Use config value. A chave do Google precisa ser o próprio JSON (colado ou
  carregado do arquivo); um caminho para o arquivo da chave é lido apenas
  de `config/shieldon.php`, para que o painel não possa fazer o servidor
  ler arquivos.
- Após rotacionar `APP_KEY`, as credenciais armazenadas não podem ser
  descriptografadas a menos que a chave antiga esteja listada em
  `APP_PREVIOUS_KEYS`: esses provedores relatam "stored encrypted with
  another key", e `shieldon:doctor` nomeia as configurações a serem
  inseridas novamente.
- **Test connection** (`edge:test`, 10 por minuto) constrói o provedor a
  partir das configurações salvas, esteja ele ativado ou não, e lê sua
  lista: a quantidade de entradas armazenadas ou a mensagem segura do
  provedor. **Sync now** (`edge:sync`, 6 por minuto) coloca uma
  sincronização na fila imediatamente, como um banimento faz, portanto
  `dry_run` e o bloqueio se aplicam; na conexão `sync` ela roda antes de a
  página receber resposta.
- A predefinição de proxy confiável (`shieldon.trusted_proxies.preset`) é
  exibida em modo somente leitura: ela é lida uma vez por processo, e uma
  borda errada daria a todo visitante o endereço da própria borda.

Toda alteração feita na página é registrada no
[log de auditoria](admin-panel.md).

### O que cada provedor armazena

![Os endereços que a Cloudflare bloqueia: o horário da sincronização que a lista reflete, um formulário para banir e enviar um endereço e as entradas armazenadas marcadas como removidas na próxima sincronização com links para a página Regras, além de abas para banimentos aguardando e mantidos fora.](../../images/panel-edge-blocklist.png)

"View addresses" no status de sincronização lista, para cada provedor
ativado, o que ele armazenou após a última sincronização. A listagem é
lida da sincronização registrada, pesquisada e paginada no servidor, nunca
no provedor, de modo que um provedor com dezenas de milhares de entradas
nunca seja enviado de uma vez. As entradas são listadas em ordem
alfabética do seu endereço (fixa, para que as páginas sejam estáveis, mas
IPv4 e IPv6 se intercalam); a busca corresponde a uma parte de um
endereço, e um endereço completo é primeiro convertido para a forma
canônica (`2001:0DB8::1` encontra `2001:db8::1/128`). Três abas:

- **Held** (Armazenados): as entradas que o provedor manteve após a
  sincronização cujo horário a página mostra, cada uma com o banimento
  permanente que representa (motivo, desde quando, um link para ele na
  página Regras) e o que a próxima sincronização fará com ele: mantido ou
  "Removed at next sync" com o motivo (não há mais banimento permanente,
  uma exclusão como `never_block` ou além do limite).
- **Waiting** (Aguardando): banimentos permanentes que o provedor ainda não
  armazena.
- **Kept off** (Mantidos fora): banimentos permanentes que a próxima
  sincronização deixa de fora, com a exclusão.

Seus banimentos permanentes continuam sendo a única fonte do que é enviado,
portanto alterações feitas ali são alterações neles:

- **Add address** (`edge:create`) bane um endereço em definitivo, como faz
  a página Regras. Regras armazenam endereços únicos, então uma faixa é
  recusada (mantenha uma faixa fora da borda com `never_block`); um
  endereço que já possui uma regra responde 409, devendo ser alterado na
  página Regras.
- **Remove** (`edge:delete`), para uma entrada ou uma seleção de até 100,
  pergunta antes como proceder: remover o banimento (e as contagens dos
  filtros reiniciam, como na página Regras) ou manter o banimento no site
  e adicionar os endereços a `never_block`. A configuração em tempo de
  execução passa então a guardar a lista em vigor, incluindo a da
  configuração, de modo que uma alteração posterior em `never_block` em
  `config/shieldon.php` só se aplica após "Use config value"; o diálogo
  informa isso.

Ambos são gravados no banco de dados, anunciados pelos eventos habituais
(`IpBanned`, `IpUnbanned`, `SettingsUpdated`), registrados no log de
auditoria e colocam uma sincronização na fila quando `sync_on_change` está
ativado; até ela rodar, a entrada aparece como aguardando ou "Removed at
next sync". Essas alterações são limitadas a 30 por minuto.

### Faixas de rede da borda

O cartão **Edge network ranges** mostra as faixas em que cada
[predefinição de proxy confiável](#o-ip-real-do-cliente-atrás-de-uma-borda)
confia, conforme cada servidor as lê (a cópia no banco de dados ou as
faixas que o Shieldon traz embutidas): se é a predefinição em uso, de onde
elas vêm (embutidas, atualizadas em uma data ou editadas por um
administrador em uma data, com a URL de origem), quantas faixas IPv4 e
IPv6 existem e por que uma cópia armazenada não pode ser usada, se for o
caso. A lista de cada borda pode ser pesquisada e paginada, verifica se
um endereço está dentro e edita essa cópia do banco de dados:

- **Add ranges** (`edge:create`): além da largura à qual a lista de um
  provedor está limitada (nada de `0.0.0.0/0`, nada mais amplo do que a
  borda possui), uma faixa privada, de loopback, de documentação ou outra
  faixa de uso especial é recusada, já que nenhuma borda se conecta a partir
  de uma delas e confiar nela permitiria que qualquer pessoa informasse o
  próprio IP de cliente. Um balanceador de carga próprio pertence a
  `shieldon.trusted_proxies.proxies`.
- **Remove** (`edge:delete`) pergunta antes, e pelo menos uma faixa precisa
  permanecer.
- **Refresh** (`edge:update`, 6 por minuto) busca a lista publicada da
  Cloudflare ou da AWS (o arquivo do Azure muda toda semana: use
  `shieldon:edge-ranges azure --file`; o Google não publica nenhuma).
- **Reset** (`edge:update`) exclui a cópia, para que as faixas embutidas
  voltem a valer; ele é oferecido sempre que houver uma cópia armazenada,
  incluindo uma cópia que não possa ser lida, para que uma cópia
  corrompida possa ser limpa pelo painel.

Uma edição é feita sobre as faixas em vigor e armazenada por completo,
marcada com a sua data. Uma atualização substitui a lista pela do provedor,
incluindo edições, e a página informa isso. Toda alteração é gravada no
banco de dados e no armazenamento de cache de configurações, para que todo
servidor a use dentro de um minuto, sem deploy. Adicionar, remover e
redefinir são limitados a 30 por minuto.

## Provedores

Os nomes dos provedores são `cloudflare`, `aws`, `google` (ou `gcp`) e
`azure`. Cada seção traz a configuração com o menor conjunto de
permissões, os campos e os limites dentro dos quais manter `max_entries`.
Como cada driver se comunica com a API do seu provedor está em
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Uma **IP list** em nível de conta, usada por uma **WAF custom rule** em
cada zona que deva descartar os clientes.

1. Crie uma lista personalizada do tipo IP na conta (Manage Account >
   Configurations > Lists), por exemplo `shieldon_bans`. Não a use para
   mais nada: a sincronização remove tudo o que ela mesma não colocou lá.
2. Adicione uma regra personalizada de WAF à zona, expressão
   `ip.src in $shieldon_bans`, ação Block
   ([usando listas em expressões](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Crie um token de API com a única permissão **Account Filter Lists Edit**
   para aquela conta
   ([permissões dos endpoints de itens](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Configure `cloudflare_api_token`, `cloudflare_account_id` e
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; 32 caracteres
   hexadecimais cada para os ids; o id da lista fica na URL da lista no
   painel ou em `GET /accounts/{account_id}/rules/lists`).

Limites ([listas personalizadas](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[disponibilidade](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Uma lista de IPs aceita endereços e faixas IPv4 de /8 a /32 e endereços
  e faixas IPv6 de /12 a /128; faixas mais amplas são recusadas.
- Itens de lista somando todas as listas personalizadas: 10.000 nos planos
  Free, Pro e Business, 500.000 no Enterprise; uma lista personalizada no
  Free. Defina `max_entries` abaixo do limite do seu plano menos o que
  outras listas contêm.
- No máximo 1.000.000 de alterações de itens e no máximo 30.000 requisições
  de API que alteram itens em 12 horas. Cada lote é uma requisição, então
  mantenha o tamanho do lote grande: com o padrão de 1000 e uma execução a
  cada cinco minutos nenhum dos limites chega perto, mas um tamanho de
  lote de 1 pode atingir o limite de requisições.
- A Cloudflare não documenta um máximo de itens por requisição; o tamanho
  do lote (1000 por padrão, no máximo 10.000) é uma escolha do próprio
  driver.

### AWS WAF

Dois **IP sets**, um `IPV4` e um `IPV6` (um IP set armazena uma versão de
endereço), cada um referenciado por uma instrução de referência a IP set em
uma regra Block da web ACL. Um único driver mantém ambos, para que nenhum
banimento seja relatado como não suportado; forneça apenas um conjunto e
os banimentos da outra versão ficam de fora como `unsupported`.

1. Crie os IP sets na Região da web ACL (para CloudFront, escopo
   `CLOUDFRONT` em `us-east-1`), por exemplo `shieldon-v4` (IPv4) e
   `shieldon-v6` (IPv6), vazios. Não os use para mais nada.
2. Adicione uma regra à web ACL: correspondência "IP set" em cada conjunto,
   ação Block (ou uma regra com uma instrução OR sobre ambos).
3. Crie uma identidade IAM para a sincronização com apenas esta política
   (os dois ARNs ficam na página de cada IP set):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Com `aws_scope` `CLOUDFRONT`, os conjuntos são globais, então seus ARNs
   têm o formato
   `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([ações, recursos e chaves de condição para AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Configure `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` com `aws_ipv4_set_id`, `aws_ipv6_set_name` com
   `aws_ipv6_set_id`, e `aws_scope` (`REGIONAL`, padrão, ou `CLOUDFRONT`)
   (`SHIELDON_EDGE_AWS_*`). Com credenciais temporárias, também
   `aws_session_token`; elas expiram, portanto o que quer que execute a
   sincronização precisa renová-las.

As Regiões comerciais e GovCloud (`us-gov-*`) são suportadas
([endpoints do AWS WAF](https://docs.aws.amazon.com/general/latest/gr/waf.html));
as Regiões da China (`cn-*`) e isoladas (`*-iso*-*`) são recusadas como
erro de configuração em `aws_region`. Os endereços saem em notação CIDR
(`192.0.2.44/32`); toda faixa exceto `/0` é aceita.

Limites ([cotas do AWS WAF](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10.000 endereços em notação CIDR por IP set (fixo; o driver recusa gravar
mais, então mantenha `max_entries` dentro de 10.000 por versão); 100 IP
sets por conta e Região por padrão; uma chamada por segundo para uma ação
Update e cinco por segundo para uma ação Get, por conta e Região, dentro
das quais o tamanho de lote de 10.000 (o padrão e o máximo) mantém a
execução com folga.

### Google Cloud Armor

Uma regra de política de segurança do Cloud Armor comporta apenas dez
faixas ([cotas](https://docs.cloud.google.com/armor/quotas)), portanto os
banimentos vão para **address groups** do Network Security referenciados
por uma regra deny. Um grupo é IPv4 ou IPv6, fixo na criação, assim como
sua capacidade
([visão geral](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
então o driver mantém dois, um por versão (qualquer um pode ser omitido).
Grupos de endereços exigem o **Cloud Armor Enterprise** e funcionam apenas
com políticas de segurança globais de backend. O driver autentica com a
chave da conta de serviço, que precisa da extensão openssl do PHP.

Configuração ([configurar grupos de endereços](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Ative a Network Security API (`networksecurity.googleapis.com`).
2. Crie os grupos, por exemplo:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Adicione uma regra deny à política de segurança de backend, expressão
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Crie uma conta de serviço e uma chave JSON para ela, e conceda-lhe, no
   projeto, um papel personalizado apenas com
   `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` e
   `networksecurity.operations.get` (as permissões que as referências de
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   e [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems)
   citam, além da leitura das operações iniciadas por elas). O papel
   predefinido Compute Network Admin também funciona, mas concede muito
   mais.
5. Configure `google_credentials` (o próprio JSON da chave ou o caminho do
   arquivo que o contém, legível apenas pela sincronização),
   `google_ipv4_group` e/ou `google_ipv6_group`, e opcionalmente
   `google_project_id` (o `project_id` da chave por padrão) e
   `google_location` (`global`) (`SHIELDON_EDGE_GOOGLE_*`).

Limites ([cotas](https://docs.cloud.google.com/armor/quotas)): um grupo
comporta até a capacidade definida na sua criação, no máximo 150.000 faixas
IPv4 ou 50.000 faixas IPv6; uma chamada altera no máximo 50.000 faixas IPv4
ou 20.000 faixas IPv6, portanto o tamanho do lote (1000 por padrão) é no
máximo 20.000. A capacidade de todos os grupos com escopo de projeto
também conta contra uma cota por projeto e por organização, sendo cada
faixa IPv6 contada três vezes. Mantenha `max_entries` dentro da capacidade
dos grupos; além dela o Google recusa a alteração e o resultado informa
isso.

### Azure WAF

Regras personalizadas com uma condição `IPMatch` em uma política de WAF de
**Front Door** ou **Application Gateway**. O driver gerencia as regras
chamadas `{prefix}1`, `{prefix}2`, ... (`ShieldonBans1`, ... por padrão)
com prioridades de `azure_first_priority` em diante (90 a 99 por padrão), e
deixa todas as outras regras e configurações da política como as leu. Uma
regra comporta no máximo 600 faixas, então os banimentos são divididos em
quantas regras forem necessárias, até `azure_max_rules` (10 por padrão).

1. Crie (ou escolha) a política de WAF associada ao endpoint do Front Door
   ou ao Application Gateway. Mantenha livres as prioridades de
   `azure_first_priority` a `azure_first_priority + azure_max_rules - 1`: a
   sincronização se recusa a rodar enquanto outra regra ocupar uma delas.
2. Registre um aplicativo no Entra ID, crie um segredo de cliente para ele
   e conceda à sua entidade de serviço, apenas na política, um papel
   personalizado com:
   - Front Door:
     `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` e
     `/write`;
   - Application Gateway:
     `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     e `/write`
   ([permissões de rede](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Configure `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, padrão, ou `application_gateway`), e
   opcionalmente `azure_rule_prefix`, `azure_first_priority`,
   `azure_max_rules`, `azure_values_per_rule`, `azure_match_variable` e
   `azure_ipv6` (abaixo) (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php`
   lista os que são lidos do `.env`).

O endereço que uma regra compara:

- O Front Door tem `SocketAddr`, o endereço que se conectou ao Front Door,
  e `RemoteAddr`, o endereço original do cliente, geralmente de
  `X-Forwarded-For`, que o cliente pode escrever
  ([regras de restrição de IP](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` é o par TCP, que o Front Door repassa como
  `X-Azure-SocketIP` e acrescenta como a entrada mais à direita de
  `X-Forwarded-For`; `RemoteAddr` corresponde a `X-Azure-ClientIP`, que a
  Microsoft diz poder "ser sobrescrito arbitrariamente por um usuário"
  ([cabeçalhos HTTP do Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  O driver usa `SocketAddr` por padrão, um endereço que um cliente banido
  não consegue alterar. `azure_match_variable` precisa concordar com o
  cabeçalho de onde o Shieldon lê o IP do cliente: com `SocketAddr`, leia
  `X-Azure-SocketIP` (ou a entrada mais à direita de `X-Forwarded-For`),
  nunca `X-Azure-ClientIP`, ou o Shieldon bane um endereço que o cliente
  escreveu e a regra de borda compara outro (um `X-Forwarded-For` forjado
  poderia até fazer o endereço de outra pessoa ser bloqueado). A
  predefinição de proxy confiável `azure` lê `X-Azure-SocketIP`. Defina
  `RemoteAddr` apenas quando um proxy confiável ficar na frente do Front
  Door e o Shieldon ler o endereço que ele encaminha.
- Regras do Application Gateway comparam `RemoteAddr`, o endereço da
  conexão, e seu `IPMatch` aceita apenas IPv4
  ([regras personalizadas](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  banimentos IPv6 ficam de fora como `unsupported`.
- As referências do Front Door não informam se `IPMatch` aceita IPv6,
  portanto banimentos IPv6 ficam de fora lá também, a menos que
  `azure_ipv6` esteja definido; teste na sua política antes de ativá-lo,
  pois uma escrita recusada interrompe também os banimentos IPv4.

Limites ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 regras personalizadas por política em ambos, compartilhadas com as suas
próprias regras; 600 faixas de IP por regra personalizada (Front Door
clássico) ou por condição de correspondência (Front Door Standard e
Premium); 540 faixas de IP por condição de correspondência no Application
Gateway, 600 com CRS 3.2 ou DRS. `azure_values_per_rule` é 600 no Front
Door e 540 no Application Gateway por padrão (no máximo 600), e as
prioridades do Application Gateway vão de 1 a 100. O driver se recusa a
gravar mais de `azure_max_rules × azure_values_per_rule` entradas (6.000
ou 5.400 por padrão); mantenha `max_entries` dentro disso.

## O IP real do cliente atrás de uma borda

Atrás de uma borda, a conexão vem da borda: todo banimento recairia sobre o
endereço da borda. Defina `SHIELDON_TRUSTED_PROXY_PRESET`
(`shieldon.trusted_proxies.preset`) para a borda, e o Shieldon lê o
cliente a partir do cabeçalho da borda, somente quando a conexão vier das
faixas publicadas da borda (ou dos proxies listados em
`shieldon.trusted_proxies.proxies`), percorrendo `X-Forwarded-For` da
direita para a esquerda. Uma predefinição por vez: as bordas enviam
cabeçalhos diferentes.

| Predefinição | Cabeçalho | Faixas confiáveis | Fontes |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Faixas de IP da Cloudflare | [HTTP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | Servidores voltados à origem do CloudFront (`CLOUDFRONT_ORIGIN_FACING`) | [Custom origin behaviour](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json syntax](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (ou `gcp`) | `X-Forwarded-For`, menos o endereço do próprio balanceador de carga | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | a tag de serviço `AzureFrontDoor.Backend` | [Front Door headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [origin security](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [service tags download](https://www.microsoft.com/download/details.aspx?id=56519) |

- O balanceador de carga do Google acrescenta `client, load-balancer` a
  `X-Forwarded-For`, portanto a predefinição pula uma entrada após cada
  salto vindo das faixas do Google, e somente então; um proxy reverso
  próprio na frente do PHP não desloca o cliente.
- `X-Azure-SocketIP` é o endereço que as regras `SocketAddr` do Front Door
  comparam; o cabeçalho `X-Azure-ClientIP`, gravável pelo cliente, nunca é
  lido.
- Um Application Load Balancer da AWS não possui faixas publicadas:
  adicione as sub-redes dele a `proxies`. Atrás do CloudFront e de um ALB,
  a predefinição confia em ambos.
- As faixas acompanham o Shieldon, com a respectiva data de publicação.
  `php artisan shieldon:edge-ranges [preset]` busca as listas da Cloudflare
  e da AWS (ou lê o arquivo de tags de serviço do Azure com `--file`, já
  que a Microsoft o publica atrás de uma página de download) e as armazena
  no banco de dados (uma linha da tabela `shieldon_files`), que passa então
  a prevalecer sobre os dados embutidos. Todo servidor lê essa mesma cópia,
  então execute-o em um único servidor, semanalmente. Uma requisição lê a
  cópia do armazenamento de cache de configurações (a tabela em caso de
  miss e depois uma vez por `cache_ttl`), e uma atualização a grava no
  cache imediatamente; um worker de longa duração a mantém em memória por
  um minuto. Nada é buscado durante uma requisição. O Google documenta suas
  faixas apenas em texto, portanto elas mudam junto com uma versão do
  Shieldon.
- `shieldon:doctor` avisa quando as faixas em uso têm mais de 90 dias ou
  quando a cópia armazenada não pode ser lida ou usada. O painel exibe a
  mesma cópia e a edita ([Faixas de rede da borda](#faixas-de-rede-da-borda));
  uma atualização posterior substitui essas edições.

Isso cobre apenas o próprio `Visitor` do Shieldon. O `TrustProxies` e o
`Request::ip()` do Laravel não são tocados, portanto configure-os também
para o restante da aplicação (para Cloudflare, confie nas faixas dela e
leia `CF-Connecting-IP`, ou use um pacote que faça isso). Com um
balanceador de carga entre a borda e o PHP, veja
[Executando em vários servidores](several-servers.md).

## Veja também

- [fail2ban](fail2ban.md): bloqueio em um único servidor acessado
  diretamente, sem uma borda.
- [EDGE.md](../../3.x/design/EDGE.md): o design da sincronização, para
  contribuidores.
- [Comandos Artisan](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
