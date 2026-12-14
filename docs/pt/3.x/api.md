# API REST

[Toda a documentação](README.md)

Uma API REST em `{panel.path}/api/v1` (`/shieldon/api/v1`) permite que
scripts e agentes leiam e alterem o que o painel faz. Esta página aborda
a criação de chaves, chamadas à API, paginação e erros, limites, o
documento OpenAPI e a documentação da API no painel. Agentes de IA também
podem usar as mesmas chaves por meio do [servidor MCP](mcp.md).

## O que ela cobre

A API lê e altera o dashboard, as regras, os logs, os firewalls de borda
(status, sincronização, teste de conexão e listas de bloqueio), as
configurações em vigor (somente leitura), o log de auditoria e o
relatório da [página Sistema](admin-panel.md) (`GET /system`, somente
leitura, sem as verificações de rede). Ela usa uma chave de API, nunca
uma sessão: sem cookie, sem token CSRF.

Contas, chaves de API, configurações e credenciais de borda são
alteradas apenas no painel. Lá, alterar uma configuração requer
`settings:update`; gerenciar contas, criar uma chave, alterar uma
credencial de borda e fazer uma alteração no pipeline que afrouxe a
proteção também pedem novamente a senha (ou um código)
([modo sudo](panel-accounts.md)). O pipeline e os componentes de regra
ainda não estão na API.

Defina `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) para
desativar a API; com rotas em cache, execute `php artisan route:cache`
novamente. `shieldon.api.middleware` é executado antes da verificação da
chave. As chaves pertencem às contas próprias do painel, portanto no
modo gate a API e a página Chaves de API não existem.

## Chaves

![Página Chaves de API: botões para conectar um agente de IA ou criar uma chave, a tabela de chaves com suas contas, escopos e limites, expiração e último uso, e o cartão do endpoint do servidor MCP.](../../images/panel-api-keys.png)

Crie uma chave na página Chaves de API do painel (`api_keys:create`; ela
pede a senha novamente após 15 minutos). Dê a ela um nome, uma validade
(90 dias, a menos que você escolha outra, `shieldon.api.key_days`, no
máximo `shieldon.api.max_key_days`, 365; apenas Proprietários podem criar
uma chave que nunca expira), opcionalmente os endereços ou faixas CIDR
de onde ela pode ser usada e seu próprio limite de taxa por minuto (no
máximo `shieldon.api.max_rate_limit`, 1.000), e marque os escopos. Apenas
permissões que você mesmo possui podem ser marcadas, e apenas as de
visualização vêm marcadas de início, então uma chave só lê, a menos que
você dê mais a ela. Uma chave criada para um agente também pode exigir a
aprovação de uma pessoa para suas escritas; veja
[Agentes de IA e MCP](mcp.md).

A chave é exibida uma única vez, com um botão de copiar: `shd_` e o ID
da chave, seguido do segredo. O Shieldon guarda apenas um hash SHA-256 do
segredo, então uma chave perdida não pode ser recuperada; crie outra e
revogue a antiga. O prefixo `shd_` permite que scanners de segredos
identifiquem uma chave vazada (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Uma chave nunca faz mais do que a sua conta: as permissões da conta são
lidas a cada requisição, então a chave perde um escopo no instante em que
a conta o perde. Uma chave que nunca expira para de funcionar assim que
sua conta deixa de ser Proprietário. Excluir uma conta revoga suas chaves
junto com ela. A página lista cada chave com sua conta, escopos (e o que
resta deles quando a conta perdeu alguns), validade e último uso
(horário e endereço); revogar uma chave (`api_keys:delete`) interrompe o
uso dela imediatamente.

A criação, a revogação e toda alteração feita com uma chave vão para o
[log de auditoria](admin-panel.md), sob o nome da chave e o da sua conta;
o mesmo acontece com uma chave recusada (segredo incorreto, expirada,
vinda de um endereço não permitido ou sem expiração com uma conta que
não é mais Proprietário).

## Chamando a API

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Paginação e erros

As listagens aceitam `page` e `per_page` (no máximo 100) e respondem
`{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`.
Todo erro tem um único formato, qualquer que seja a causa:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Status | Quando |
|---|---|---|
| `unauthenticated` | 401 | Sem chave ou chave recusada. |
| `forbidden` | 403 | A chave não possui a `permission` que a resposta informa. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Com um cabeçalho `Allow` listando os métodos aceitos pelo caminho. |
| `conflict` | 409 | O endereço já possui uma regra. |
| `invalid` | 422 | Com `fields`. |
| `throttled` | 429 | Com `retry_after`. |
| `server_error` | 500 | A exceção nunca é exibida. |

## Limites

- Cada chave pode enviar `shieldon.api.rate_limit` (60) requisições por
  minuto, a menos que tenha recebido seu próprio limite; as respostas
  trazem `X-RateLimit-Limit` e `X-RateLimit-Remaining`.
- Um endereço que envia 20 chaves recusadas em um minuto é bloqueado
  pelo restante desse minuto.
- Um banimento feito com uma chave está sujeito aos
  [limites rígidos](mcp.md) do servidor MCP: recusado com `invalid` e um
  `refusal` informando o motivo (`reserved`, `never_block`, `allowed`,
  `trusted_bot`, `unchecked`), ou `throttled` com `refusal: "limit"` ao
  ultrapassar o limite de banimentos por hora da chave
  (`shieldon.api.bans_per_hour`, 20, a menos que a chave tenha recebido seu
  próprio limite).
- Uma chave cujas escritas precisam da aprovação de uma pessoa apenas lê
  aqui: uma escrita que ela tente fazer recebe `forbidden` com
  `approval_required: true` (faça pelo servidor MCP ou use uma chave sem
  aprovação).

## O documento OpenAPI

O documento OpenAPI 3.1 é servido em `/shieldon/api/v1/openapi.json` (com
uma chave) e mantido em [openapi.json](../../3.x/openapi.json); cada
operação informa sua permissão em `x-shieldon-permission`.

## No painel

![Página Documentação da API: a aba API REST com a URL base desta instalação, botão de download do OpenAPI, cabeçalho de autenticação e parâmetros de paginação.](../../images/panel-api-docs.png)

O link **Documentação da API** no canto superior direito do painel (para
contas com `api_keys:view`) abre o mesmo documento, exibido no painel: a
aba **API REST** mostra a URL base desta instalação e se a API está
ativa, como autenticar, o formato de erro e a paginação, depois cada
endpoint por tag com o escopo necessário, seus parâmetros, corpo e
respostas, e um exemplo de `curl` com `shd_YOUR_KEY` no lugar da chave,
além do botão **Baixar openapi.json**. Nada ali envia requisições. A
página é exibida no idioma do painel; o documento baixado permanece em
inglês. O painel o lê de `GET {panel.path}/api/docs/openapi.json` usando
sua sessão, gerado pelo mesmo `OpenApi::document()` da cópia da API e
do arquivo versionado, com a URL desta instalação como servidor. A aba
**MCP** é descrita em [Agentes de IA e MCP](mcp.md).

## Veja também

- [Agentes de IA e MCP](mcp.md): as mesmas chaves, para agentes de IA.
- [Contas do painel](panel-accounts.md): as permissões das quais os
  escopos de uma chave são obtidos.
