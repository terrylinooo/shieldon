# Painel administrativo

[Toda a documentação](README.md)

O painel administrativo mostra o que o Shieldon bloqueou e permite alterar
as regras, os limites e os firewalls de borda sem precisar fazer deploy.
Esta página apresenta um tour pelas páginas do painel e, em seguida, aborda
o log de auditoria, a página Sistema e o seu próprio logotipo. Login,
contas, papéis e autenticação de dois fatores estão em
[Contas do painel](panel-accounts.md).

## Onde ele fica

O painel fica em `/shieldon` (`shieldon.panel.path`,
`SHIELDON_PANEL_PATH`), no próprio host da aplicação, a menos que
`shieldon.panel.domain` defina outro. Nada no painel abre sem fazer login,
em nenhum ambiente.

- A API JSON do painel roda sob `shieldon.panel.middleware` (`web`),
  portanto usa a sua sessão e verifica o token CSRF. Esse middleware deve
  iniciar uma sessão e verificar o token CSRF, como `web` faz: sem a
  verificação do token, outro site poderia banir endereços em seu nome.
- Toda resposta do painel proíbe a exibição em um frame
  (`X-Frame-Options` e CSP `frame-ancestors`).
- `shieldon.panel.path` não pode ficar vazio (o painel ocuparia a página
  inicial da aplicação); defina `shieldon.panel.enabled`
  (`SHIELDON_PANEL_ENABLED`) como `false` para desativar o painel. Com
  rotas em cache, execute `php artisan route:cache` novamente após
  ativá-lo ou desativá-lo.
- Os arquivos compilados do painel são publicados por `shieldon:install`;
  republique-os após cada atualização (veja
  [Instalação](installation.md)).

O painel possui um único visual claro; ele permanece claro mesmo em um
sistema configurado para modo escuro.

## As páginas

| Página | Permissão | O que mostra |
|---|---|---|
| Dashboard | `dashboard:view` | Requisições negadas, desafiadas e colocadas na fila nos últimos `panel.dashboard_days` dias (7; de 1 a 90), requisições bloqueadas por dia, as regras ativas, a configuração e a última sincronização dos firewalls de borda. |
| Regras | `rules:view` | As permissões e os banimentos armazenados, indicando a situação de cada banimento na borda; adicione, altere e remova-os. |
| Logs | `logs:view` | As requisições que o firewall barrou, filtradas por endereço IP, ação, motivo e horário. |
| [Componentes de regra](rule-components.md) | `components:view` | Os estágios de inspeção em ordem, suas opções e chaves de ativação, os componentes criados no painel e uma simulação (dry run). |
| [Firewalls de borda](edge-firewalls.md) | `edge:view` | Os provedores, suas configurações e última sincronização, os endereços que cada um mantém e as faixas das redes de borda. |
| [Configurações](configuration.md) | `settings:view` | As configurações em tempo de execução e o seu próprio logotipo. |
| [Sistema](#página-do-sistema) | `system:view` | Como a instalação está configurada e se está saudável. |
| [Usuários](panel-accounts.md) | `users:view` | As contas do painel, seus papéis e permissões. |
| [Log de auditoria](#log-de-auditoria) | `audit:view` | Quem alterou o quê. |
| [Aprovações](mcp.md) | `approvals:view` | O que agentes de IA solicitaram alterar. |
| [Chaves de API](api.md) | `api_keys:view` | As chaves para a API REST e o servidor MCP. |

![Dashboard do painel administrativo do Shieldon: requisições negadas, desafiadas e na fila nos últimos 7 dias, requisições bloqueadas por dia, as regras ativas e a configuração.](../../images/panel-dashboard.png)

![Página Regras: adicione uma permissão ou um banimento para um endereço IP, e as regras armazenadas com a situação de cada banimento na borda.](../../images/panel-rules.png)

![Página Logs: filtros por endereço IP, ação, motivo e horário, e as requisições que o firewall barrou.](../../images/panel-logs.png)

O servidor verifica a permissão em cada chamada de API; o painel apenas
oculta o que uma conta não pode usar.

## O menu da conta

A conta com a qual você está conectado fica no rodapé do menu: o botão
dela abre um menu com a sua **Conta** (senha e autenticação de dois
fatores), as **Chaves de API** (com `api_keys:view`), o idioma (English,
繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português
(Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia ou
العربية com layout da direita para a esquerda; o idioma padrão da
aplicação até você escolher um, que este navegador memoriza) e **Sair**.
O link **Documentação da API** no canto superior direito (com
`api_keys:view`) abre a referência da [API REST](api.md) e do
[MCP](mcp.md).

No modo gate, o menu mostra o usuário da aplicação e oferece apenas o
idioma; veja [Usando os usuários da sua aplicação](panel-accounts.md).

## Log de auditoria

Toda alteração feita no painel vai para um log de auditoria (a tabela
`shieldon_audit`): regras, configurações e credenciais de borda, os
componentes de regra e a ordem do pipeline, as listas de bloqueio e
faixas de borda, uma sincronização solicitada, o logotipo, contas, papéis
e permissões, a exigência de dois fatores e a senha e o segundo fator de
cada pessoa. O mesmo vale para:

- todo login e confirmação de uma alteração sensível (com o segundo fator
  usado: um código do aplicativo ou um código de recuperação e quantos
  restam);
- toda senha ou código incorreto (com o nome de usuário tentado e um
  código errado ao configurar um segundo fator) e logout;
- o que `shieldon:admin`, `shieldon:ban`, `shieldon:unban` e
  `shieldon:pipeline --reset` alteram, registrados como "artisan" e o
  nome do comando;
- toda chave de API criada ou revogada, toda alteração feita com uma
  chave e toda chave recusada (veja [API REST](api.md)), além de cada
  solicitação de aprovação e sua decisão (veja
  [Agentes de IA e MCP](mcp.md)).

Cada entrada informa quem (a conta, a chave de API e sua conta ou, no
modo gate, o e-mail, nome ou ID do usuário da aplicação), o quê, o
endereço ou a conta relacionada, os valores antes e depois, e o endereço
e navegador de origem. Alterações sem ninguém por trás (um banimento de
um filtro, a facade chamada pelo código da sua aplicação, os comandos
agendados) não são registradas.

Segredos nunca são registrados: nenhuma senha, código, segredo TOTP ou
código de recuperação, e uma credencial de borda é registrada apenas como
definida, limpa ou esquecida, pela sua chave. O nome é copiado para a
entrada, portanto continua legível mesmo depois que a conta é excluída.

![Página Log de auditoria: filtros por ator, área, evento e horário, e entradas para logins e regras adicionadas ou alteradas por contas do painel e por shieldon:ban na linha de comando, com o endereço e navegador de cada origem.](../../images/panel-audit.png)

A página Log de auditoria (contas com `audit:view`: Proprietários e
Administradores por padrão) lista as entradas da mais recente para a mais
antiga, filtradas por quem, área, evento e horário; cada uma se expande
para mostrar o que mudou. O log exibe o papel e as permissões de cada
conta e os endereços de onde as pessoas fazem login, incluindo detalhes
de contas que a página Usuários ocultaria, então conceda `audit:view`
com isso em mente. Salvar uma conta ou a exigência de dois fatores sem
alterações não cria nenhuma entrada. `shieldon:prune` exclui entradas
mais antigas que `shieldon.audit.retention_days` (365 dias; `null` mantém
todas) ou `--audit-days`.

## Página do sistema

A página Sistema (`system:view`: Proprietários e Administradores por
padrão) mostra como a instalação está configurada e se está saudável, para
que você não precise abrir o `.env` ou rodar o artisan para descobrir:

![Página Sistema: o cartão Instalação com as versões do Shieldon, PHP e Laravel, ambiente de produção, modo de depuração desativado, status da chave da aplicação, caminho do painel, modo de login e status do cache, mostrando a variável de ambiente e a chave de configuração de cada ajuste configurável.](../../images/panel-system.png)

- **Instalação:** as versões do Shieldon, PHP e Laravel, `APP_ENV`, modo
  de depuração, se `APP_KEY` está definida, o caminho do painel, o
  domínio e o modo de login, e se a configuração e as rotas estão em
  cache. Quando estiverem, uma alteração no `.env` só passa a valer
  após `php artisan config:cache` (ou `config:clear`), e ativar ou
  desativar o painel, a API REST ou o servidor MCP só passa a valer após
  `php artisan route:cache` (ou `optimize`); a página informa isso.
- **Recursos:** cada opção com seu valor atual e a variável de ambiente
  que a define: o firewall, o log e sua retenção, a API REST, o servidor
  MCP (desativado com `SHIELDON_MCP_ENABLED=false`, `laravel/mcp`
  instalado ou não, ausente nas rotas em cache, sua URL), o driver de
  CAPTCHA, o preset de proxy confiável, cada firewall de borda (não
  usado, pronto ou com configurações ausentes) e seu modo dry run, cada
  rota de alerta, a exigência de dois fatores, os stores de fila e de
  cache. Um valor salvo pelo painel é marcado como tal, com um link para
  a página Configurações, Firewalls de borda ou Usuários onde ele é
  alterado.
- **Onde os dados são mantidos:** os stores e as tabelas, e se cada
  servidor compartilha cada um deles; veja
  [Executando em vários servidores](several-servers.md).
- **Variáveis de ambiente:** todas as variáveis que `config/shieldon.php`
  lê, encontradas no próprio arquivo (sua cópia publicada ou a do
  pacote), com sua chave de configuração e o valor em vigor.
- **Verificações de saúde:** as verificações de `shieldon:doctor`,
  executadas sempre que a página é aberta, com OK, aviso, falha ou
  ignorado e a linha de detalhe. Elas não fazem chamadas de rede;
  **Executar verificações de rede** (também com `edge:test`, três por
  minuto) solicita a lista de cada firewall de borda, como faz
  `shieldon:doctor --edge`. O pipeline em vigor e os estágios alternados
  na página Componentes de regra também são listados.

A página é somente leitura. Uma credencial, `APP_KEY`, um token, uma URL
de webhook, um endereço de alerta ou uma URL com senha aparece apenas
como "definido" ou "não definido", e o texto que uma verificação cita de
fora (a mensagem de uma exceção, um erro de um provedor) tem os valores
secretos mantidos na configuração e nas credenciais salvas pela página
Firewalls de borda removidos, de modo que o erro de um provedor que cite
um segredo exibe `[hidden]`. O texto próprio do doctor e a própria
mensagem do Shieldon para uma configuração inválida (que cita sua chave
`shieldon.*` e nunca cita uma credencial) nunca são modificados. A
[API REST](api.md) entrega o mesmo relatório em `GET /system`, sem as
verificações de rede.

## Seu próprio logotipo

O logotipo do Shieldon no canto superior esquerdo pode ser substituído na
tela Configurações (`settings:update`): escolha um arquivo PNG, JPEG, WebP
ou SVG de até 256 KB, confira a pré-visualização e salve. "Restaurar o
logotipo padrão" traz de volta o que estiver definido em
`config/shieldon.php`, ou então o logotipo do Shieldon.

O logotipo é armazenado na tabela `shieldon_files`, para que todo
servidor exiba o mesmo, e é desenhado com 40 pixels de altura em uma
caixa própria no canto superior esquerdo, acima do menu e com a mesma
altura da barra superior, escalado para caber e nunca esticado; seu texto
alternativo (`alt`) é o nome da aplicação (`app.name`). O logotipo do
Shieldon, um arquivo vetorial, é desenhado na mesma caixa e acompanha os
arquivos compilados do painel, assim como o favicon, com seu escudo e
elefante.

Para definir um logotipo durante o deploy, informe em
`shieldon.panel.logo` (ou `SHIELDON_PANEL_LOGO`) uma URL ou um caminho em
`public/`; um logotipo enviado pelo painel prevalece sobre ele.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Os arquivos enviados são validados pelo seu conteúdo, nunca pelo nome ou
pelo tipo enviado pelo navegador, e qualquer outro formato é recusado. Um
SVG com scripts, manipuladores de eventos, declarações ou documentos
embutidos também é recusado, e os logotipos são exibidos exclusivamente
via `<img>`, onde um SVG não pode executar scripts. O logotipo é servido
a partir do próprio endereço do painel (`/shieldon/logo`) com seu
`Content-Type`, `X-Content-Type-Options: nosniff` e uma
`Content-Security-Policy` restritiva, portanto uma `Content-Security-Policy`
própria sua precisa apenas de `img-src 'self'` para ele; a
pré-visualização antes de salvar usa uma URL `blob:`.

## Veja também

- [Contas do painel](panel-accounts.md): login, papéis, autenticação de
  dois fatores e modo gate.
- [API REST](api.md) e [Agentes de IA e MCP](mcp.md): as ações do painel
  para scripts e agentes.
