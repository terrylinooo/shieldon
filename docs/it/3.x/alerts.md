# Avvisi

[Tutta la documentazione](README.md)

Shieldon ti avvisa quando vieta un indirizzo: via email, su Slack, su
Discord o su Telegram, senza pacchetti aggiuntivi. Questa pagina copre
la configurazione dei canali di invio, il loro test, la scelta degli
eventi, la protezione dal flood e l'invio degli avvisi tramite altri
canali. Fuori da Laravel, consulta [Senza Laravel](without-laravel.md).

## Configurazione dei canali

Imposta i canali desiderati in `.env` e tralascia gli altri:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` associa ogni canale alla propria
destinazione: `mail` accetta un indirizzo o un elenco di indirizzi. Non
viene inviato nulla finché non è impostata alcuna destinazione.

Invia quindi un avviso di prova a ogni destinazione:

```bash
php artisan shieldon:alert-test
```

Invia subito, senza passare dalla coda, e indica per ogni canale se
l'avviso è partito oppure perché no: cosa ha risposto il servizio
("Telegram answered with HTTP 400: Bad Request: chat not found") o quale
impostazione non è valida. Anche `shieldon:doctor` controlla le
destinazioni, senza inviare nulla.

## Eventi

`notifications.events` elenca gli eventi che inviano un avviso:

| Evento | Quando |
|---|---|
| `ban_escalated` | Un ban temporaneo è diventato permanente ([escalation](how-it-works.md)). |
| `temporary_ban` | Un visitatore sottoposto a verifica è stato vietato temporaneamente; frequente su un sito trafficato. |
| `manual_ban` | Un amministratore ha vietato un indirizzo. |
| `honeypot_ban` | Un client ha richiesto un [URL esca](honeypot.md) ed è stato vietato. |
| `probe_ban` | Un client ha continuato a sondare [percorsi cercati dagli scanner](scanner-probes.md) ed è stato vietato; frequente su qualsiasi sito pubblico. |
| `stage_ban` | Un [tuo stage personalizzato](extending.md) ha negato un visitatore e chiesto un ban. |
| `approval_requested` | La scrittura di una chiave API attende l'approvazione di una persona; consulta [Agenti IA e MCP](mcp.md). |

I valori predefiniti sono `ban_escalated` e `approval_requested`. La
pagina Settings del pannello di amministrazione può modificare l'elenco.
`approval_requested` è specifico dell'integrazione Laravel (Core non ha
approvazioni): il service provider lo aggiunge alle scelte
dell'impostazione qualunque sia lo `SettingsSchema` associato, quindi la
pagina Settings e `GET {panel}/api/settings` lo elencano insieme agli
altri.

## Come vengono inviati gli avvisi

- **In coda.** Gli avvisi sono notifiche accodate, quindi la richiesta
  vietata non attende mai un server di posta o un webhook. Li invia un
  worker della coda e un invio fallito fa fallire il relativo job, che
  viene ritentato in base a `--tries` del worker. `notifications.queue`
  sceglie connessione e coda, mentre i webhook attendono una risposta per
  `notifications.timeout` (5) secondi.
- **Protezione dal flood.** Un avviso di ciascun tipo per finestra,
  10 minuti per impostazione predefinita (`SHIELDON_NOTIFY_THROTTLE_WINDOW`,
  in secondi; `null` o `0` invia ogni avviso). I ban successivi vengono
  conteggiati e, una volta chiusa la finestra, un unico riepilogo indica
  quanti ce ne sono stati ("Shop: 37 more temporary bans during this
  period"). Lo invia un job ritardato oppure il ban successivo di quel
  tipo, a seconda di quale arriva prima. Su una connessione di coda `sync`
  non c'è alcun job ritardato: il riepilogo attende il ban successivo di
  quel tipo e viene scartato se non ne arriva nessuno entro `lookback`
  (sei finestre, un'ora per impostazione predefinita). Il conteggio
  risiede nello store di cache dei contatori (`shieldon.counters`), così
  ogni worker e ogni server che lo condivide condivide anche il limite. Le
  finestre seguono l'orologio (10:00, 10:10, ...), non il primo ban;
  cambiare la finestra fa perdere i riepiloghi ancora in attesa. Su SQS,
  che ritarda un job al massimo di 15 minuti, mantieni la finestra entro
  tale durata. `approval_requested` non è soggetto a throttle, poiché
  ciascuna richiesta attende una decisione.
- **Segreti.** Gli URL dei webhook e il token del bot restano in `.env`.
  La notifica accodata trasporta solo un puntatore alla configurazione,
  quindi non raggiungono mai le tabelle `jobs` o `failed_jobs` e non
  compaiono mai negli errori, nei log o nell'output dei comandi.
- **Testo.** I messaggi usano `shieldon.notifications.locale`, oppure la
  lingua corrente dell'applicazione (sono inclusi inglese, cinese
  tradizionale, cinese semplificato e giapponese; pubblicali con
  `--tag=shieldon-lang` per modificarli). Imposta `locale` se un
  middleware cambia la lingua per ciascun visitatore. Sono ovunque in
  testo semplice.

## Telegram

Crea un bot con @BotFather, aggiungilo al gruppo o al canale (oppure
avvia una chat con esso) e usa l'ID numerico della chat (`-100...` per
gruppi e canali) o il `@name` di un canale pubblico.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` punta al tuo eventuale server Bot API.
Telegram non può impedire a un messaggio di menzionare utenti, quindi un
`@username` nel nome della tua app notifica quel membro; Discord non
menziona nessuno.

## Altri canali

Imposta `notifications.notification` su una sottoclasse di
`Shieldon\Laravel\Notifications\FirewallAlert` dotata del metodo
`to<Channel>()` del tuo canale e aggiungi la sua destinazione a
`notifications.routes`. Per modificare ciò che ricevono Slack, Discord e
Telegram, ridefinisci il suo metodo `toAlert()`.

Per tutto il resto, ogni ban emette un evento che puoi ascoltare;
consulta [Comandi Artisan e facade](artisan.md) e l'esempio
[fail2ban](fail2ban.md).

## Vedi anche

- [Configurazione](configuration.md).
- [Esecuzione su più server](several-servers.md): worker della coda e
  store dei contatori condiviso.
