# Configuração

[Toda a documentação](README.md)

O Shieldon é configurado em `config/shieldon.php`, e muitas de suas opções também podem ser alteradas em tempo de execução pelo painel administrativo. Esta página relaciona as seções do arquivo às páginas que as explicam, informa quais opções o painel pode alterar e como os valores armazenados são colocados em cache, e aborda as páginas voltadas ao visitante e suas traduções.

## config/shieldon.php

Tudo está em `config/shieldon.php`, documentado seção por seção (publique-o com `php artisan shieldon:install`):

| Seção | O que contém |
|---|---|
| `enabled` | Desativar o firewall sem remover o middleware (`SHIELDON_ENABLED`). |
| `stages` | As regras e filtros a executar, em ordem. Adicione suas próprias classes. Consulte [Como funciona](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Listas e limites de cada estágio. |
| `bans` | Duração do banimento temporário e escalada. Consulte [Como funciona](how-it-works.md). |
| `honeypot`, `probes` | Arquivo de armadilhas e banimento do honeypot; catálogo, grupos, padrões, exceções e banimento das sondas de scanner. Consulte [Honeypot](honeypot.md) e [Sondas de scanner](scanner-probes.md). |
| `captcha` | O driver de CAPTCHA (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), suas chaves e a rota do desafio. Consulte [Drivers de CAPTCHA](captcha.md). |
| `pages` | Um link de contato para pessoas bloqueadas por engano; se as páginas exibem o motivo. Consulte [abaixo](#paginas-e-traducoes). |
| `panel` | Caminho do painel administrativo, domínio, middleware, modo de login, tempo de inatividade, dias no dashboard e logotipo. Consulte [Painel administrativo](admin-panel.md) e [Contas do painel](panel-accounts.md). |
| `api`, `mcp` | Chaves e limites da API REST; chave seletora e aprovações do servidor MCP. Consulte [API REST](api.md) e [Agentes de IA e MCP](mcp.md). |
| `settings` | Como as configurações em tempo de execução são mantidas em cache. Consulte [abaixo](#configuracoes-em-tempo-de-execucao). |
| `logs`, `audit` | Retenção e fila dos logs; retenção do log de auditoria. |
| `notifications` | Para onde os alertas são enviados (e-mail, Slack, Discord, Telegram, qualquer canal de notificação) e com que frequência. Consulte [Alertas](alerts.md). |
| `edge`, `trusted_proxies` | Os firewalls de borda e suas credenciais; leitura do endereço do cliente atrás de uma borda. Consulte [Firewalls de borda](edge-firewalls.md). |
| `database`, `counters`, `dns` | A conexão e os nomes das tabelas, e os armazenamentos de cache para contadores e respostas DNS. Consulte [Execução em vários servidores](several-servers.md). |

A [página System](admin-panel.md) do painel lista cada variável de ambiente que o arquivo lê, com sua chave de configuração e o valor em vigor.

## Configurações em tempo de execução

Muitas opções também podem ser alteradas em tempo de execução, pelo painel administrativo ou com `Shieldon::updateSettings()`: as listas das regras, os limites e janelas dos filtros, banimentos e escalada, o driver de CAPTCHA, as opções das páginas, a retenção de logs, os eventos de notificação, as opções do honeypot e das sondas de scanner, a ordem e os interruptores do pipeline, e os firewalls de borda (`Shieldon\Core\Settings\SettingsSchema` lista as chaves). Um valor armazenado substitui o do arquivo até ser redefinido ("Use config value" no painel). A lista de estágios, conexões e rotas são lidas apenas do arquivo, assim como todas as credenciais, exceto as dos firewalls de borda.

![A página Configurações: upload do seu próprio logotipo e configurações em tempo de execução para driver de CAPTCHA, retenção de logs, eventos de notificação e páginas de visitante, cada uma mostrando seu valor de configuração.](../../images/panel-settings.png)

As opções de um estágio ficam em seu cartão na página [Componentes de regras](rule-components.md), e não na página Configurações; as dos firewalls de borda ficam na página [Firewalls de borda](edge-firewalls.md).

As configurações armazenadas são lidas da tabela de configurações uma vez e colocadas em cache em `settings.cache_store` (null para o armazenamento padrão) por `settings.cache_ttl` segundos (uma hora; 0 lê a tabela em toda requisição). Uma alteração grava imediatamente as novas configurações no cache, para que servidores que compartilham o armazenamento as vejam na requisição seguinte; com um armazenamento que não é compartilhado (`file`), os demais servidores veem a alteração quando seu cache expira. Sob o Octane, um worker mantém as configurações com as quais iniciou até reiniciar.

Toda requisição que passa pelo middleware `shieldon` precisa dessas configurações, quaisquer que sejam os estágios: até que a tabela de configurações exista, ou enquanto o cache tiver expirado e o banco de dados estiver fora do ar, essas requisições falham em vez de passarem sem verificação, e o mesmo ocorre se um valor armazenado editado manualmente não se ajustar ao formato esperado. Definir `enabled` como `false` pula o Shieldon sem lê-las.

## Páginas e traduções

As páginas de desafio, rejeição e fila são views Blade com traduções em inglês, chinês tradicional, chinês simplificado e japonês. Publique-as para alterá-las:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Um `layout.blade.php` publicado deve manter `@stack('styles')` dentro de sua tag `<style>`: a página de desafio envia os estilos do driver para lá (os do quebra-cabeça deslizante, ou os de um driver próprio seu que implemente `HasStyles`). Um layout publicado antes da existência do driver deslizante não possui essa diretiva, e o quebra-cabeça é exibido sem estilo; publique-o novamente ou adicione a linha. `php artisan shieldon:doctor` avisa quando o driver é o deslizante e um layout publicado não tem a stack, ou quando uma view de desafio publicada não tem o bloco `@push('styles')`.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) adiciona um link para pessoas bloqueadas por engano: uma URL `http(s)` ou `mailto`, ou um caminho; qualquer outro valor é omitido e registrado em log. `pages.show_reason` adiciona o código do motivo, como `minutely_limit`, às páginas e ao JSON; consulte [Veredictos](how-it-works.md).

## Veja também

- [Instalação](installation.md).
- [Comandos Artisan e a facade](artisan.md): `Shieldon::updateSettings()`.
- [Extensão](extending.md): configurações personalizadas.
