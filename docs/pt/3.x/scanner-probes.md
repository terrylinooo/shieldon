# Sondas de scanner

[Toda a documentação](README.md)

Scanners de vulnerabilidade tentam os mesmos caminhos em todo site: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, o nome de uma web shell. O estágio `ProbeRule` nega essas requisições e bane o cliente que continua tentando. Esta página aborda o banimento, o catálogo de caminhos, como escolher grupos e escrever padrões, por que suas próprias rotas sempre vencem e como o estágio enxerga requisições que nenhuma rota responde. Fora do Laravel, consulte [Sem Laravel](without-laravel.md).

## O que faz

`ProbeRule` nega uma requisição para um caminho de sonda, com qualquer método, registrada com o motivo `scan_probe`, e bane o cliente assim que ele tiver feito `probes.ban_after` requisições desse tipo dentro de `probes.ban_window` segundos (3 em 10 minutos por padrão) por `probes.ban_seconds` (um dia; 0 ou null em definitivo, o que também o envia aos [firewalls de borda](edge-firewalls.md)). Cada sonda é negada de qualquer forma: a contagem apenas poupa uma pessoa que seguiu um único link antigo, enquanto um scanner tenta dezenas.

- A contagem é mantida no armazenamento de contadores, portanto é compartilhada pelos seus servidores quando o armazenamento também for (um armazenamento `array` a esquece após cada requisição, então nada é banido enquanto `ban_after` estiver acima de 1; o doctor avisa sobre isso).
- Ele soma a janela atual e a anterior, de modo que um scanner espaçando suas sondas até a borda da janela ainda seja contado.
- Ele conta um cliente IPv6 pela sua rede (`ipv6_prefix`, /64 por padrão), como faz o filtro de frequência; cada endereço capturado pela contagem é banido.
- Requisições que chegam juntas gravam um único banimento.
- O banimento é [alertado](alerts.md) como `probe_ban`, que vem desativado em `notifications.events` por padrão, pois sondas são o ruído de fundo de qualquer site público.

## O catálogo

Os caminhos vêm em grupos, mantidos em `Shieldon\Core\Probes\DefaultCatalogue` e atualizados com o pacote:

| Grupo | Exemplos |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, em qualquer profundidade |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (não `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` em qualquer profundidade; `/pma/`, `/adminer/` a partir da raiz |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | caminhos de Drupal, Joomla, Magento, TYPO3 e outros CMS |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` a partir da raiz |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` e seus arquivos compactados, `backup.zip`, `site.tar.gz`, `*.php.bak` e outras cópias de editor; `/backup/`, `/backups/` a partir da raiz |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | caminhos de roteadores, gateways VPN, Exchange, Tomcat, WebLogic e Solr |
| `php_files` | qualquer URL `.php`, `.asp`, `.aspx` ou `.jsp`; desativado por padrão, para uma aplicação que não serve nenhuma |

Um padrão que é uma palavra comum (`backups`, `adminer`, `actuator`) corresponde apenas a partir da raiz, então `/settings/backups` continua sendo seu.

## Escolhendo grupos e padrões

Em `config/shieldon.php`:

| Chave | O que contém |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Mantenha-o, para que atualizações tragam os caminhos que os scanners passaram a usar desde então; substitua-o para manter uma lista própria. |
| `probes.extra` | Seus próprios grupos, ou padrões adicionados a um grupo de mesmo nome. |
| `probes.disabled_groups` | Grupos desativados. |
| `probes.enabled_groups` | Grupos de `DefaultCatalogue::OFF` ativados. |
| `probes.patterns` | Seus próprios padrões. |
| `probes.exceptions` | Caminhos que nunca são sondas: aqueles que seu site serve sem uma rota, ou costumava servir (um site que migrou do WordPress mantém links antigos para `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | O banimento. |
| `probes.ban_cross_site` | Se uma requisição feita para outro site também bane; consulte [Acertos que não banem](#acertos-que-nao-banem). |
| `probes.catch_unrouted` | Se o middleware global `CatchProbes` é executado; consulte [abaixo](#alcancando-as-sondas-que-nenhuma-rota-responde). |

`DefaultCatalogue::OFF` nomeia os grupos desativados a menos que você os ative (`php_files`), e as duas configurações de grupos armazenam apenas as suas alterações sobre isso. Um grupo adicionado por uma versão posterior vem ativado, a menos que a versão o entregue em `OFF` porque pode capturar caminhos que uma aplicação comum serve; de qualquer forma, as escolhas que você salvou permanecem como estavam.

Na página [Componentes de regras](rule-components.md) do painel, o cartão do estágio ativa e desativa os grupos, recebe seus próprios padrões e exceções, define o banimento, lista os padrões de cada grupo e testa um caminho contra as opções salvas, exibindo a rota que o responde se houver (e se essa rota apenas consulta o caminho, veja abaixo); ele informa quando o estágio está desativado, situação em que nada é negado. As configurações do painel sobrescrevem a configuração do arquivo, como em todo o sistema.

## Escrevendo um padrão

Um padrão é escrito da mesma forma que os do catálogo, sem expressão regular:

| Padrão | Corresponde a |
|---|---|
| `/wp-login.php` | Esse caminho, a partir da raiz. |
| `/wp-admin/` | Uma `/` final: o caminho e tudo abaixo dele. |
| `/*.sql` | `*` representa quaisquer caracteres dentro de um segmento. |
| `**/.env` | Um primeiro segmento `**` corresponde em qualquer profundidade: `/.env`, `/api/.env` e `/laravel/core/.env` igualmente. |

Maiúsculas e minúsculas são ignoradas. Um padrão precisa de pelo menos 3 caracteres além de `*` e `/`, e no máximo 8 asteriscos, para que nenhum possa capturar todos os caminhos. Um padrão não pode terminar um segmento com ponto, pois nenhum caminho comparado o mantém.

Os caminhos são comparados decodificados e resolvidos, com `\` lido como `/`, cada segmento cortado em um byte NUL e sem pontos ou espaços finais, de modo que `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` e `/.env.` são todos `/.env`.

## Uma rota da sua aplicação sempre vence

Um caminho que uma rota responde nunca é uma sonda, digam o que disserem os padrões: uma aplicação que serve `/info.php` o mantém.

- Rotas que respondem a qualquer coisa não contam: a rota fallback, uma catch-all (apenas parâmetros, um dos quais aceita `/`, como `/{any}` com `->where('any', '.*')` ou `->where('page', '.+\.html')`) e as armadilhas do honeypot.
- Uma rota que consulta o caminho conta enquanto serve o caminho, e deixa de contar quando responde 404: uma composta apenas de parâmetros (`/{user}/{repo}`, `/{slug}`), ou um prefixo com um parâmetro que aceita `/` (`storage/{path}`, que serve o disco local, `/docs/{path}`). Assim, `/{slug}` mantém `/backup` se tiver essa página e o nega se não tiver, e `/storage/exports/data.sql` faz download enquanto o arquivo estiver lá. Isso também vale com o middleware `shieldon` nessa rota, ou global: o firewall deixou a requisição passar, a rota respondeu 404 e somente o estágio de sondas olha novamente (nenhum outro estágio conta a requisição duas vezes), a menos que um estágio tenha permitido a requisição diretamente (a lista de permissão, um rastreador confiável).
- Se um parâmetro aceita `/` é descoberto comparando seu padrão contra caminhos de exemplo, então um padrão incomum pode passar despercebido; dê a tal rota um segmento fixo, ou liste seus caminhos como exceções.
- A consulta usa o esquema e o host que a aplicação enxerga (rotas de domínio, rotas `https`, um host encaminhado por proxy confiável) e nunca faz binding de rota, portanto a requisição em andamento mantém seus models.
- Um caminho que uma rota responde apenas para outros métodos (um 405) também não é capturado.

`shieldon:doctor` lista os caminhos do catálogo que suas rotas fixas respondem, para que você saiba se a rota é intencional (adicione o caminho a `probes.exceptions` para indicar isso) ou se está servindo algo que não deveria.

### Single-page apps e rotas catch-all

Uma single-page app, ou uma rota catch-all, envia todo caminho para um único handler, portanto nenhum caminho de sonda jamais é "seu" para o estágio, e ele nega cada um antes que o handler seja executado. Cada requisição recebida por essa rota lê as configurações e compara seu caminho contra o catálogo (ambos construídos uma vez por container) antes de o handler rodar. Se o seu front-end roteia um caminho listado por um padrão (uma página `/backups`, uma tela `/adminer`), adicione-o a `probes.exceptions` ou desative o grupo dele; o testador do painel informa qual padrão captura um caminho.

## Alcançando as sondas que nenhuma rota responde

![Como uma sonda de scanner chega ao firewall: 404s sem rota são capturados pelo middleware global CatchProbes, rotas catch-all como fallback ou /{any} com where('any', '.*') são interceptadas em RouteMatched antes que seu handler seja executado, rotas de consulta são verificadas apenas quando respondem 404 (reexecutando apenas o estágio de sondas se o firewall já tiver rodado), e rotas fixas da aplicação sempre vencem.](../../images/probes.svg)

A maioria das sondas não corresponde a nenhuma rota, portanto o middleware `shieldon`, que roda em rotas, nunca as vê. O provider adiciona `CatchProbes` ao final do middleware global (`probes.catch_unrouted`, ativado por padrão), e escuta o evento `RouteMatched` do roteador:

- Quando o roteador escolhe o fallback ou uma rota catch-all para uma sonda, o firewall responde antes que o handler da rota seja executado, de modo que o handler nunca a vê.
- Caso contrário, o middleware deixa a requisição passar e age apenas em um 404. Então ele compila o catálogo (uma vez por container: por requisição sob o Octane também, como o pipeline) e, para uma sonda, executa o firewall na requisição.

Uma requisição respondida por uma rota fixa sua, incluindo a página inicial, custa apenas a leitura de um status e nada mais; o firewall é executado uma vez por requisição independentemente de onde ambos estejam posicionados. Uma requisição cujo cabeçalho `Host` o Symfony recusa (não é um nome de host, ou não é um dos seus hosts confiáveis) ainda é inspecionada e registrada; nenhuma rota sua conta como servindo-a.

O doctor avisa quando nada permite que o estágio veja essas requisições: `CatchProbes` removido do middleware global, ou `catch_unrouted` desativado sem o middleware `shieldon` ali. Uma página em cache à frente da aplicação (um CDN, um arquivo estático servido pelo servidor web) nunca chega ao PHP; tampouco uma sonda respondida pelo próprio servidor web, como `/.git/config` sob uma regra que nega dotfiles.

## Acertos que não banem

O restante funciona como no [honeypot](honeypot.md):

- Um endereço interno é negado, mas nunca banido.
- Um banimento manual permanece como está.
- Um cliente que reivindica o user agent de um rastreador confiável sem ser verificado é banido por no máximo 10 minutos.
- Uma requisição de navegador feita para outro site (um `<img>` na página de alguém apontando para `/.env`) é negada, mas não banida, a menos que você ative `probes.ban_cross_site`; consulte [Banir requisições feitas para outros sites](cross-site-bans.md) para ver o que essa opção captura e o que não captura.

Mantenha o estágio abaixo da regra de IP, das regras armazenadas e dos rastreadores confiáveis, como fica por padrão; permita seus próprios scanners de segurança antes de apontá-los para o site.

## Veja também

- [Honeypot](honeypot.md).
- [Banir requisições feitas para outros sites](cross-site-bans.md).
- [Componentes de regras](rule-components.md): o cartão do estágio e seu testador de caminhos.
