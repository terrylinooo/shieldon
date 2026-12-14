# Honeypot

[Toda la documentación](README.md)

Los escáneres extraen endpoints de API de los scripts de un sitio y los prueban. El honeypot les da algunos para encontrar: URLs señuelo que parecen endpoints de pagos, pedidos y cuentas, ocultas en tu JavaScript compilado, que ninguna persona solicita jamás. Esta página cubre qué ocurre cuando se solicita una, las peticiones que se deniegan sin bloqueo, cómo configurar las trampas con el plugin de Vite y cómo mantenerlas funcionando. Fuera de Laravel, consulta [Sin Laravel](without-laravel.md).

![El honeypot: shieldon:honeypot generate escribe rutas señuelo en shieldon-honeypot.json; el plugin de Vite distribuye código señuelo entre los fragmentos JavaScript compilados; un escáner que solicita un señuelo es denegado y bloqueado, mientras que una petición entre sitios de un navegador es denegada y registrada pero no bloqueada por defecto.](../../images/honeypot.svg)

## Qué hace una trampa

Una petición a una trampa, con cualquier método, es denegada y la dirección queda bloqueada durante `honeypot.ban_seconds` (un día; 0 o null de forma permanente, lo que también la envía a los [firewalls perimetrales](edge-firewalls.md); un bloqueo que caduca permanece en la aplicación). Se registra con el motivo `honeypot`, y se envía una [alerta](alerts.md) como `honeypot_ban`. La duración del bloqueo puede cambiarse en tiempo de ejecución en la tarjeta de la etapa dentro de la página [Componentes de reglas](rule-components.md).

## Peticiones que no bloquean

Algunas peticiones se deniegan sin bloqueo, para que nadie pueda volver el honeypot en contra de tus propios visitantes:

- Una petición de navegador que no proviene del propio script del sitio: solo se bloquean las que tienen `Sec-Fetch-Site` `same-origin` (o `none`), `Sec-Fetch-Dest` `empty`, `Sec-Fetch-Mode` `cors` (o `same-origin`) y sin `Sec-Purpose`. Un `<img>` en otro sitio apuntando a una trampa, un enlace hacia una, y un `<a ping>` o `<link rel=prefetch>` en HTML que publiquen tus usuarios no bloquean a nadie. Una petición sin ninguna de estas cabeceras (escáneres, scripts, clientes de línea de comandos) sí se bloquea, salvo que envíe `Sec-Purpose` (una precarga o prerenderizado).

  Las cabeceras son la palabra del cliente: un escáner que envíe `Sec-Fetch-Site: cross-site` en cada petición evita el bloqueo. Cada una de sus peticiones a una trampa sigue siendo denegada y registrada, pero su dirección no se bloquea para el resto del sitio. Para bloquearlo de todas formas, activa `honeypot.ban_cross_site` (en el panel, *Ban requests made for other sites*, desactivado por defecto): una petición que indique `Sec-Fetch-Site: cross-site` o `same-site` bloqueará entonces sin importar lo que digan sus otras cabeceras. El precio es el ataque que evita el comportamiento predeterminado: cualquier página que abran tus visitantes puede entonces poner una trampa en un `<img>` y conseguir que queden bloqueados. Una trampa está oculta en tus scripts, por lo que una página tendría que leer tu paquete para encontrar una; consulta [Bloquear peticiones hechas para otros sitios](cross-site-bans.md).
- Una dirección interna (loopback, privada, CGNAT). Detrás de un proxy en el que `TrustProxies` no confía, cada cliente se ve como el proxy; bloquearlo bloquearía a todo el mundo. Configura primero tus proxies de confianza; `shieldon:doctor` advierte cuando se confía en todas las direcciones, ya que una cabecera `X-Forwarded-For` falsificada puede conseguir que se bloquee cualquier dirección en un servidor accesible sin el proxy.

## Configuración

1. Crea el archivo de trampas y súbelo al repositorio con la aplicación:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Esto escribe `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) con rutas como `/api/v2/payments/paypal/capture/8f3a1c` o `/billing/invoices/2210984/pdf`. Nunca se genera una ruta que ya responda una ruta de tu aplicación, el panel o el formulario de desafío. `shieldon.honeypot.count` y `shieldon.honeypot.keywords` guardan los valores predeterminados.

2. Añade el plugin de Vite, que lee el archivo al compilar:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Añade código que nombra las trampas (mapas de endpoints, tablas de rutas, helpers de peticiones) al inicio, en medio y al final del primer, intermedio y último fragmento JavaScript, después de la minificación. El código nunca se invoca: no ejecuta nada ni hace peticiones. Los mapas de origen (source maps) siguen siendo correctos; el CSS y otros archivos no se tocan, ni tampoco un paquete de servidor (SSR). Colócalo antes de los plugins que calculan hashes o listan los archivos compilados (integridad de subrecursos, un manifiesto de precaché de una PWA), para que vean el código final. No hace nada bajo `vite dev` y no necesita ningún paquete adicional.

   | Opción | Qué hace |
   |---|---|
   | `file` | El archivo de trampas, relativo al directorio de configuración de Vite (`shieldon-honeypot.json`). |
   | `base` | La ruta de una aplicación servida desde un subdirectorio, como `'/shop'`, antepuesta a cada trampa. |
   | `positions` | En qué parte de un fragmento se inserta el código (`['start', 'middle', 'end']`). |
   | `chunks` | Un filtro de los fragmentos a utilizar. |
   | `missing` | `'warn'` (el predeterminado), `'error'` o `'ignore'` cuando no hay archivo de trampas. |
   | `enabled` | `false` desactiva el plugin. |

3. Despliega junto con el archivo de trampas. El proveedor enruta cada trampa a través del firewall, de modo que una trampa se intercepta incluso cuando el middleware `shieldon` solo se ejecuta en el grupo `web`. Ejecuta `php artisan route:cache` en producción: sin ello, cada petición lee el archivo de trampas y registra sus rutas (doctor advierte de ello). Vuelve a cachear las rutas tras un nuevo archivo de trampas; bajo Octane, reinicia los workers. En [varios servidores](several-servers.md), el archivo se distribuye con cada despliegue, igual que el código.

### Sin Vite

`php artisan shieldon:honeypot list --json` imprime las rutas como una lista JSON para que tu proceso de compilación las inserte en un script de la forma que elijas: como cadenas que cualquier escáner que lea el script tomará por endpoints. El archivo es JSON plano, por lo que también puedes editar las rutas a mano (`shieldon:doctor` avisa si deja de poder leerse).

### Ziggy y Wayfinder

Las rutas trampa no tienen nombre, así que `@routes` de Ziggy y las rutas con nombre de Wayfinder nunca las listan en una página; en su lugar llevan marcado el valor predeterminado de ruta `_shieldon_trap`. Si una herramienta tuya lista la ruta de cada ruta registrada, excluye las rutas con ese valor predeterminado. Wayfinder también escribe un archivo de acción por controlador, incluyendo el de `HoneypotController` con las rutas trampa bajo un nombre revelador: nunca lo importes (ni un barril del espacio de nombres `Shieldon`), o elimina `resources/js/actions/Shieldon` después de ejecutar `php artisan wayfinder:generate`.

## Gestionar las trampas

`shieldon:honeypot list` muestra las trampas; `shieldon:honeypot check` falla si una ruta de la aplicación ha pasado a responder alguna; `shieldon:doctor` indica cuántas trampas hay o si el honeypot no está configurado. Para rotar las trampas, ejecuta `generate --force`, recompila el frontend y despliega ambos juntos. La etapa lee un archivo de trampas nuevo o editado en la siguiente petición, pero con rutas cacheadas las rutas trampa siguen siendo las cacheadas hasta que vuelvas a ejecutar `php artisan route:cache` (reinicia también los workers de Octane).

Laravel compara las rutas distinguiendo mayúsculas y minúsculas, de modo que `/API/V2/...` para una trampa `/api/v2/...` solo llega al firewall donde el middleware `shieldon` se ejecuta en todas las peticiones; en el resto responde 404, como con cualquier ruta desconocida. Las rutas están registradas incluso mientras la etapa está desactivada, y responden 404.

## Dónde se ubica en el orden

`HoneypotRule` está en `shieldon.stages` y activada por defecto; sin un archivo de trampas no hace nada más allá de un `stat()` por petición. Mantenla debajo de la regla de IP, las reglas almacenadas y los rastreadores de confianza, tal como viene por defecto (la [comprobación de orden](rule-components.md) advierte en caso contrario): una dirección permitida y un rastreador de confianza, que renderiza scripts y podría seguir una URL que encuentre, se la saltan.

Un cliente que afirma tener el agente de usuario de un rastreador que la etapa de rastreadores de confianza no pudo verificar (se agotó su presupuesto de consultas o falló el DNS) se bloquea durante 10 minutos como máximo; con esa etapa desactivada, debajo del honeypot o con `deny_impostors` en false, nada comprueba esa afirmación y se le bloquea como a cualquier otro. Un visitante que ya está bajo un bloqueo temporal recibe la página de desafío en una trampa, como en cualquier página: el bloqueo viene después del bloqueo temporal. Permite tus propios monitores y escáneres de seguridad antes de apuntarlos hacia el sitio.

## Consulta también

- [Sondas de escáneres](scanner-probes.md): la otra etapa que bloquea por una URL que ningún visitante solicita.
- [Bloquear peticiones hechas para otros sitios](cross-site-bans.md).
- [Comandos de Artisan](artisan.md): `shieldon:honeypot`.
