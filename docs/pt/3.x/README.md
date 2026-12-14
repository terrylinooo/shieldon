# Documentação do Shieldon 3.x

Os guias para instalar, configurar e operar o Shieldon 3.x, um firewall de aplicação web para PHP com integração nativa para Laravel. Comece por [Instalação](installation.md) e [Como funciona](how-it-works.md); os demais podem ser lidos em qualquer ordem. A página inicial do projeto é o [README](../../../README.md).

Os guias abaixo destinam-se a quem instala e administra o Shieldon; seus nomes de arquivo estão em letras minúsculas. Os documentos de design para contribuidores ficam à parte, em [design/](#para-contribuidores), com nomes em letras maiúsculas. Um guia com mais de 400 linhas começa com uma lista de suas seções.

## Primeiros passos

| Documento | O que aborda |
|---|---|
| [Instalação](installation.md) | Requisitos, o pacote, migrações, o middleware, o endereço do cliente atrás de um CDN ou balanceador de carga, o worker de fila, a limpeza agendada, a primeira conta do painel, atualização do Shieldon (3.x). |
| [Como funciona](how-it-works.md) | Os termos, as camadas, o pipeline de inspeção, veredictos, regras, filtros e banimentos. |
| [Configuração](configuration.md) | As seções de `config/shieldon.php`, configurações em tempo de execução e as páginas voltadas ao visitante e suas traduções. |

## Proteção

| Documento | O que aborda |
|---|---|
| [Componentes de regras](rule-components.md) | Ordenação e ativação dos estágios no painel, a verificação de ordem, componentes criados sem código, teste de uma requisição. |
| [Honeypot](honeypot.md) | URLs chamariz ocultas no seu JavaScript que banem quem requisitar uma delas. |
| [Sondas de scanner](scanner-probes.md) | Negação dos caminhos que scanners de vulnerabilidade tentam acessar e banimento de quem insiste. |
| [Banir requisições feitas para outros sites](cross-site-bans.md) | Por que uma requisição que um navegador fez para outro site não é banida por padrão e a opção que a bane. |
| [O cookie JavaScript](javascript-cookie.md) | Desafiar clientes que não executam JavaScript e manter clientes AJAX e de API funcionando. |
| [Drivers de CAPTCHA](captcha.md) | Imagem, prova de trabalho, quebra-cabeça deslizante, reCAPTCHA e Turnstile: o que cada um comprova e quanto custa. |

## Operações

| Documento | O que aborda |
|---|---|
| [Alertas](alerts.md) | Alertas de banimento por e-mail, Slack, Discord e Telegram, e a proteção contra enxurrada de alertas. |
| [Firewalls de borda](edge-firewalls.md) | Envio de banimentos permanentes para Cloudflare, AWS WAF, Google Cloud Armor ou Azure WAF, e leitura do endereço do cliente atrás de uma borda. |
| [Bloqueio no servidor com fail2ban](fail2ban.md) | Descarte de endereços banidos em um único servidor acessado diretamente. |
| [Execução em vários servidores](several-servers.md) | Qual estado fica onde e o que cada servidor deve compartilhar. |
| [Limitações conhecidas](known-limitations.md) | Compromissos e restrições importantes a considerar. |

## O painel administrativo e automação

| Documento | O que aborda |
|---|---|
| [Painel administrativo](admin-panel.md) | As páginas do painel, o log de auditoria, a página System e seu próprio logotipo. |
| [Contas do painel](panel-accounts.md) | Contas, papéis e permissões, autenticação de dois fatores e como permitir a entrada dos usuários da sua própria aplicação. |
| [API REST](api.md) | Chaves de API, endpoints, erros, limites e o documento OpenAPI. |
| [openapi.json](openapi.json) | O documento OpenAPI 3.1 da API REST, mantido em sincronia com o código por um teste. |
| [Agentes de IA e MCP](mcp.md) | O servidor MCP, suas ferramentas, aprovações e limites rígidos, e conexão de um cliente. |
| [Comandos Artisan e a facade](artisan.md) | Todos os comandos, a facade `Shieldon` e os eventos. |

## Além do Laravel

| Documento | O que aborda |
|---|---|
| [Extensão](extending.md) | Estágios, drivers de CAPTCHA e configurações personalizadas. |
| [Sem Laravel](without-laravel.md) | PHP puro e WordPress: o front controller, honeypot, sondas, alertas e sincronização de borda. |

## Atualização

[UPGRADE.md](../../../UPGRADE.md) lista o que mudou desde a versão 2.x e como migrar uma instalação 2.x; [CHANGELOG.md](../../../CHANGELOG.md) lista as alterações por versão.

## Para contribuidores

Os documentos em `design/` são os contratos de design pelos quais o código e as revisões são avaliados. Usuários não precisam deles.

| Documento | O que aborda |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Objetivos, camadas, fluxo de requisição, padrões, estrutura de diretórios, linhas de base de segurança e desempenho, testes. |
| [EDGE.md](../../3.x/design/EDGE.md) | O design da sincronização com firewalls de borda e como cada driver se comunica com seu provedor. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | O que foi construído em cada fase e o que vem a seguir. |
