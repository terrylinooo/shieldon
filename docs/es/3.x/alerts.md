# Alertas

[Toda la documentación](README.md)

Shieldon te avisa cuando bloquea una dirección: por correo, en Slack, en
Discord o en Telegram, sin ningún paquete adicional. Esta página cubre la
configuración de las rutas, su comprobación, la elección de eventos, la
protección frente a avalanchas y el envío de alertas por otros canales.
Fuera de Laravel, consulta [Sin Laravel](without-laravel.md).

## Configurar las rutas

Define en `.env` las rutas que quieras y deja fuera las demás:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` asigna cada canal a su ruta: `mail` acepta
una dirección o una lista de ellas. No se envía nada mientras no haya
ninguna ruta definida.

Después, envía una alerta de prueba a cada ruta:

```bash
php artisan shieldon:alert-test
```

Envía de inmediato, sin pasar por la cola, e indica para cada ruta si la
alerta salió o por qué no: qué respondió el servicio («Telegram answered
with HTTP 400: Bad Request: chat not found») o qué ajuste está mal
formado. `shieldon:doctor` también comprueba las rutas, sin llegar a
enviar.

## Eventos

`notifications.events` enumera los eventos que envían una alerta:

| Evento | Cuándo |
|---|---|
| `ban_escalated` | Un bloqueo temporal pasó a ser permanente ([escalada](how-it-works.md)). |
| `temporary_ban` | Un visitante desafiado fue bloqueado temporalmente; frecuente en un sitio con mucho tráfico. |
| `manual_ban` | Un administrador bloqueó una dirección. |
| `honeypot_ban` | Un cliente solicitó una [URL trampa](honeypot.md) y fue bloqueado. |
| `probe_ban` | Un cliente insistió en sondear [rutas que prueban los escáneres](scanner-probes.md) y fue bloqueado; frecuente en cualquier sitio público. |
| `stage_ban` | Una [etapa propia](extending.md) denegó a un visitante y pidió un bloqueo. |
| `approval_requested` | Una escritura con clave de API espera la aprobación de una persona; consulta [Agentes de IA y MCP](mcp.md). |

Por defecto son `ban_escalated` y `approval_requested`. La página
Configuración del panel de administración permite cambiar la lista.
`approval_requested` es propio de la integración con Laravel (Core no
tiene aprobaciones): el proveedor de servicios lo añade a las opciones del
ajuste cualquiera que sea el `SettingsSchema` enlazado, de modo que la
página Configuración y `GET {panel}/api/settings` lo listan junto con el
resto.

## Cómo se envían las alertas

- **En cola.** Las alertas son notificaciones en cola, por lo que la
  petición bloqueada nunca espera a un servidor de correo ni a un webhook.
  Un worker de cola las envía, y un fallo en la entrega hace fallar su
  trabajo, que el `--tries` del worker reintenta. `notifications.queue`
  elige la conexión y la cola, y los webhooks esperan
  `notifications.timeout` (5) segundos por una respuesta.
- **Protección frente a avalanchas.** Una alerta de cada tipo por ventana,
  de 10 minutos por defecto (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, en
  segundos; `null` o `0` envía todas las alertas). Los bloqueos
  posteriores se cuentan y, una vez terminada la ventana, un resumen indica
  cuántos hubo («Tienda: 37 bloqueos temporales más durante este período»).
  Lo envía un trabajo diferido, o el siguiente bloqueo de ese tipo, lo que
  ocurra primero. En una conexión de cola `sync` no hay trabajo diferido:
  el resumen espera al siguiente bloqueo de ese tipo y se descarta si no
  llega ninguno dentro del `lookback` (seis ventanas, una hora por
  defecto). El contador vive en el almacén de caché de los contadores
  (`shieldon.counters`), así que todo worker y servidor que lo comparta
  comparte el límite. Las ventanas siguen el reloj (10:00, 10:10, ...), no
  el primer bloqueo; cambiar la ventana descarta los resúmenes que aún
  esperaban. En SQS, que retrasa un trabajo como máximo 15 minutos, mantén
  la ventana igual de corta. `approval_requested` no se limita, porque cada
  uno espera una decisión.
- **Secretos.** Las URL de webhook y el token del bot permanecen en `.env`.
  La notificación en cola solo lleva un puntero a la configuración, de modo
  que nunca llegan a las tablas `jobs` ni `failed_jobs`, y nunca aparecen
  en los errores, los registros ni la salida de los comandos.
- **Redacción.** Los mensajes están en `shieldon.notifications.locale`, o en
  el idioma actual de la aplicación (se incluyen inglés, chino tradicional,
  chino simplificado y japonés; publícalos con `--tag=shieldon-lang` para
  cambiarlos). Fija `locale` si un middleware cambia el idioma por
  visitante. Son texto plano en todas partes.

## Telegram

Crea un bot con @BotFather, añádelo al grupo o canal (o inicia un chat
con él) y usa el identificador numérico del chat (`-100...` para grupos y
canales) o el `@nombre` de un canal público.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` apunta a tu propio servidor de Bot API.
Telegram no puede evitar que un mensaje notifique menciones, así que un
`@usuario` en el nombre de tu aplicación avisará a ese miembro; Discord no
notifica a nadie.

## Otros canales

Establece `notifications.notification` a una subclase de
`Shieldon\Laravel\Notifications\FirewallAlert` con el método `to<Channel>()`
de tu canal y añade su ruta a `notifications.routes`. Para cambiar lo que
reciben Slack, Discord y Telegram, sobrescribe su `toAlert()`.

Para cualquier otra cosa, cada bloqueo despacha un evento que puedes
escuchar; consulta [Comandos de Artisan y la fachada](artisan.md) y el
ejemplo de [fail2ban](fail2ban.md).

## Véase también

- [Configuración](configuration.md).
- [Ejecución en varios servidores](several-servers.md): workers de cola y
  el almacén de contadores compartido.
