# Alertas

[Toda a documentação](README.md)

O Shieldon avisa quando bane um endereço: por e-mail, no Slack, no Discord
ou no Telegram, sem nenhum pacote extra. Esta página aborda como configurar
as rotas, testá-las, escolher os eventos, a proteção contra inundação e o
envio de alertas por outros canais. Fora do Laravel, veja
[Sem Laravel](without-laravel.md).

## Configurando as rotas

Defina as rotas desejadas no `.env` e deixe as demais de fora:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` mapeia cada canal para a sua rota: `mail`
aceita um endereço ou uma lista deles. Nada é enviado enquanto nenhuma rota
estiver definida.

Em seguida, envie um alerta de teste para cada rota:

```bash
php artisan shieldon:alert-test
```

Ele envia imediatamente, sem passar pela fila, e informa para cada rota se
o alerta saiu ou por que não: o que o serviço respondeu ("Telegram
answered with HTTP 400: Bad Request: chat not found") ou qual configuração
está malformada. `shieldon:doctor` também verifica as rotas, sem enviar.

## Eventos

`notifications.events` lista os eventos que disparam um alerta:

| Evento | Quando |
|---|---|
| `ban_escalated` | Um banimento temporário se tornou permanente ([escalonamento](how-it-works.md)). |
| `temporary_ban` | Um visitante desafiado foi banido por um tempo; frequente em um site movimentado. |
| `manual_ban` | Um administrador baniu um endereço. |
| `honeypot_ban` | Um cliente requisitou uma [URL chamariz](honeypot.md) e foi banido. |
| `probe_ban` | Um cliente insistiu em sondar [caminhos que scanners tentam](scanner-probes.md) e foi banido; frequente em qualquer site público. |
| `stage_ban` | Um [estágio próprio](extending.md) negou um visitante e pediu um banimento. |
| `approval_requested` | Uma escrita de chave de API aguarda aprovação de uma pessoa; veja [Agentes de IA e MCP](mcp.md). |

O padrão é `ban_escalated` e `approval_requested`. A página Configurações
do painel administrativo pode alterar essa lista. `approval_requested` é
exclusivo da integração Laravel (o Core não tem aprovações): o service
provider o adiciona às opções da configuração qualquer que seja o
`SettingsSchema` vinculado, portanto a página Configurações e
`GET {panel}/api/settings` o listam junto com os demais.

## Como os alertas são enviados

- **Em fila.** Os alertas são notificações em fila, portanto a requisição
  banida nunca aguarda um servidor de e-mail ou um webhook. Um worker de
  fila os envia, e uma falha na entrega falha o seu job, que o `--tries`
  do worker tenta novamente. `notifications.queue` escolhe a conexão e a
  fila, e os webhooks aguardam `notifications.timeout` (5) segundos por
  uma resposta.
- **Proteção contra inundação.** Um alerta de cada tipo por janela, de 10
  minutos por padrão (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, em segundos;
  `null` ou `0` envia todo alerta). Os banimentos seguintes são contados e,
  ao fim da janela, um resumo informa quantos houve ("Shop: 37 more
  temporary bans during this period"). Um job atrasado o envia, ou o
  próximo banimento daquele tipo, o que acontecer primeiro. Em uma conexão
  de fila `sync`, não há job atrasado: o resumo aguarda o próximo banimento
  daquele tipo e é descartado se nenhum ocorrer dentro do `lookback` (seis
  janelas, uma hora por padrão). A contagem fica no armazenamento de cache
  dos contadores (`shieldon.counters`), portanto todo worker e servidor que
  o compartilha compartilha o limite. As janelas seguem o relógio (10:00,
  10:10, ...), e não o primeiro banimento; alterar a janela descarta os
  resumos que ainda aguardam. No SQS, que atrasa um job em no máximo 15
  minutos, mantenha a janela dentro desse limite. `approval_requested` não
  sofre throttling, pois cada um aguarda uma decisão.
- **Segredos.** As URLs de webhook e o token do bot ficam no `.env`. A
  notificação em fila carrega apenas um ponteiro para a configuração,
  então eles nunca chegam à tabela `jobs` ou `failed_jobs`, e nunca
  aparecem nos erros, nos logs ou na saída dos comandos.
- **Texto das mensagens.** As mensagens usam `shieldon.notifications.locale`
  ou o locale atual da aplicação (inglês, chinês tradicional, chinês
  simplificado e japonês acompanham o pacote; publique-os com
  `--tag=shieldon-lang` para alterá-los). Defina `locale` se um middleware
  troca o locale por visitante. Elas são texto puro em todos os canais.

## Telegram

Crie um bot com o @BotFather, adicione-o ao grupo ou canal (ou inicie uma
conversa com ele) e use o id numérico do chat (`-100...` para grupos e
canais) ou o `@nome` de um canal público.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` aponta para o seu próprio servidor da
Bot API. O Telegram não consegue impedir que uma mensagem faça menção,
então um `@username` no nome da sua aplicação notifica esse membro; o
Discord não menciona ninguém.

## Outros canais

Defina `notifications.notification` como uma subclasse de
`Shieldon\Laravel\Notifications\FirewallAlert` com o método `to<Channel>()`
do seu canal e adicione a rota dele em `notifications.routes`. Para
alterar o que Slack, Discord e Telegram recebem, sobrescreva `toAlert()`.

Para qualquer outra necessidade, todo banimento dispara um evento que você
pode ouvir; veja [Comandos Artisan e a facade](artisan.md) e o exemplo do
[fail2ban](fail2ban.md).

## Veja também

- [Configuração](configuration.md).
- [Executando em vários servidores](several-servers.md): workers de fila
  e o armazenamento compartilhado de contadores.
