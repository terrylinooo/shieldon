# Cortafuegos perimetrales

[Toda la documentación](README.md)

Shieldon decide quién queda bloqueado; un cortafuegos perimetral
(Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) puede descartar a
esos clientes antes de que lleguen al servidor. Esta página explica qué se
envía y qué nunca se envía, cómo configurarlo en Laravel y en la página
Cortafuegos perimetrales del panel, la configuración y los límites de cada
proveedor, y cómo leer la dirección real del cliente detrás de un
perímetro. Fuera de Laravel, consulta [Sin Laravel](without-laravel.md);
para el diseño de la sincronización, consulta
[EDGE.md](../../3.x/design/EDGE.md).

- [Qué se envía](#qué-se-envía)
- [Qué nunca se envía](#qué-nunca-se-envía)
- [Cómo funciona la sincronización](#cómo-funciona-la-sincronización)
- [Configuración](#configuración)
- [La página Cortafuegos perimetrales](#la-página-cortafuegos-perimetrales)
- [Proveedores](#proveedores)
- [La IP real del cliente detrás de un perímetro](#la-ip-real-del-cliente-detrás-de-un-perímetro)

## Qué se envía

- **Bloqueos permanentes y bloqueos manuales**: todo bloqueo manual (con o
  sin caducidad), los bloqueos temporales escalados a permanentes y los
  bloqueos definitivos solicitados por una etapa (los del
  [honeypot](honeypot.md) o los de las
  [sondas de escáner](scanner-probes.md)). Un bloqueo solicitado por una
  etapa con caducidad no se envía: provocaría rotación constante en la
  lista del perímetro y podría desplazar a los bloqueos manuales por
  encima del límite.
- **Los bloqueos temporales se quedan en la aplicación.** El cortafuegos
  desafía a esos visitantes, y resolver el CAPTCHA levanta el bloqueo, algo
  que un cliente descartado en el perímetro nunca podría hacer.
- **Primero los bloqueos manuales y después los más recientes, hasta un
  límite** (`SHIELDON_EDGE_MAX_ENTRIES`, 1.000), para que los bloqueos
  automáticos nunca sustituyan a un bloqueo manual. Los bloqueos más
  antiguos que superen el límite permanecen en el cortafuegos, que sigue
  rechazándolos. Mantén el límite dentro del máximo del proveedor
  (consulta cada [proveedor](#proveedores)).

## Qué nunca se envía

Nunca se envía una entrada cuando comparte cualquier dirección con:

- un rango de propósito especial: privado, loopback, enlace local, CGNAT,
  documentación, pruebas de rendimiento, multidifusión y espacio
  reservado;
- `shieldon.edge.never_block`: direcciones y rangos que enumeres, como las
  direcciones propias del servidor, sus balanceadores de carga y la
  oficina;
- la lista de permitidos de IP vigente (ajustes y configuración);
- un rastreador verificado por `TrustedBotRule` (`edge.skip_trusted_bots`,
  activado por defecto).

## Cómo funciona la sincronización

Cada ejecución lee la lista del proveedor, la compara con los bloqueos que
deberían estar allí y aplica la diferencia, de modo que los bloqueos
levantados y caducados salen de la lista, y una ejecución fallida, una
caída del proveedor o una edición manual se corrigen en la siguiente
ejecución. Shieldon elimina todo lo que no haya puesto él, así que
**asigna a Shieldon una lista propia**, bloqueada mediante una regla WAF.
Un proveedor caído nunca ralentiza una petición: nada de esto se ejecuta
en la ruta de las peticiones. No hace falta ningún SDK en la nube.

## Configuración

Configura los proveedores en la página
[Cortafuegos perimetrales](#la-página-cortafuegos-perimetrales) del panel
(activa un proveedor, rellena sus campos, «Probar conexión», «Sincronizar
ahora»), o indica los proveedores y sus credenciales en `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Las claves de los demás proveedores siguen el mismo patrón
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
y se corresponden una a una con los campos de [Proveedores](#proveedores):
`shieldon.edge.providers.aws.region` es `SHIELDON_EDGE_AWS_REGION`.
`config/shieldon.php` enumera todas las claves. Un proveedor que no pueda
construirse se indica junto con la clave de configuración responsable
(`shieldon.edge.providers.cloudflare.list_id`), y los demás se siguen
sincronizando. `never_block` acepta direcciones y rangos CIDR.

Comprueba la configuración y luego observa qué cambiaría una
sincronización:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` verifica las credenciales y los permisos sin cambiar nada; el
diagnóstico también comprueba que cada proveedor listado pueda
construirse, las exclusiones, el límite, el modo de prueba (`dry_run`), la
cola y la última ejecución.

Después programa la sincronización, una vez para todos tus servidores:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` necesita un almacén de caché por defecto que compartan
todos los servidores; consulta
[Ejecución en varios servidores](several-servers.md).

### El comando de sincronización y la sincronización en cola

- `php artisan shieldon:edge-sync [--dry-run]` reconcilia cada proveedor
  listado, imprime una línea por proveedor (`+added -removed`, mantenidas,
  excluidas, por encima del límite; `-v` enumera los cambios) y sale con
  1 cuando alguno falla.
- Con `edge.sync_on_change` (activado por defecto), un bloqueo permanente,
  el desbloqueo de un bloqueo permanente, una regla de permitido, un cambio
  en la lista de permitidos en los ajustes (`rules.ip.allow`), una
  escalada o una limpieza que eliminó reglas encola una sincronización
  pasados `edge.delay` segundos (10); una ráfaga de bloqueos encola un
  solo trabajo. El trabajo nunca se reintenta: la tarea programada
  converge. Una cola caída se comunica al manejador de excepciones y nunca
  hace fallar la petición que generó el bloqueo. Ejecuta un worker de cola:
  en la conexión `sync`, la petición que bloquea espera al proveedor.
- El comando y el trabajo toman un único bloqueo de caché
  (`edge.lock_store`, 30 minutos), por lo que nunca se ejecutan a la vez
  (en varios servidores, solo cuando `lock_store` es un almacén compartido:
  redis, memcached, database o dynamodb; `shieldon:doctor` advierte sobre
  file y array). Un bloqueo ocupado hace que el comando omita la
  ejecución (código de salida 0) y el trabajo encole uno nuevo 30 segundos
  después (salvo que un bloqueo haya encolado uno entretanto).
- `edge.dry_run` hace que cada ejecución solo informe de lo que cambiaría,
  igual que `--dry-run`.
- Las llamadas a los proveedores pasan por el cliente HTTP de Laravel (de
  modo que `Http::fake()` funciona en las pruebas), sin seguir
  redirecciones y dentro de `edge.timeout` segundos (10).
- Cada ejecución queda registrada (`shieldon_edge_syncs`,
  `shieldon_edge_entries`; un simulacro con `--dry-run` no se registra). El
  panel de control muestra la última ejecución de cada proveedor, y cada
  bloqueo permanente en la página Reglas indica si está en el perímetro,
  parcialmente, esperando la siguiente sincronización o excluido y por qué
  (una exclusión, o un proveedor que no puede alojarlo, como un bloqueo
  IPv6 sin un conjunto IPv6 en AWS). `GET {panel.path}/api/edge` devuelve
  lo mismo.

## La página Cortafuegos perimetrales

![La página Cortafuegos perimetrales: pestañas para Resumen y cada proveedor, la tabla Estado de sincronización que muestra Cloudflare y AWS sincronizados con enlaces a sus direcciones retenidas, y la tabla Rangos de red del perímetro.](../../images/panel-edge.png)

La página **Cortafuegos perimetrales** del panel (`edge:view` para verla,
`settings:update` para guardar) configura las mismas claves sin necesidad
de despliegue: el interruptor de cada proveedor (`edge.drivers`),
`dry_run`, `sync_on_change`, `skip_trusted_bots`, `max_entries`,
`never_block` y cada campo de cada proveedor
(`edge.providers.<provider>.<field>`). `delay`, `timeout`, `lock_store` y
`queue` se leen únicamente de la configuración. Rigen las mismas reglas
que en la página Configuración:

- Un valor guardado allí sustituye al de `config/shieldon.php` y `.env`
  a partir de la siguiente sincronización, sin despliegue; «Usar valor de
  configuración» lo olvida y recupera aquel. Cada campo indica de dónde
  procede su valor. Con `sync_on_change`, el propio cambio encola una
  sincronización.
- Activar un proveedor se rechaza cuando no puede construirse (un campo
  faltante o mal formado), mostrando el mensaje junto al campo.
- Las credenciales (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) son
  de solo escritura: se almacenan únicamente cifradas con `APP_KEY`, nunca
  se envían de vuelta al navegador, nunca se registran en los logs y nunca
  aparecen en un mensaje. Ver si una está definida y de dónde procede
  requiere `edge_credentials:view`; cambiar una requiere
  `edge_credentials:update` y una
  [confirmación de contraseña](panel-accounts.md) reciente. La página
  ofrece Introducir o Sustituir, Limpiar (sin credencial, incluso si
  `.env` tiene una) y Usar valor de configuración. La clave de Google debe
  ser el propio JSON (pegado o cargado desde su archivo); una ruta al
  archivo de clave se lee únicamente desde `config/shieldon.php`, de modo
  que el panel no pueda hacer que el servidor lea archivos.
- Tras rotar `APP_KEY`, las credenciales almacenadas no pueden descifrarse
  a menos que la clave anterior figure en `APP_PREVIOUS_KEYS`: esos
  proveedores informan «almacenada cifrada con otra clave», y
  `shieldon:doctor` enumera los ajustes que deben volver a introducirse.
- **Probar conexión** (`edge:test`, 10 por minuto) construye el proveedor a
  partir de los ajustes guardados, esté activado o no, y lee su lista: el
  número de entradas retenidas o el mensaje seguro del proveedor.
  **Sincronizar ahora** (`edge:sync`, 6 por minuto) encola una
  sincronización de inmediato, como hace un bloqueo, por lo que se aplican
  `dry_run` y el bloqueo; en la conexión `sync` se ejecuta antes de que la
  página reciba respuesta.
- El preajuste de proxy de confianza (`shieldon.trusted_proxies.preset`)
  se muestra en solo lectura: se lee una vez por proceso, y un perímetro
  erróneo asignaría a cada visitante la dirección del propio perímetro.

Cada cambio realizado en la página queda registrado en el
[registro de auditoría](admin-panel.md).

### Qué retiene cada proveedor

![Las direcciones que bloquea Cloudflare: la hora de la sincronización que refleja la lista, un formulario para bloquear y enviar una dirección, y las entradas retenidas marcadas como eliminadas en la próxima sincronización con enlaces a la página Reglas, además de pestañas para bloqueos en espera y excluidos.](../../images/panel-edge-blocklist.png)

«Ver direcciones» en el estado de sincronización enumera, para cada
proveedor activado, lo que retenía tras su última sincronización. Se lee
de la sincronización registrada, y se busca y pagina en el servidor, nunca
desde el proveedor, por lo que un proveedor que retenga decenas de miles
de entradas nunca se envía de una vez. Las entradas se ordenan por orden
textual de su dirección (fijo, de modo que las páginas son estables, pero
IPv4 e IPv6 se intercalan); la búsqueda coincide con parte de una
dirección, y una dirección completa se escribe primero en forma canónica
(`2001:0DB8::1` encuentra `2001:db8::1/128`). Tres pestañas:

- **Mantenidas**: las entradas que el proveedor retenía tras la
  sincronización cuya hora muestra la página, cada una con el bloqueo
  permanente al que corresponde (motivo, desde cuándo, un enlace a él en
  la página Reglas) y qué hará con ella la siguiente sincronización:
  mantenida, o «Eliminada en la próxima sincronización» con el motivo (ya
  no existe el bloqueo permanente, una exclusión como `never_block`, o
  supera el límite).
- **En espera**: bloqueos permanentes que el proveedor aún no retiene.
- **Excluidas**: bloqueos permanentes que la siguiente sincronización deja
  fuera, junto con la exclusión.

Tus bloqueos permanentes siguen siendo la única fuente de lo que se envía,
de modo que los cambios hechos allí son cambios sobre ellos:

- **Añadir dirección** (`edge:create`) bloquea una dirección de forma
  definitiva, igual que la página Reglas. Las reglas almacenan direcciones
  individuales, por lo que se rechaza un rango (mantén un rango fuera del
  perímetro con `never_block`); una dirección que ya tiene una regla
  responde 409, para modificarse en la página Reglas.
- **Eliminar** (`edge:delete`), para una entrada o una selección de hasta
  100, pregunta primero cómo: levantar el bloqueo (y los contadores de los
  filtros se reinician, como en la página Reglas), o mantener el bloqueo en
  el sitio y añadir las direcciones a `never_block`. El ajuste en tiempo
  de ejecución pasa a contener entonces la lista vigente, incluida la de
  la configuración, por lo que un cambio posterior en `never_block` dentro
  de `config/shieldon.php` solo se aplica tras «Usar valor de
  configuración»; el diálogo lo indica.

Ambas acciones se guardan en la base de datos, se anuncian mediante los
eventos habituales (`IpBanned`, `IpUnbanned`, `SettingsUpdated`), se
registran en el registro de auditoría y encolan una sincronización cuando
`sync_on_change` está activado; hasta que se ejecute, la entrada aparece
en espera o «Eliminada en la próxima sincronización». Estos cambios están
limitados a 30 por minuto.

### Rangos de red del perímetro

La tarjeta **Rangos de red del perímetro** muestra los rangos en los que
confía cada [preajuste de proxy de confianza](#la-ip-real-del-cliente-detrás-de-un-perímetro),
tal como los lee cada servidor (la copia en la base de datos, o los rangos
que incluye Shieldon): si es el preajuste en uso, de dónde proceden
(integrados, actualizados en una fecha o editados por un administrador en
una fecha, con la URL de origen), cuántos rangos IPv4 e IPv6 hay y por qué
no puede usarse una copia almacenada, si no es utilizable. La lista de
cada perímetro puede buscarse y paginarse, comprueba si una dirección está
dentro y edita esa copia de la base de datos:

- **Añadir rangos** (`edge:create`): además de la amplitud a la que está
  sujeta la lista de un proveedor (sin `0.0.0.0/0`, nada más amplio de lo
  que admite el perímetro), se rechaza cualquier rango privado, loopback,
  de documentación o de propósito especial, ya que ningún perímetro se
  conecta desde uno y confiar en él permitiría a cualquiera elegir su
  propia IP de cliente. Un balanceador de carga propio va en
  `shieldon.trusted_proxies.proxies`.
- **Eliminar** (`edge:delete`) pide confirmación primero, y al menos un
  rango debe permanecer.
- **Actualizar** (`edge:update`, 6 por minuto) obtiene la lista publicada de
  Cloudflare o de AWS (el archivo de Azure cambia de URL cada semana: usa
  `shieldon:edge-ranges azure --file`; Google no publica ninguno).
- **Restablecer** (`edge:update`) borra la copia para que vuelvan a
  aplicarse los rangos integrados; se ofrece siempre que haya una copia
  almacenada, incluida una copia que no pueda leerse, de modo que una
  copia dañada pueda limpiarse desde el panel.

Una edición se realiza sobre los rangos vigentes y se almacena completa,
marcada con su fecha. Una actualización sustituye la lista por la del
proveedor, ediciones incluidas, y la página lo advierte. Cada cambio se
escribe en la base de datos y en el almacén de caché de ajustes, de modo
que todos los servidores lo usan en menos de un minuto, sin despliegue.
Añadir, eliminar y restablecer están limitados a 30 por minuto.

## Proveedores

Los nombres de los proveedores son `cloudflare`, `aws`, `google` (o `gcp`)
y `azure`. Cada sección indica la configuración con los permisos mínimos,
los campos y los límites dentro de los cuales mantener `max_entries`. Cómo
se comunica cada controlador con la API de su proveedor está en
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Una **IP list** a nivel de cuenta, utilizada por una **WAF custom rule**
en cada zona que deba descartar a los clientes.

1. Crea una lista personalizada de tipo IP en la cuenta (Manage Account >
   Configurations > Lists), por ejemplo `shieldon_bans`. No la uses para
   nada más: la sincronización elimina todo lo que no haya puesto allí.
2. Añade una regla personalizada WAF a la zona, expresión
   `ip.src in $shieldon_bans`, acción Block
   ([usar listas en expresiones](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Crea un token de API con el único permiso **Account Filter Lists Edit**
   para esa cuenta
   ([permisos de los endpoints de elementos](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Configura `cloudflare_api_token`, `cloudflare_account_id` y
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; 32 caracteres
   hexadecimales cada uno para los identificadores; el id de la lista está
   en la URL de la lista en el panel, o en
   `GET /accounts/{account_id}/rules/lists`).

Límites ([listas personalizadas](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[disponibilidad](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Una lista de IP acepta direcciones IPv4 y rangos de `/8` a `/32`, y
  direcciones IPv6 y rangos de `/12` a `/128`; los más amplios se
  rechazan.
- Elementos de lista en todas las listas personalizadas: 10.000 en Free,
  Pro y Business, 500.000 en Enterprise; una lista personalizada en Free.
  Fija `max_entries` por debajo del límite de tu plan menos lo que
  contengan otras listas.
- Como máximo 1.000.000 de cambios de elementos, y como máximo 30.000
  peticiones de API que modifiquen elementos, en 12 horas. Cada lote es
  una petición, así que mantén grande el tamaño de lote: con el valor por
  defecto de 1000 y una ejecución cada cinco minutos ninguno de los límites
  queda cerca, pero un tamaño de lote de 1 podría alcanzar el límite de
  peticiones.
- Cloudflare no documenta ningún máximo de elementos por petición; el
  tamaño de lote (1000 por defecto, como máximo 10.000) es una elección
  del propio controlador.

### AWS WAF

Dos **IP sets**, uno `IPV4` y otro `IPV6` (un IP set almacena una sola
versión de dirección), cada uno referenciado por una instrucción de
referencia a IP set en una regla Block de la web ACL. Un único controlador
mantiene ambos, de modo que ningún bloqueo se marca como no compatible;
dale solo un conjunto y los bloqueos de la otra versión se excluyen como
`unsupported`.

1. Crea los IP sets en la región de la web ACL (para CloudFront, ámbito
   `CLOUDFRONT` en `us-east-1`), por ejemplo `shieldon-v4` (IPv4) y
   `shieldon-v6` (IPv6), vacíos. No los uses para nada más.
2. Añade una regla a la web ACL: coincidencia «IP set» sobre cada
   conjunto, acción Block (o una regla con una instrucción OR sobre ambos).
3. Crea una identidad de IAM para la sincronización con únicamente esta
   política (los dos ARN están en la página de cada IP set):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Con `aws_scope` `CLOUDFRONT` los conjuntos son globales, por lo que sus
   ARN dicen
   `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([acciones, recursos y claves de condición para AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Configura `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` con `aws_ipv4_set_id`, `aws_ipv6_set_name` con
   `aws_ipv6_set_id` y `aws_scope` (`REGIONAL`, por defecto, o `CLOUDFRONT`)
   (`SHIELDON_EDGE_AWS_*`). Con credenciales temporales, también
   `aws_session_token`; caducan, así que lo que ejecute la sincronización
   debe renovarlas.

Se admiten las regiones comerciales y GovCloud (`us-gov-*`)
([endpoints de AWS WAF](https://docs.aws.amazon.com/general/latest/gr/waf.html));
las regiones de China (`cn-*`) y aisladas (`*-iso*-*`) se rechazan como
error de configuración en `aws_region`. Las direcciones salen en notación
CIDR (`192.0.2.44/32`); se acepta cualquier rango excepto `/0`.

Límites ([cuotas de AWS WAF](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10.000 direcciones en notación CIDR por IP set (fijo; el controlador
rechaza escribir más, así que mantén `max_entries` dentro de 10.000 por
versión); 100 IP sets por cuenta y región por defecto; una llamada por
segundo a una acción Update y cinco por segundo a una acción Get, por
cuenta y región, límites dentro de los cuales el tamaño de lote de 10.000
(el valor por defecto y el máximo) mantiene holgadamente cada ejecución.

### Google Cloud Armor

Una regla de política de seguridad de Cloud Armor solo admite diez rangos
([cuotas](https://docs.cloud.google.com/armor/quotas)), por lo que los
bloqueos van a **grupos de direcciones** de Network Security
referenciados por una regla de denegación. Un grupo es IPv4 o IPv6, fijado
al crearlo, igual que su capacidad
([resumen](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
por lo que el controlador mantiene dos, uno por versión (cualquiera de los
dos puede omitirse). Los grupos de direcciones requieren **Cloud Armor
Enterprise** y funcionan únicamente con políticas de seguridad de backend
globales. El controlador inicia sesión con la clave de la cuenta de
servicio, lo que requiere la extensión `openssl` de PHP.

Configuración ([configurar grupos de direcciones](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Habilita la API de Network Security (`networksecurity.googleapis.com`).
2. Crea los grupos, por ejemplo:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Añade una regla de denegación a la política de seguridad de backend,
   expresión
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Crea una cuenta de servicio y una clave JSON para ella, y concédele, en
   el proyecto, un rol personalizado únicamente con
   `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` y
   `networksecurity.operations.get` (los permisos que citan las
   referencias de
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   y [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems),
   además de leer las operaciones que inician). El rol predefinido Compute
   Network Admin también funciona, pero concede mucho más.
5. Configura `google_credentials` (la propia clave JSON, o la ruta al
   archivo que la contiene, legible solo por la sincronización),
   `google_ipv4_group` y/o `google_ipv6_group`, y opcionalmente
   `google_project_id` (el `project_id` de la clave por defecto) y
   `google_location` (`global`) (`SHIELDON_EDGE_GOOGLE_*`).

Límites ([cuotas](https://docs.cloud.google.com/armor/quotas)): un grupo
admite hasta la capacidad fijada al crearlo, como máximo 150.000 rangos
IPv4 o 50.000 IPv6; una llamada modifica como máximo 50.000 rangos IPv4 o
20.000 IPv6, por lo que el tamaño de lote (1000 por defecto) es como
máximo 20.000. La capacidad de todos los grupos de ámbito de proyecto
también cuenta frente a una cuota por proyecto y por organización, en la
que un rango IPv6 cuenta por tres. Mantén `max_entries` dentro de la
capacidad de los grupos; por encima de ella Google rechaza el cambio y el
resultado así lo indica.

### Azure WAF

Reglas personalizadas con una condición `IPMatch` en una política WAF de
**Front Door** o **Application Gateway**. El controlador posee las reglas
llamadas `{prefix}1`, `{prefix}2`, ... (`ShieldonBans1`, ... por defecto)
con las prioridades desde `azure_first_priority` en adelante (de 90 a 99
por defecto), y deja intacta cualquier otra regla y ajuste de la política
tal como los lee. Una regla admite como máximo 600 rangos, por lo que los
bloqueos se reparten en tantas reglas como necesiten, hasta
`azure_max_rules` (10 por defecto).

1. Crea (o elige) la política WAF asociada al endpoint de Front Door o al
   Application Gateway. Mantén libres las prioridades de
   `azure_first_priority` a `azure_first_priority + azure_max_rules - 1`:
   la sincronización se niega a ejecutarse mientras otra regla ocupe una.
2. Registra una aplicación en Entra ID, crea un secreto de cliente para
   ella y concede a su entidad de servicio, únicamente sobre la política,
   un rol personalizado con:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     y `/write`;
   - Application Gateway:
     `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     y `/write`
   ([permisos de red](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Configura `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, por defecto, o
   `application_gateway`), y opcionalmente `azure_rule_prefix`,
   `azure_first_priority`, `azure_max_rules`, `azure_values_per_rule`,
   `azure_match_variable` y `azure_ipv6` (más abajo)
   (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php` enumera las que lee de
   `.env`).

La dirección que compara una regla:

- Front Door tiene `SocketAddr`, la dirección que se conectó a Front Door,
  y `RemoteAddr`, la dirección original del cliente, normalmente procedente
  de `X-Forwarded-For`, que el cliente puede escribir
  ([reglas de restricción de IP](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` es el par TCP, que Front Door reenvía como
  `X-Azure-SocketIP` y añade como la entrada situada más a la derecha en
  `X-Forwarded-For`; `RemoteAddr` coincide con `X-Azure-ClientIP`, que
  según Microsoft «puede ser sobrescrito arbitrariamente por un usuario»
  ([cabeceras HTTP de Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  El controlador usa `SocketAddr` por defecto, una dirección que un
  cliente bloqueado no puede cambiar. `azure_match_variable` debe
  coincidir con la cabecera de la que Shieldon lee la IP del cliente: con
  `SocketAddr`, lee `X-Azure-SocketIP` (o la entrada más a la derecha de
  `X-Forwarded-For`), nunca `X-Azure-ClientIP`, o de lo contrario Shieldon
  bloqueará una dirección escrita por el cliente y la regla perimetral
  comparará otra (un `X-Forwarded-For` falsificado podría incluso hacer
  bloquear la dirección de otra persona). El preajuste de proxy de
  confianza `azure` lee `X-Azure-SocketIP`. Establece `RemoteAddr` solo
  cuando haya un proxy de confianza delante de Front Door y Shieldon lea
  la dirección que este reenvía.
- Las reglas de Application Gateway comparan `RemoteAddr`, la dirección de
  la conexión, y su `IPMatch` solo admite IPv4
  ([reglas personalizadas](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  los bloqueos IPv6 se excluyen como `unsupported`.
- La documentación de Front Door no indica si `IPMatch` admite IPv6, por
  lo que allí también se excluyen los bloqueos IPv6 salvo que se active
  `azure_ipv6`; pruébalo en tu política antes de activarlo, ya que una
  escritura rechazada también detiene los bloqueos IPv4.

Límites ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 reglas personalizadas por política en ambos, compartidas con tus
propias reglas; 600 rangos IP por regla personalizada (Front Door
clásico) o por condición de coincidencia (Front Door Standard y Premium);
540 rangos IP por condición de coincidencia en Application Gateway, 600 con
CRS 3.2 o DRS. `azure_values_per_rule` es 600 en Front Door y 540 en
Application Gateway por defecto (como máximo 600), y las prioridades de
Application Gateway van de 1 a 100. El controlador rechaza escribir más de
`azure_max_rules × azure_values_per_rule` entradas (6.000 o 5.400 por
defecto); mantén `max_entries` dentro de ese límite.

## La IP real del cliente detrás de un perímetro

Detrás de un perímetro, la conexión procede del perímetro: cada bloqueo
recaería sobre la dirección del propio perímetro. Establece
`SHIELDON_TRUSTED_PROXY_PRESET` (`shieldon.trusted_proxies.preset`) al
perímetro y Shieldon leerá la dirección del cliente desde la cabecera del
perímetro, únicamente cuando la conexión proceda de los rangos publicados
del perímetro (o de los proxies listados en
`shieldon.trusted_proxies.proxies`), recorriendo `X-Forwarded-For` desde
la derecha. Un solo preajuste cada vez: los perímetros envían cabeceras
distintas.

| Preajuste | Cabecera | Rangos de confianza | Fuentes |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Los rangos IP de Cloudflare | [Cabeceras HTTP](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [API de lista de IP](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | Los servidores orientados al origen de CloudFront (`CLOUDFRONT_ORIGIN_FACING`) | [Comportamiento de origen personalizado](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [sintaxis de ip-ranges.json](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (o `gcp`) | `X-Forwarded-For`, menos la dirección propia del balanceador | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [Balanceador de carga de aplicaciones externo](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | La etiqueta de servicio `AzureFrontDoor.Backend` | [Cabeceras de Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [seguridad del origen](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [descarga de etiquetas de servicio](https://www.microsoft.com/download/details.aspx?id=56519) |

- El balanceador de carga de Google añade `client, load-balancer` a
  `X-Forwarded-For`, de modo que el preajuste salta una entrada tras cada
  salto procedente de los rangos de Google, y solo entonces; un proxy
  inverso propio delante de PHP no desplaza al cliente.
- `X-Azure-SocketIP` es la dirección que comparan las reglas `SocketAddr`
  de Front Door; `X-Azure-ClientIP`, modificable por el cliente, nunca se
  lee.
- Un Application Load Balancer de AWS no tiene rangos publicados: añade
  sus subredes a `proxies`. Detrás de CloudFront y un ALB, el preajuste
  confía en ambos.
- Los rangos se distribuyen con Shieldon, junto con su fecha de
  publicación. `php artisan shieldon:edge-ranges [preset]` obtiene las
  listas de Cloudflare y AWS (o lee el archivo de etiquetas de servicio de
  Azure con `--file`, ya que Microsoft lo publica tras una página de
  descarga) y las guarda en la base de datos (una fila de la tabla
  `shieldon_files`), que entonces prevalece sobre los datos incluidos.
  Todos los servidores leen esa única copia, así que ejecútalo en un solo
  servidor semanalmente. Una petición lee la copia del almacén de caché
  de ajustes (la tabla en caso de fallo de caché, y después una vez cada
  `cache_ttl`), y una actualización la escribe en la caché de inmediato; un
  worker de larga duración la conserva en memoria durante un minuto. No se
  descarga nada durante una petición. Google documenta sus rangos solo en
  texto, por lo que cambian con una nueva versión de Shieldon.
- `shieldon:doctor` advierte cuando los rangos en uso tienen más de 90
  días de antigüedad o cuando la copia almacenada no puede leerse o
  usarse. El panel muestra esa misma copia y la edita
  ([Rangos de red del perímetro](#rangos-de-red-del-perímetro)); una
  actualización posterior sustituye esas ediciones.

Esto cubre únicamente el `Visitor` propio de Shieldon. `TrustProxies` de
Laravel y `Request::ip()` no se modifican, así que configúralos también
para el resto de la aplicación (para Cloudflare, confía en sus rangos y
lee `CF-Connecting-IP`, o usa un paquete que lo haga). Con un balanceador
de carga entre el perímetro y PHP, consulta
[Ejecución en varios servidores](several-servers.md).

## Véase también

- [fail2ban](fail2ban.md): bloqueo en un único servidor accesible
  directamente, sin perímetro.
- [EDGE.md](../../3.x/design/EDGE.md): el diseño de la sincronización,
  para colaboradores.
- [Comandos de Artisan](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
