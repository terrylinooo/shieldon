# Componentes de regras

[Toda a documentação](README.md)

A página **Componentes de regras** (*Rule components*) do painel ordena os estágios de inspeção, ativa-os e desativa-os, reúne suas opções e cria novos componentes sem código. Esta página explica de onde vem a ordem, a verificação de ordem que avalia cada alteração, como alterações feitas por várias pessoas são isoladas entre si, os componentes criados no painel e o teste simulado (*dry run*) que avalia uma requisição contra o pipeline. Para os estágios em si, consulte [Como funciona](how-it-works.md).

## A página

![A página Componentes de regras: cada estágio de inspeção como um cartão na ordem em que é executado, com o que decide, quanto custa em uma requisição, suas opções, um interruptor e botões para subir e descer.](../../images/panel-components.png)

A página (`components:view`) lista cada estágio do pipeline como um cartão, na ordem em que é executado: o que decide e o que custa em uma requisição (verificado em memória, uma consulta ao banco de dados, gravações de contadores ou consultas DNS), suas opções (as configurações que ficavam na página Configurações, salvas a partir do cartão com `settings:update`), um interruptor e botões para cima e para baixo. Um leitor de tela anuncia cada movimentação ("Request frequency moved to position 3 of 12"). Toda alteração passa a valer a partir da requisição seguinte e é registrada no [log de auditoria](admin-panel.md).

Quatro permissões cobrem a página:

| Permissão | O que permite |
|---|---|
| `components:view` | Visualizar a página, verificar uma ordem e testar uma requisição. |
| `components:create` | Criar um componente. |
| `components:update` | Alterar um componente, salvar a ordem e os interruptores, e restaurar o pipeline para a configuração. |
| `components:delete` | Excluir um componente. |

![A aba Sobre da página Componentes de regras: como funciona o pipeline de inspeção e a verificação de ordem no servidor relatando que não há nada a corrigir.](../../images/panel-components-about.png)

A aba **Sobre** (*About*) da página explica como a ordem funciona e lista o que a [verificação de ordem](#a-verificacao-de-ordem) encontra na ordem em edição; a aba exibe um ponto quando há erros ou avisos.

## De onde vem a ordem

`shieldon.stages` permanece como o padrão, e a página armazena apenas o que você altera sobre ele, em três configurações que somente esta página modifica (o endpoint de Configurações as recusa):

- `pipeline.order`: a ordem, armazenada apenas quando difere do padrão.
- `pipeline.enabled` e `pipeline.disabled`: os estágios ativados ou desativados em relação ao seu padrão. Um estágio que você nunca alternou continua seguindo a configuração.

Eles são mesclados com a configuração em cada requisição:

- Sem nada salvo, os estágios configurados são executados na sua ordem. Os estágios próprios do Shieldon omitidos por `shieldon.stages` também são listados, desativados, após o estágio integrado que os precede na ordem padrão; os componentes criados no painel ficam antes do primeiro filtro, desativados.
- Uma ordem salva é mantida. Um estágio adicionado desde então (uma classe adicionada a `shieldon.stages`, um novo componente) é posicionado após o estágio que o precede na ordem padrão; um estágio que não existe mais é omitido e indicado por `shieldon:doctor` e pela página até que a ordem seja salva novamente.
- Um estágio em `pipeline.disabled` fica desativado, um em `pipeline.enabled` fica ativado e qualquer outro fica ativado quando `shieldon.stages` o lista. Assim, adicionar uma classe a `shieldon.stages`, ou remover uma, continua funcionando depois que a página salvou uma ordem, a menos que esse estágio tenha sido alternado lá.

Um estágio desativado nunca é instanciado, portanto seu construtor não custa nada e opções inválidas nele não podem quebrar uma requisição.

### Voltar para a configuração

A página marca cada interruptor definido ali ("Set here"). **Voltar para a configuração** (*Back to the configuration*, `components:update`, auditado; a API é `DELETE /shieldon/api/components/pipeline`) descarta todas as três configurações. Sua confirmação informa quantos componentes criados ali serão desativados (um componente fica desativado a menos que seja ativado ali), e a ação é avaliada como uma ordem: uma redefinição que deixe as regras armazenadas desativadas enquanto os banimentos estiverem ativos pede a senha novamente.

`php artisan shieldon:pipeline --reset` faz o mesmo pelo servidor: lista os estágios que desativa e o que a verificação de ordem encontra em seguida, e pede confirmação; sem um terminal (em um script de deploy), exige `--force`. Também é registrado no log de auditoria. `shieldon:pipeline` sozinho imprime a ordem em vigor e quais estágios a página alternou; o mesmo fazem `shieldon:doctor` e a [página System](admin-panel.md).

## A verificação de ordem

Toda ordem é avaliada no servidor antes de ser salva (e toda alteração em um componente que esteja ativado), e a página mostra o que encontra enquanto você edita. Uma ordem com erro é recusada (422, com os achados). Apenas estágios que declaram o que são ([`DescribedStage`](extending.md)) são avaliados.

Algumas regras se aplicam a qualquer estágio, pelo que ele declara fazer:

| Achado | Tipo | Por quê |
|---|---|---|
| Um estágio que pode permitir é executado abaixo de um filtro | erro para estágios próprios do Shieldon, aviso para um componente ou estágio da aplicação | O visitante que ele deixa passar é contado, e pode ser desafiado, antes. Um componente pode fazer isso de propósito (contar todos, depois deixar uma API passar pela verificação de cookie). |
| Um estágio que nega ou desafia (não é filtro, e não pode permitir) é executado abaixo de um filtro | aviso | A requisição é contada primeiro, e o filtro pode desafiá-la ou bani-la em vez disso. |
| Uma consulta DNS que não pode permitir é executada antes de um estágio mais barato que nega | aviso | A requisição que o estágio barato negaria custa uma consulta. |
| Todos os estágios estão desativados | aviso | Toda requisição passa livremente. |

Outras protegem o que um administrador espera dos estágios próprios do Shieldon, pelo seu id:

| Achado | Tipo | Por quê |
|---|---|---|
| As regras armazenadas (`rule_list`) são executadas abaixo de um estágio que bloqueia (não é filtro), exceto a regra de IP e um estágio que pode permitir (a próxima linha) | erro | Um endereço permitido na página Rules ainda pode ser bloqueado. |
| Um estágio que pode permitir, exceto a regra de IP, é executado acima das regras armazenadas | erro para os rastreadores confiáveis, aviso para um componente ou estágio da aplicação | Quem ele deixa entrar pula os banimentos manuais e temporários. |
| A regra de IP (`ip`) é executada abaixo de um estágio que bloqueia, exceto as regras armazenadas | erro | Sua lista de permissão deixa de prevalecer. |
| As regras armazenadas são executadas acima da regra de IP | aviso | Um banimento prevalece sobre a lista de permissão de IP. |
| Um componente ou estágio da aplicação que pode permitir é executado acima da regra de IP | aviso | Quem ele deixa entrar pula a lista de negação de IP. |
| Um estágio que bloqueia (não é filtro) e não pode permitir, exceto a regra de IP, as regras armazenadas e um estágio que solicita banimentos, é executado acima dos rastreadores confiáveis | aviso | Um mecanismo de busca real que corresponda a ele é bloqueado antes de ser verificado. |
| Um estágio que solicita banimentos (o honeypot, as sondas de scanner) é executado acima de um estágio que pode permitir, exceto a regra de IP e as regras armazenadas | aviso | Quem aquele estágio deixaria entrar, como um rastreador confiável, é banido em vez disso. |
| O limite de usuários on-line é executado sem o filtro de frequência acima dele | aviso | Um bot que descarta seu cookie ocupa um lugar a cada requisição. |
| As regras armazenadas estão desativadas enquanto os banimentos temporários estão ativados | aviso | Banimentos são gravados e nada age sobre eles. |

Portanto, mantenha o [honeypot](honeypot.md) e as [sondas de scanner](scanner-probes.md) abaixo da regra de IP, das regras armazenadas e dos rastreadores confiáveis, como ficam por padrão.

### Alterações que afrouxam o firewall

Uma alteração que introduz um achado que afrouxa o firewall pede a senha novamente como as demais alterações sensíveis (423 até que seja fornecida): todos os estágios desativados, as regras armazenadas desativadas enquanto banimentos temporários estão ativados, ou um componente ou estágio da aplicação que pode permitir posicionado acima das regras armazenadas ou da regra de IP (quem ele deixa entrar, por um cabeçalho ou user agent que qualquer um pode enviar, pula os banimentos ou a lista de negação de IP). Isso vale para salvar uma ordem, alterar um componente que esteja ativado (uma negação transformada em permissão) e para a redefinição. É a mesma [janela de confirmação](panel-accounts.md): dentro de 15 minutos após fornecer a senha não há solicitação, e o cartão de achados ainda aponta o que a alteração afrouxa.

## Salvando ao mesmo tempo

Alterações na ordem e nos componentes são feitas uma por vez sob um lock de cache (`settings.cache_store`), e cada uma é avaliada em relação ao estado dentro do lock, para que duas pessoas salvando ao mesmo tempo não possam armazenar juntas o que nenhuma verificação permitiria; quem esperar tempo demais recebe um 409 e tenta novamente. O lock é tão confiável quanto o armazenamento: um sem locks, ou o driver `null` ou `array`, não trava nada entre duas requisições, e `file` ou `apc` travam apenas em um servidor (`shieldon:doctor` avisa isso quando há componentes em uso).

A página também envia de volta a versão do pipeline que carregou (`version` em `GET /shieldon/api/components`, um hash das três configurações e dos componentes armazenados) junto com um salvamento, uma redefinição ou uma alteração em um componente: se outra pessoa tiver alterado o pipeline desde então, o servidor responde 409, a página o carrega novamente, mantém sua edição ajustada a ele e você salva de novo. Um script que chama a API do painel pode omitir `version` e prevalecer com a última alteração.

`Shieldon::updateSettings()` e `shieldon:migrate-config` gravam configurações diretamente, sem verificação de ordem e sem lock. `updateSettings()` também aceita as chaves `pipeline.*`, portanto uma ordem gravada dessa forma não é avaliada; `migrate-config` nunca as grava (ele informa quais classes adicionar a `shieldon.stages`). Mantenha a ordenação restrita à página e ao `shieldon:pipeline`.

## Componentes criados no painel

Com `components:create`, crie um componente sem código: um nome, para que serve, de uma a 20 condições e se uma requisição deve atender a todas ou a qualquer uma delas, e então permitir, negar ou desafiar. Uma condição lê o caminho, o método, um cabeçalho (está presente, é igual a, contém), o user agent (contém, é igual a) ou o endereço (em uma faixa IPv4 ou IPv6), e pode ser negada.

### Como um caminho é correspondido

- O caminho de uma requisição é lido de duas maneiras, ambas decodificadas uma vez: como o roteador do Laravel o corresponde (a `/` final removida, depois decodificado, de modo que `//` inicial, `.`, `..` e uma `/` codificada permanecem), e resolvido, com esses elementos colapsados. Assim, `/%61dmin` e `/admin/` resultam em `/admin` de ambas as formas, enquanto `/x/../admin`, `//admin` e `/admin%2F` são outras rotas para o roteador (uma rota catch-all os responde) e `/admin` quando resolvidos. Outros roteadores podem ler um caminho de forma diferente; como uma permissão exige ambas as leituras, isso peca pelo excesso de cautela. "Começa com" nunca considera um segmento vazio como abaixo do caminho, portanto `/webhooks//x` não está sob `/webhooks`.
- Um componente que nega ou desafia corresponde quando suas condições se cumprem em qualquer uma das leituras, então `/x/../admin` ainda é bloqueado por uma negação em `/admin`; um que permite corresponde apenas quando se cumprem em ambas, de modo que `/x/../webhooks` ou `/webhooks/../admin` não podem se aproveitar de uma permissão escrita para `/webhooks`. Uma condição de caminho negada segue a mesma regra: uma negação em "POST e não `/api`" bloqueia `POST /login/../api`.
- O caminho de uma condição é escrito já resolvido (o formulário recusa escapes `%`, `//`, `.`, `..` e `/` final).
- "É" compara o caminho inteiro; "começa com" para em um segmento, portanto `/webhooks` corresponde a `/webhooks` e `/webhooks/github`, mas não a `/webhooksevil`; um `*` em um padrão representa qualquer sequência de caracteres, incluindo `/`.
- Um método `GET` também corresponde a `HEAD`, que o Laravel roteia da mesma forma.

Não há expressões regulares, portanto uma condição não pode ser tornada lenta; um padrão comporta no máximo 8 `*` e é correspondido em tempo O(n·m) no pior caso (comprimento do caminho vezes comprimento do padrão, ambos limitados).

### Usando um componente

Uma requisição bloqueada por um componente é registrada com o motivo `custom_rule` e o nome do componente. Um novo componente começa desativado: teste uma requisição primeiro, depois ative-o e salve a ordem.

Componentes são armazenados na tabela `shieldon_components` (no máximo 100) e colocados em cache junto com as configurações (`settings.cache_store`, `settings.cache_ttl`); cada servidor constrói um componente uma vez por versão da tabela, e somente os componentes ativados são lidos, de modo que um site que não executa nenhum não paga nada por eles.

Uma linha que não se ajusta mais ao formato (editada manualmente no banco de dados) é listada na página com o que está errado e pode ser excluída ali. Enquanto estiver desativada nada a lê; enquanto estiver ativada toda requisição pelo middleware falha com 500, já que o firewall falha de forma fechada em vez de pular uma regra, até que seja excluída na página; `shieldon:doctor` falha nela até lá.

Componentes não podem ler a query string ou o corpo (um `Visitor` não guarda nenhum dos dois). Para qualquer coisa que uma condição não consiga expressar, escreva um [estágio próprio seu](extending.md).

## Testar uma requisição

A página executa uma requisição de exemplo (endereço, método, caminho, user agent, cabeçalhos) pela ordem salva ou pela que está em edição, e informa qual estágio a decidiria e por quê. Apenas os estágios verificados em memória são executados: as regras armazenadas, os rastreadores confiáveis, a regra de DNS reverso e os filtros são pulados, de modo que o teste não conta, não grava e não consulta nada.

## Veja também

- [Como funciona](how-it-works.md): os estágios e seus veredictos.
- [Extensão](extending.md): estágios próprios seus, que aparecem nesta página.
- [Limitações conhecidas](known-limitations.md): a API REST e o servidor MCP ainda não leem nem alteram o pipeline.
