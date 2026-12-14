# Honeypot

[Toda a documentação](README.md)

Scanners extraem endpoints de API dos scripts de um site e os testam. O honeypot dá a eles alguns para encontrar: URLs chamariz que parecem endpoints de pagamento, pedido e conta, ocultas no seu JavaScript compilado, que nenhuma pessoa jamais requisita. Esta página aborda o que acontece quando uma é requisitada, as requisições que são negadas sem banimento, como configurar as armadilhas com o plugin do Vite e como mantê-las funcionando. Fora do Laravel, consulte [Sem Laravel](without-laravel.md).

![O honeypot: shieldon:honeypot generate grava caminhos chamariz em shieldon-honeypot.json; o plugin do Vite espalha código chamariz pelos chunks de JavaScript compilados; um scanner que requisita um chamariz é negado e banido, enquanto uma requisição cross-site de navegador é negada e registrada, mas não banida por padrão.](../../images/honeypot.svg)

## O que uma armadilha faz

Uma requisição para uma armadilha, com qualquer método, é negada e o endereço é banido por `honeypot.ban_seconds` (um dia; 0 ou null em definitivo, o que também o envia aos [firewalls de borda](edge-firewalls.md); um banimento que expira permanece na aplicação). Ela é registrada com o motivo `honeypot`, e [alertada](alerts.md) como `honeypot_ban`. A duração do banimento pode ser alterada em tempo de execução no cartão do estágio na página [Componentes de regras](rule-components.md).

## Acertos que não banem

Alguns acertos são negados sem banimento, para que ninguém possa voltar o honeypot contra os seus próprios visitantes:

- A requisição de um navegador que não é o próprio script do site fazendo fetch: somente `Sec-Fetch-Site` `same-origin` (ou `none`), `Sec-Fetch-Dest` `empty`, `Sec-Fetch-Mode` `cors` (ou `same-origin`) e ausência de `Sec-Purpose` são banidos. Um `<img>` em outro site apontando para uma armadilha, um link para uma delas e um `<a ping>` ou `<link rel=prefetch>` em HTML publicado pelos seus usuários não banem ninguém. Uma requisição sem nenhum desses cabeçalhos (scanners, scripts, clientes de linha de comando) é banida, a menos que envie `Sec-Purpose` (um prefetch ou prerender).

  Os cabeçalhos são a palavra do cliente: um scanner que envia `Sec-Fetch-Site: cross-site` em toda requisição escapa do banimento. Cada requisição dele a uma armadilha continua sendo negada e registrada, mas seu endereço não é banido para o restante do site. Para bani-lo mesmo assim, ative `honeypot.ban_cross_site` (no painel, *Ban requests made for other sites*, desativado por padrão): uma requisição que informa `Sec-Fetch-Site: cross-site` ou `same-site` passa então a banir independentemente do que digam seus outros cabeçalhos. O preço é o ataque que o padrão evita: qualquer página que seus visitantes abrirem pode então colocar uma armadilha em um `<img>` e fazer com que sejam banidos. Uma armadilha fica oculta nos seus scripts, então uma página precisa ler o seu bundle para encontrar uma; consulte [Banir requisições feitas para outros sites](cross-site-bans.md).
- Um endereço interno (loopback, privado, CGNAT). Atrás de um proxy no qual o `TrustProxies` não confia, todo cliente se parece com o proxy; bani-lo baniria todo mundo. Confie primeiro nos seus proxies; `shieldon:doctor` avisa quando todos os endereços são confiáveis, pois um `X-Forwarded-For` forjado pode então fazer qualquer endereço ser banido em um servidor acessível sem o proxy.

## Configurando

1. Gere o arquivo de armadilhas e faça commit dele junto com a aplicação:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Isso grava `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) com caminhos como `/api/v2/payments/paypal/capture/8f3a1c` ou `/billing/invoices/2210984/pdf`. Um caminho que uma rota da sua aplicação, o painel ou o formulário de desafio responde nunca é gerado. `shieldon.honeypot.count` e `shieldon.honeypot.keywords` guardam os padrões.

2. Adicione o plugin do Vite, que lê o arquivo quando você faz o build:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Ele adiciona código nomeando as armadilhas (mapas de endpoints, tabelas de rotas, helpers de requisição) ao início, meio e fim do primeiro, do do meio e do último chunk JavaScript, após a minificação. O código nunca é chamado: não executa nada e não requisita nada. Source maps continuam corretos; CSS e outros arquivos não são tocados, nem um bundle de servidor (SSR). Liste-o antes de plugins que calculam hashes ou listam os arquivos compilados (subresource integrity, o manifesto de precache de uma PWA), para que eles vejam o código final. Ele não faz nada sob `vite dev` e não precisa de nenhum pacote adicional.

   | Opção | O que faz |
   |---|---|
   | `file` | O arquivo de armadilhas, relativo ao diretório da configuração do Vite (`shieldon-honeypot.json`). |
   | `base` | O caminho de uma aplicação servida em um subdiretório, como `'/shop'`, inserido antes de cada armadilha. |
   | `positions` | Onde o código entra em um chunk (`['start', 'middle', 'end']`). |
   | `chunks` | Um filtro dos chunks a utilizar. |
   | `missing` | `'warn'` (o padrão), `'error'` ou `'ignore'` quando não houver arquivo de armadilhas. |
   | `enabled` | `false` desativa o plugin. |

3. Faça o deploy com o arquivo de armadilhas. O provider roteia cada armadilha pelo firewall, de modo que uma armadilha é capturada mesmo quando o middleware `shieldon` roda apenas no grupo `web`. Execute `php artisan route:cache` em produção: sem ele, toda requisição lê o arquivo de armadilhas e registra suas rotas (o doctor avisa). Gere o cache das rotas novamente após um novo arquivo de armadilhas; sob o Octane, reinicie os workers. Em [vários servidores](several-servers.md), o arquivo vai junto com cada deploy, como o código.

### Sem o Vite

`php artisan shieldon:honeypot list --json` imprime os caminhos como uma lista JSON para o seu build colocar em um script, da maneira que preferir: como strings que qualquer scanner lendo o script tomaria por endpoints. O arquivo é JSON simples, então você também pode editar os caminhos manualmente (`shieldon:doctor` avisa caso ele deixe de ser legível).

### Ziggy e Wayfinder

As rotas de armadilha não têm nome, então `@routes` do Ziggy e as rotas nomeadas do Wayfinder nunca as listam em uma página; em vez disso, elas recebem o valor padrão de rota `_shieldon_trap`. Se alguma ferramenta sua listar o caminho de todas as rotas, exclua as rotas com esse valor padrão. O Wayfinder também gera um arquivo de action por controller, sendo o do `HoneypotController` com os caminhos das armadilhas sob um nome revelador: nunca o importe (nem um barrel do namespace `Shieldon`), ou exclua `resources/js/actions/Shieldon` após `php artisan wayfinder:generate`.

## Gerenciando as armadilhas

`shieldon:honeypot list` mostra as armadilhas; `shieldon:honeypot check` falha caso alguma rota da aplicação tenha passado a responder a uma delas; `shieldon:doctor` informa quantas armadilhas existem ou se o honeypot não está configurado. Para rotacionar as armadilhas, execute `generate --force`, recompile o front-end e faça o deploy de ambos juntos. O estágio lê um arquivo de armadilhas novo ou editado na requisição seguinte, mas com rotas em cache as rotas das armadilhas continuam sendo as cacheadas até que você execute `php artisan route:cache` novamente (reinicie também os workers do Octane).

O Laravel corresponde rotas diferenciando maiúsculas e minúsculas, portanto `/API/V2/...` para uma armadilha `/api/v2/...` só chega ao firewall onde o middleware `shieldon` roda em todas as requisições; nos demais casos retorna 404, como para qualquer caminho desconhecido. As rotas são registradas mesmo enquanto o estágio está desativado, e respondem 404.

## Onde ele fica na ordem

`HoneypotRule` está em `shieldon.stages` e ativado por padrão; sem um arquivo de armadilhas, ele não faz nada além de um `stat()` por requisição. Mantenha-o abaixo da regra de IP, das regras armazenadas e dos rastreadores confiáveis, como fica por padrão (caso contrário, a [verificação de ordem](rule-components.md) avisa): um endereço permitido e um rastreador confiável, que renderiza scripts e pode seguir uma URL encontrada, o ignoram.

Um cliente que reivindica o user agent de um rastreador que o estágio de rastreadores confiáveis não pôde verificar (orçamento de consultas esgotado ou falha de DNS) é banido por no máximo 10 minutos; com esse estágio desativado, abaixo do honeypot ou com `deny_impostors` como `false`, nada verifica a alegação e ele é banido como qualquer outro. Um visitante que já está sob banimento temporário recebe a página de desafio em uma armadilha, como em qualquer página: o banimento vem após o banimento temporário. Permita seus próprios monitores e scanners de segurança antes de apontá-los para o site.

## Veja também

- [Sondas de scanner](scanner-probes.md): o outro estágio que bane por uma URL que nenhum visitante solicita.
- [Banir requisições feitas para outros sites](cross-site-bans.md).
- [Comandos Artisan](artisan.md): `shieldon:honeypot`.
