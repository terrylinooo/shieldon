# Agentes de IA e MCP

[Toda a documentação](README.md)

O Shieldon disponibiliza um servidor [MCP](https://modelcontextprotocol.io)
(Model Context Protocol) em `{panel.path}/mcp` (`/shieldon/mcp`), para
que um agente de IA como o Claude Code, ou qualquer outro cliente MCP,
possa ver o que o firewall bloqueia e por quê e, quando você permitir,
banir ou desbanir um endereço ou enviar os banimentos aos firewalls de
borda. Ele se autentica com uma chave de API, as mesmas chaves da
[API REST](api.md), e não pode fazer nada além dos escopos da chave. Esta
página aborda como ativar o servidor, criar uma chave para um agente, as
ferramentas, aprovações, os limites rígidos e como conectar um cliente.

## Ativando

O servidor é construído sobre o pacote oficial
[laravel/mcp](https://github.com/laravel/mcp) (`^1.4`), que o Shieldon
sugere, mas não exige:

```bash
composer require laravel/mcp
```

Com o pacote instalado, o endpoint existe; sem ele, ou com
`SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), a rota `/mcp` não
existe. Execute `php artisan migrate` após atualizar o Shieldon: as
solicitações aguardando aprovação ficam em `shieldon_approvals`, e as
chaves ganham duas colunas.

A rota é decidida quando as rotas são registradas. Se a aplicação fizer
cache delas (`php artisan route:cache` ou `optimize`, como ocorre na
maioria dos deploys), execute esse comando novamente após instalar
`laravel/mcp` ou alterar `SHIELDON_MCP_ENABLED`; com a configuração em
cache, execute `php artisan config:clear` (ou `config:cache`) antes, após
alterar o `.env`. A página Chaves de API e a página Sistema do painel
informam o status do endpoint a partir das rotas em cache, portanto nunca
o dão como pronto sem a rota registrada ("não está nas rotas em cache").

Assim como a API REST, o endpoint é stateless: sem sessão, cookie ou
token CSRF, uma chave em cada requisição
(`Authorization: Bearer shd_...`), o limite de taxa por minuto da chave
e nada no modo gate, onde chaves não existem. `shieldon.mcp.middleware`
é executado antes da verificação da chave.

## No painel

A página **Chaves de API** do painel possui um cartão **Conectar um
agente de IA (MCP)** (o botão no topo da página leva até ele). Ele
mostra:

- a URL do endpoint desta instalação, montada a partir do endereço pelo
  qual o painel é acessado e de `shieldon.panel.path` (e
  `shieldon.panel.domain`);
- se o servidor está pronto, desativado com `SHIELDON_MCP_ENABLED=false`,
  aguardando `laravel/mcp` (com a linha `composer require` para executar)
  ou ausente das rotas em cache;
- a chave recomendada (abaixo), as ferramentas com os escopos de que cada
  uma precisa e o comando do Claude Code mais um bloco `mcpServers` para
  copiar, com `shd_YOUR_KEY` no lugar da chave.

Logo após criar uma chave, o mesmo comando e bloco são mostrados já com
a nova chave preenchida. Essa é a única vez: o Shieldon guarda apenas o
hash da chave, então, depois que o cartão for fechado, a chave não pode
ser exibida novamente.

A aba **MCP** da **Documentação da API** do painel (o link no canto
superior direito, `api_keys:view`) é a referência completa: o endpoint e
se está disponível, o transporte (Streamable HTTP) e o cabeçalho da
chave, as configurações de clientes, as proteções e os limites rígidos, as
instruções que o servidor entrega aos agentes e cada ferramenta com seu
título, descrição, parâmetros (nome, tipo, se é obrigatório, descrição),
os escopos necessários, se realiza escrita, `dry_run` e aprovação. Ela é
gerada a partir das próprias definições de ferramentas do servidor
(`Shieldon\Laravel\Enums\McpTool`, a lista registrada pelo servidor),
portanto lista as ferramentas e seus parâmetros mesmo antes de instalar
`laravel/mcp`, e informa o que está faltando. Os parâmetros exigem o
Laravel 12.41 ou posterior; a aba avisa em versões anteriores do
Laravel. A aba é exibida no idioma do painel; o que o agente lê permanece
em inglês.

## Criando uma chave para um agente

Crie a chave na página [Chaves de API](api.md) do painel, como faria
para um script:

1. Dê um nome com o agente e onde ele roda ("Claude Code no notebook da
   Ada"), para que o log de auditoria e a página Aprovações digam quem
   solicitou.
2. Marque apenas os escopos exigidos pelas ferramentas que você deseja
   (abaixo). A visualização vem marcada de início, então uma nova chave
   apenas lê, a menos que você dê mais permissões.
3. Deixe **Escritas exigem aprovação de uma pessoa** marcada (o padrão).
   Os banimentos, desbanimentos e sincronizações do agente passam a
   aguardar na página Aprovações até alguém aprová-los.
4. Mantenha a validade curta, adicione os endereços de origem caso sejam
   fixos e defina **Banimentos por hora** abaixo do padrão, se desejar.

A configuração recomendada é uma chave que lê, mais `rules:create` (e
`rules:delete` ou `edge:sync`, se desejado) com aprovação ativada: o
agente investiga por conta própria e propõe alterações, e uma pessoa
decide. Desmarque a aprovação apenas para um agente em que você confie
para agir sozinho — e mesmo assim os limites rígidos abaixo continuam
valendo.

Uma chave cujas escritas exigem aprovação apenas lê na API REST: a fila
de aprovações pertence ao servidor MCP, portanto a mesma chave não pode
burlá-la fazendo escrita com `curl`. Uma tentativa de escrita lá é
recusada com 403, `error.approval_required: true` e uma mensagem
explicando o motivo.

## Ferramentas

| Ferramenta | O que faz | Escopos |
|---|---|---|
| `get_dashboard` | O que o firewall bloqueou no último dia e nos últimos dias, as regras mantidas, como está configurado | `dashboard:view` |
| `search_logs` | O log do firewall, do mais recente ao mais antigo, filtrado por endereço, ação, motivo e horário, paginado | `logs:view` |
| `list_rules` | As permissões e os banimentos armazenados, com validade e situação na borda | `rules:view` |
| `check_ip` | A situação de um endereço e se uma chave pode sequer bani-lo | `rules:view` |
| `explain_ip` | Por que um endereço foi bloqueado: sua regra (quem ou qual filtro, desde quando, até quando) e suas últimas entradas de log, resumidos em uma frase | `rules:view`, `logs:view` |
| `get_edge_status` | Os firewalls de borda, seus problemas de configuração e suas últimas sincronizações (nunca uma credencial) | `edge:view` |
| `ban_ip` | Bane um endereço que ainda não tem regra, por `seconds` ou em definitivo | `rules:create` |
| `unban_ip` | Remove um banimento e reinicia as contagens dos filtros, a menos que `reset_counters` seja `false` | `rules:delete` |
| `sync_edge` | Enfileira agora uma sincronização dos banimentos permanentes com os firewalls de borda | `edge:sync` |

O servidor lista apenas as ferramentas que a chave pode usar e verifica
os escopos novamente a cada chamada, conforme as permissões da própria
conta diminuam. As ferramentas chamam os próprios controllers e Core
Actions do painel, então um agente lê o que o painel mostra e uma
alteração passa pelas mesmas verificações.

### Ferramentas de escrita

Toda ferramenta de escrita aceita:

- `dry_run`: `true` responde o que a chamada faria (`would`), se
  aguardaria aprovação e, para um banimento, quantos banimentos ainda
  restam para a chave nesta hora, sem alterar nada. Nada é registrado
  para um dry run.
- `note`: o motivo, nas palavras do agente (no máximo 500 caracteres),
  exibido para a pessoa que aprova.

A resposta é `status: "done"` com o que foi feito ou, para uma chave
cujas escritas exigem aprovação, `status: "pending"` com o ID da
solicitação e sua expiração: nada aconteceu ainda, e o agente não deve
pedir novamente.

Uma recusa (um limite rígido, um endereço que já possui regra, nenhum
banimento para remover, nenhum firewall de borda ativo) retorna um erro
de ferramenta com uma mensagem sobre a qual o agente pode agir.

## Aprovações

![Página Aprovações: solicitações pendentes de uma chave de API de um agente de IA, cada uma com a alteração proposta, a nota do agente, a chave, quando e de onde foi solicitada, quando expira e botões para aprovar ou rejeitar.](../../images/panel-approvals.png)

A página Aprovações do painel (`approvals:view`) lista o que os agentes
solicitaram: a alteração descrita por extenso, a nota do agente, a
chave, quando e de onde pediu e quando a solicitação expira. Aprovar uma
solicitação (`approvals:update` e a permissão própria da alteração, para
que ninguém aprove o que não poderia fazer por conta própria) executa a
alteração imediatamente, registrada sob quem a aprovou; rejeitá-la não
faz nada. Cada solicitação é decidida uma única vez. As predefinições
Operador e Administrador podem aprovar; Visualizadores podem ver a
lista.

Ninguém precisa ficar vigiando a página: cada solicitação é enviada às
[rotas de alerta](alerts.md) assim que chega, informando a chave, a
alteração, o endereço e a nota do agente, com um link para a página. É o
evento `approval_requested`, ativado por padrão; remova-o de
`notifications.events` (na configuração ou na página Configurações) para
desativá-lo. Esses alertas não sofrem throttling, já que cada um aguarda
uma decisão. O link usa `app.url`, portanto inclua nela qualquer
subdiretório pelo qual a aplicação seja servida. Cada solicitação também
dispara `Shieldon\Laravel\Events\ApprovalRequested`, para um listener
próprio seu. Sem nenhuma rota configurada, nada é enviado e as
solicitações expiram sem serem vistas, portanto configure uma antes de
entregar chaves com aprovação ativada.

Uma chave pode ter até 50 solicitações aguardando ao mesmo tempo (uma
decidida ou expirada libera seu lugar), contadas sob um lock para que
requisições enviadas juntas não ultrapassem o limite. O lock fica no
cache store de configurações, que precisa ser compartilhado por todos os
servidores: redis ou database (`file` apenas em um único host; nunca
`array`).

Antes de uma solicitação aprovada ser executada, ela é verificada
novamente: a chave ainda precisa existir, não ter expirado e manter o
escopo, e a alteração ainda precisa ser possível, incluindo os limites
rígidos. Caso contrário, ela é marcada como falha, nada é feito e a
página explica o porquê. Uma solicitação não decidida em até
`shieldon.mcp.approval_minutes` (1440, um dia) expira. `shieldon:prune`
exclui solicitações decididas ou expiradas há mais de
`shieldon.mcp.approval_retention_days` (30) dias; o log de auditoria
mantém as decisões.

## Limites rígidos

Nenhuma chave, escopo ou aprovação passa por estes limites, tanto no
servidor MCP quanto na API REST. Uma chave nunca pode banir:

- uma faixa privada ou reservada (RFC 1918, loopback, link-local,
  documentação e outras faixas de propósito especial, IPv4 e IPv6);
- um endereço em `shieldon.edge.never_block`: os próprios endereços do
  servidor, seus load balancers, o escritório;
- um endereço permitido, na lista de permissão nas configurações ou como
  uma regra de permissão;
- um rastreador confiável, um crawler de mecanismo de busca ou de rede
  social verificado por DNS (`TrustedBotRule`), independentemente do que
  diga `edge.skip_trusted_bots`.

Se essas listas não puderem ser lidas, todo banimento feito com uma chave
é recusado até que possam. Além disso, cada chave faz no máximo
`shieldon.api.bans_per_hour` (20) banimentos por hora, ou o número que
lhe foi dado (0 a 1000; 0 para nenhum); acima disso, um banimento é
recusado até a hora terminar (429 com `Retry-After` na API REST). Um dry
run não entra na conta. Com aprovação ativada, cada banimento conta no
momento em que é solicitado, seja posteriormente aprovado, rejeitado ou
deixado expirar: o limite também restringe quantos banimentos um agente
pode propor. Pessoas banindo diretamente no painel não ficam sujeitas a
esses limites: elas veem o que estão banindo.

`check_ip` informa ao agente com antecedência se um endereço está
protegido (`never_banned_by_keys`), para que ele não precise tentar.

## Log de auditoria

Toda alteração feita pelo servidor MCP é registrada no
[log de auditoria](admin-panel.md) como feita com a chave (seu ID
público, seu nome e sua conta): o banimento, desbanimento ou
sincronização em si, cada solicitação de aprovação (`approvals.request`)
e cada banimento recusado por um limite rígido (`rules.ban_refused`).
Decisões são registradas sob a pessoa que as tomou (`approvals.approve`,
`approvals.reject`, `approvals.approve_failed`), e a alteração executada
por uma aprovação cita a solicitação de origem.

## Conectando um cliente

O endpoint usa o transporte Streamable HTTP do MCP. Use HTTPS fora da
sua própria máquina: a chave trafega em um cabeçalho.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Ou no `.mcp.json` do projeto, lendo a chave do ambiente para que ela
fique fora do repositório:

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Outros clientes.** Qualquer cliente MCP compatível com Streamable HTTP
que consiga enviar um cabeçalho funciona da mesma forma: a URL acima e
`Authorization: Bearer shd_...`. Um cliente que fale apenas stdio pode
acessá-lo por uma ponte como `mcp-remote` (o cabeçalho é passado por uma
variável de ambiente, sem espaço após os dois-pontos, já que alguns
clientes dividem argumentos por espaço):

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Depois pergunte, por exemplo: "Por que 203.0.113.7 foi bloqueado ontem?"
ou "Veja o que foi bloqueado na última hora e proponha banimentos para os
piores ofensores." Com a aprovação ativada, os banimentos aparecem na
página Aprovações para você aprovar.

## Mantendo uma chave segura

- Trate a chave como uma senha: guarde-a em uma variável de ambiente ou
  em um cofre de segredos, nunca em um arquivo versionado. O prefixo
  `shd_` permite que scanners de segredos identifiquem uma chave vazada;
  revogue-a na página Chaves de API e ela para imediatamente.
- Uma chave por agente e máquina, para que revogar uma interrompa apenas
  aquela e o log de auditoria as diferencie.
- Um agente lê texto não confiável (caminhos nos logs, user agents); com
  aprovação ativada, um prompt injetado em um log pode, no máximo, propor
  uma alteração que uma pessoa lerá em seguida.

## Veja também

- [API REST](api.md): as chaves e as mesmas ações sobre HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog):
  como o catálogo de ferramentas e a documentação da API são construídos,
  para contribuidores.
