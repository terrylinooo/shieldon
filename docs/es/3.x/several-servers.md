# Ejecución en varios servidores

[Toda la documentación](README.md)

Shieldon funciona igual en un solo servidor que en varios servidores de
aplicaciones, máquinas virtuales o contenedores detrás de un balanceador de
carga, siempre que compartan el estado indicado abajo. Esta página enumera
qué estado vive en cada sitio, qué debe compartirse, qué falla cuando no
se comparte y cómo ejecutar workers de cola, el planificador y los proxies
de confianza entre servidores.

Un solo servidor no necesita nada de esto: los valores por defecto
funcionan allí, y `php artisan shieldon:doctor` solo advierte (nunca
falla) sobre lo que dejaría de funcionar en cuanto se incorpore un segundo
servidor.

## En resumen

Detrás de un balanceador de carga, cada servidor debe compartir una única
base de datos, un almacén de caché con bloqueos atómicos (`redis`,
`memcached`, `database` o `dynamodb`) para los contadores, la caché de
ajustes y el bloqueo de sincronización perimetral, y la misma `APP_KEY`.
De otro modo, cada servidor cuenta por separado y un cliente que reparta
sus peticiones entre ellos pasa por debajo de los límites. Ejecuta los
comandos programados con `->onOneServer()`.

Los ajustes, el orden de la tubería (pipeline) y los componentes creados en
el panel se almacenan en caché en `settings.cache_store` y se actualizan
cuando cambian: con un almacén que compartan todos los servidores, la
siguiente petición ve el cambio; con una caché por servidor (`file`,
`array`), o mientras un despliegue progresivo aún ejecuta el código
anterior, un servidor puede ir retrasado hasta un `settings.cache_ttl`.

## Qué estado vive en cada lugar

| Estado | Dónde (Laravel) | Compartido mediante |
|---|---|---|
| Reglas (bloqueos, permitidos, bloqueos temporales y sus intentos de escalada) | base de datos, `shieldon_rules` | la base de datos |
| Registros | base de datos, `shieldon_logs` (escritos por un trabajo en cola) | la base de datos |
| Ajustes editados en el panel, orden de la tubería e interruptores | base de datos, `shieldon_settings`, en caché en `shieldon.settings.cache_store` | la base de datos; el almacén de caché para que los cambios lleguen a todos los servidores a la vez |
| Componentes creados en el panel | base de datos, `shieldon_components`, en caché como los ajustes | la base de datos; el almacén de caché |
| Cuentas del panel, registro de auditoría, claves de API, peticiones pendientes de aprobación | base de datos, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | la base de datos |
| Logotipo del panel, rangos perimetrales actualizados | base de datos, `shieldon_files` (los rangos en caché como los ajustes) | la base de datos |
| Estado de sincronización perimetral (última ejecución, entradas retenidas) | base de datos, `shieldon_edge_syncs`, `shieldon_edge_entries` | la base de datos |
| Contadores de filtros (frecuencia, cookie, referer, multisesión), sondas contadas antes de un bloqueo, grupos de límite de sesión, tokens de CAPTCHA usados, límite de fallos del deslizador, presupuestos de consultas de rastreadores de confianza, limitación de alertas | almacén de caché `shieldon.counters.cache_store` (`CounterStore`) | el almacén de caché |
| Respuestas DNS para las reglas de rastreador de confianza y rDNS | almacén de caché `shieldon.dns.cache_store` | no es necesario compartirlo: una caché por servidor simplemente vuelve a consultar |
| Bloqueo de sincronización perimetral | almacén de caché `shieldon.edge.lock_store` | el almacén de caché |
| Bloqueos en torno a cambios en la tubería y solicitudes de aprobación | almacén de caché `shieldon.settings.cache_store` | el almacén de caché |
| Identificador de sesión (los filtros de multisesión y límite de sesión cuentan por él) | la cookie de sesión del visitante, cifrada con `APP_KEY`; los recuentos están en el almacén de contadores | la misma `APP_KEY` en cada servidor (cualquier controlador de sesión) |
| Tokens de CAPTCHA | el formulario del visitante, firmado con `APP_KEY` (o `SHIELDON_CAPTCHA_SECRET`) | la misma clave en cada servidor |
| Copias escaladas de fondos del deslizador | `shieldon.captcha.drivers.slider.cache_path`, en el disco propio de cada servidor | no es necesario compartirlo: cada servidor decodifica una imagen una sola vez |
| Archivo de trampa honeypot | `shieldon.honeypot.file`, incluido en el código de la aplicación; sus rutas en la caché de rutas | el despliegue: cada servidor recibe el mismo archivo y ejecuta `route:cache` con él |

La [página Sistema](admin-panel.md) del panel muestra las primeras filas
de esta tabla para la instalación actual, bajo «Dónde se guardan los
datos»: el almacén de caché de los contadores y de los ajustes con su
controlador, la conexión y tabla de base de datos de las reglas, registros
y ajustes, o la clase vinculada en lugar del almacén de Shieldon, y si
todos los servidores comparten cada uno (`file` aparece marcado como «solo
un servidor», `array` como «no cuenta nada»). La [API REST](api.md) lo
sirve como `storage` en `GET /system`.

Los CAPTCHA de imagen, prueba de trabajo y deslizador no guardan nada en
la sesión: sus tokens se firman para la IP del visitante y se marcan como
usados en el almacén de contadores, de modo que un token emitido por un
servidor es aceptado por otro solo cuando cada servidor tiene la misma
`APP_KEY` (o el `secret` del controlador bajo `shieldon.captcha.drivers`)
y el mismo almacén de contadores. El límite de fallos del deslizador y sus
tokens también viven en el almacén de contadores, así que funcionan entre
servidores que lo compartan. reCAPTCHA y Turnstile se verifican con el
proveedor.

Dibujar un CAPTCHA consume CPU en cada página de desafío, medido en el
contenedor de pruebas (PHP 8.4, sin extensión de cobertura): alrededor de
1,0 ms para el CAPTCHA de imagen, alrededor de 3,6 ms para el deslizador
(dos imágenes, una página de unos 30 KB), nada para la prueba de trabajo,
cuyo coste recae en el navegador. Un fondo propio para el deslizador se
decodifica una vez por servidor (un PNG de 12 MP tarda entre 95 y 145 ms y
usa 83 MB), y luego se lee una copia escalada desde `slider.cache_path`
(`storage/framework/cache/shieldon`, en el disco propio de cada servidor).
Consulta [Controladores de CAPTCHA](captcha.md).

## Qué debe compartirse

- **Una sola base de datos** para todos los servidores (la conexión por
  defecto, o `SHIELDON_DB_CONNECTION`). Ejecuta las migraciones una vez.
- **Un almacén de caché con bloqueos atómicos** para los contadores, la
  caché de ajustes y el bloqueo de sincronización perimetral: `redis`,
  `memcached` o `database` (y `dynamodb`). Los
  [bloqueos atómicos](https://laravel.com/docs/12.x/cache#atomic-locks) de
  Laravel y `onOneServer()` requieren que cada servidor se comunique con el
  mismo servidor central de caché. Apunta `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` y `shieldon.edge.lock_store` a él, o
  déjalos en `null` y conviértelo en el almacén por defecto (`CACHE_STORE`).
- **La misma `APP_KEY`** (y `SHIELDON_CAPTCHA_SECRET` cuando esté
  definido) en cada servidor. Los filtros de sesión
  (`MultiSessionFilter`, `SessionLimitFilter`) cuentan por el
  identificador de sesión de la cookie del visitante, nunca por lo que
  contiene la sesión, y Laravel conserva un identificador válido de la
  cookie en cualquier servidor que la descifre, incluso cuando el
  controlador de sesión de ese servidor no tiene datos para él. Por tanto,
  necesitan el almacén de contadores compartido y una misma `APP_KEY`, no
  un controlador de sesión compartido ni sesiones pegajosas (sticky
  sessions); es posible que tu aplicación siga necesitando un controlador
  de sesión compartido para sus propios datos. La misma clave también
  descifra las credenciales perimetrales guardadas en el panel.

## Qué falla cuando no se comparte

- **Contadores en el almacén `file` (o `array`).** Cada servidor cuenta
  por su cuenta. Un atacante que reparte peticiones entre N servidores
  envía N veces el límite antes de que salte un filtro; un token de
  CAPTCHA ya usado en un servidor vuelve a aceptarse en otro, y cada
  servidor gasta su propio presupuesto de consultas de rastreadores de
  confianza. `array` es peor: olvida tras cada petición, así que nada
  salta ni siquiera en un solo servidor.
- **Ajustes almacenados en caché en el almacén `file`.** Un cambio hecho
  en el panel se escribe en la caché del servidor que lo atendió; los
  demás mantienen los ajustes anteriores hasta que caduca su entrada
  (`shieldon.settings.cache_ttl`, una hora por defecto). Pon `cache_ttl` a
  0 para leer la tabla en cada petición en su lugar, o comparte el almacén.
  Los bloqueos en torno a los cambios en la tubería y a las solicitudes de
  aprobación solo tienen efecto en un servidor.
- **El bloqueo perimetral en el almacén `file` o `array`.** Dos
  servidores (o, con `array`, dos procesos) pueden sincronizar a la vez.
  La sincronización converge igualmente, pero algunos proveedores rechazan
  cambios concurrentes (Cloudflare permite una operación masiva cada vez;
  AWS WAF y Azure comprueban un token de bloqueo).
- **Una `APP_KEY` distinta en cada servidor.** Un servidor que no puede
  descifrar la cookie de sesión inicia una nueva sesión, lo que el filtro
  de multisesión cuenta como otra sesión y el límite de sesiones como otra
  plaza: visitantes reales reciben desafíos o pasan a la cola. Un token de
  CAPTCHA firmado en un servidor es rechazado en otro.

`php artisan shieldon:doctor` advierte sobre cada almacén anterior; no
puede detectar si todos los servidores tienen la misma `APP_KEY`.

## Workers de cola

Los registros, las notificaciones y la sincronización perimetral tras un
bloqueo son trabajos en cola. Ejecuta workers en tantos servidores como
quieras, todos sobre la misma conexión de cola (`redis`, `database`,
`sqs`, ...): cada trabajo se ejecuta una sola vez, en el worker que lo
tome. `SendAlertSummaries` y `SyncEdgeFirewall` reclaman su trabajo en los
almacenes compartidos de contadores y de bloqueos, de modo que dos workers
nunca envían el mismo resumen ni sincronizan a la vez. En la conexión
`sync`, el trabajo se ejecuta durante la petición en el servidor que la
recibió.

## Programación de tareas

Ejecuta el planificador de Laravel (`php artisan schedule:run` cada
minuto) en cada servidor o en uno solo. Con varios, marca las tareas que
actúan sobre la base de datos compartida o sobre un proveedor para que se
ejecuten una vez por clúster.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
necesita que el almacén de caché por defecto sea `database`, `memcached`,
`dynamodb` o `redis`, compartido por todos los servidores (o
`Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` también toma el propio bloqueo perimetral, así que
  una segunda ejecución que arranque igualmente lo omite (código de salida
  0); `onOneServer()` evita directamente que llegue a arrancar.
- `shieldon:edge-ranges` guarda los rangos en la base de datos (la tabla
  `shieldon_files`), de donde cada servidor lee la misma copia, así que
  basta con que un servidor los actualice. Cada servidor ve una
  actualización de inmediato cuando el almacén de caché de ajustes es
  compartido y, en caso contrario, cuando caduca su copia en caché
  (`cache_ttl`); un worker de larga duración (Octane) vuelve a leer la
  caché como máximo una vez por minuto. Únicamente `--path`, que escribe un
  archivo para PHP puro, es por servidor: ejecútalo en cada servidor, o
  coloca el directorio en un almacenamiento compartido.

## Proxies de confianza detrás de un balanceador de carga y un perímetro

La dirección del cliente debe sobrevivir a cada salto:

- **Solo un balanceador de carga.** Configura `TrustProxies` de Laravel
  con las direcciones o subred del balanceador de carga; Shieldon lee
  `Request::ip()`.
- **Un perímetro (Cloudflare, CloudFront, Google, Azure Front Door)
  delante de un balanceador de carga.** Establece
  `SHIELDON_TRUSTED_PROXY_PRESET` al perímetro y enumera la subred del
  balanceador de carga en `shieldon.trusted_proxies.proxies`: Shieldon
  confía entonces en los rangos del perímetro y en tu balanceador de
  carga, y recorre `X-Forwarded-For` desde la derecha pasando por ambos.
  Consulta [Cortafuegos perimetrales](edge-firewalls.md).
- Configura `TrustProxies` también para el resto de la aplicación y haz
  que los servidores solo sean accesibles a través del balanceador de
  carga, o un cliente podrá conectarse directamente e indicar cualquier
  dirección que quiera en las cabeceras.
- Enumera las direcciones de los servidores, del balanceador de carga y de
  la pasarela NAT en `shieldon.edge.never_block` y en la lista de
  permitidos de IP, para que nunca se envíen al perímetro ni se bloqueen.

## Sin Laravel

Las mismas reglas rigen para un sitio en PHP puro:

- Mantén las reglas, los registros, los ajustes y el estado de
  sincronización perimetral en una sola base de datos mediante los
  almacenes PDO (`PdoRuleRepository`, `PdoLogRepository`,
  `PdoSettingsRepository`, `PdoEdgeStateRepository`).
- Mantén los contadores en un almacén compartido por todos los servidores:
  `PdoCounterStore` en la misma base de datos (atómico), o
  `SimpleCacheCounterStore` en una caché PSR-16 compartida como Redis
  (lectura y posterior escritura, por lo que peticiones concurrentes pueden
  perder un recuento). Una caché por servidor (APCu, archivos) cuenta en
  cada servidor por separado, como arriba.
- Proporciona a `ImageCaptcha`, `ProofOfWorkCaptcha` o `SliderCaptcha` el
  mismo secreto en cada servidor.
- Ejecuta `EdgeSync` y `PruneExpired` desde cron en un solo servidor, o
  mantén un bloqueo propio alrededor de ellos.
- `EdgeRanges::load($edge, $directory)` lee archivos del disco local:
  actualízalos en cada servidor (`EdgeRanges::write()`), o mantén el
  directorio en un almacenamiento compartido. `EdgeRanges::toArray()` y
  `fromArray()` te permiten guardar los rangos actualizados en un almacén
  propio en su lugar.

## Véase también

- [Instalación](installation.md).
- [Sin Laravel](without-laravel.md).
