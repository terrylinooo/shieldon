# Comandos Artisan e a facade

[Toda a documentação](README.md)

Tudo o que o painel faz também pode ser feito a partir do servidor. Esta
página lista os comandos Artisan do Shieldon, a facade `Shieldon` para o
seu próprio código e os eventos que o Shieldon dispara.

## Comandos

| Comando | |
|---|---|
| `shieldon:install [--force]` | Publica a configuração e os arquivos do painel; oferece executar as migrations e criar o primeiro Proprietário. `--force` sobrescreve uma configuração publicada anteriormente. |
| `shieldon:admin {task} [username]` | Gerencia as contas do painel: `create`, `password`, `delete`, `list`, `reset-2fa`. Veja [Contas do painel](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Verifica a configuração; `--edge` também solicita a lista de cada provedor de borda. A página Sistema do painel executa as mesmas verificações. |
| `shieldon:ban {ip} [--seconds=]` | Bane um endereço, em definitivo ou por um tempo. Um CAPTCHA não pode removê-lo. |
| `shieldon:unban {ip} [--keep-counters]` | Remove um banimento e reinicia as contagens do endereço (`--keep-counters` as mantém, portanto um cliente ainda acima de um limite continua sendo desafiado). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Lista as permissões e os banimentos armazenados, do mais recente ao mais antigo (`--type`: `allow`, `deny` ou `temporary_deny`; 50 por página). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Exclui regras expiradas, logs antigos, entradas antigas do log de auditoria e solicitações de aprovação antigas; agende diariamente. |
| `shieldon:migrate-config {path} [--dry-run]` | Converte um `config.json` da versão 2.x em configurações. Veja [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Cria o arquivo de armadilhas do honeypot, lista suas armadilhas (`--json`: os caminhos, para um build sem Vite) ou verifica se nenhuma rota responde a uma delas. Veja [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Exibe a ordem de inspeção em vigor e os estágios alternados pela página Componentes de regra; `--reset` os restaura para `shieldon.stages`, após confirmação (`--force` sem terminal). Veja [Componentes de regra](rule-components.md). |
| `shieldon:alert-test` | Envia um alerta de teste para todas as rotas e relata o resultado de cada uma. Veja [Alertas](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Envia os banimentos permanentes aos firewalls de borda; agende-o. Veja [Firewalls de borda](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Atualiza as faixas publicadas da borda para o preset de proxy confiável, no banco de dados que todos os servidores leem; agende semanalmente. `--file` lê um arquivo baixado do provedor (as service tags do Azure); `--path` grava um arquivo em um diretório, para uso em PHP puro. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` e
`shieldon:pipeline --reset` são registrados no
[log de auditoria](admin-panel.md).

## A facade

As mesmas ações pelo código:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

A facade também oferece `unban($ip, resetCounters: false)`, `allow($ip,
seconds: ...)` para uma permissão que expira, `revokeAllow($ip)`,
`resetCounters($ip)`, `settings()` (as configurações em vigor),
`updateSettings($values, forget: [...])` para retornar chaves ao valor da
configuração, e `prune($logDays)`.

`updateSettings()` grava configurações diretamente, sem a
[verificação de ordem](rule-components.md) para as chaves `pipeline.*`;
mantenha a ordenação pelo painel e por `shieldon:pipeline`.

## Eventos

Toda ação dispara um evento (`Shieldon\Core\Events\IpBanned`,
`VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) pelo
despachante de eventos do Laravel, portanto você pode ouvi-los como a
qualquer outro evento. [fail2ban](fail2ban.md) mostra um listener que
registra cada banimento permanente. Uma solicitação de aprovação de um
agente dispara `Shieldon\Laravel\Events\ApprovalRequested`.

## Veja também

- [Instalação](installation.md): os comandos para executar e agendar.
- [Estendendo o Shieldon](extending.md).
