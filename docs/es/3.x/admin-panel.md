# Panel de administración

[Toda la documentación](README.md)

El panel de administración muestra lo que Shieldon ha bloqueado y te permite modificar las reglas, los límites y los firewalls perimetrales sin necesidad de hacer un despliegue. Esta página recorre sus pantallas y luego cubre el registro de auditoría, la página del sistema y tu propio logotipo. El inicio de sesión, las cuentas, los roles y la autenticación de dos factores se explican en [Cuentas del panel](panel-accounts.md).

## Dónde se encuentra

El panel vive en `/shieldon` (`shieldon.panel.path`, `SHIELDON_PANEL_PATH`), en el propio host de la aplicación a menos que `shieldon.panel.domain` indique otro. Nada en el panel se abre sin iniciar sesión, en ningún entorno.

- Su API JSON se ejecuta bajo `shieldon.panel.middleware` (`web`), por lo que usa tu sesión y comprueba el token CSRF. Ese middleware debe iniciar una sesión y comprobar el token CSRF, tal como hace `web`: sin la comprobación del token, otro sitio podría bloquear direcciones en tu nombre.
- Todas las respuestas del panel prohíben mostrarse dentro de un marco (`X-Frame-Options` y `frame-ancestors` de CSP).
- `shieldon.panel.path` no debe estar vacío (de lo contrario, el panel ocuparía la página principal de la aplicación); establece `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) en `false` para desactivar el panel. Con rutas en caché, vuelve a ejecutar `php artisan route:cache` después de activarlo o desactivarlo.
- Los archivos compilados del panel se publican con `shieldon:install`; vuelve a publicarlos después de cada actualización (consulta [Instalación](installation.md)).

El panel tiene un único diseño claro; permanece en modo claro incluso en un sistema configurado en modo oscuro.

## Las páginas

| Página | Permiso | Qué muestra |
|---|---|---|
| Panel principal | `dashboard:view` | Peticiones denegadas, desafiadas y puestas en cola durante los últimos `panel.dashboard_days` días (7; de 1 a 90), peticiones bloqueadas por día, las reglas activas, la configuración y la última sincronización de los firewalls perimetrales. |
| Reglas | `rules:view` | Las autorizaciones y los bloqueos almacenados, con el estado de cada bloqueo en el borde; permite añadirlos, modificarlos y levantarlos. |
| Registros | `logs:view` | Las peticiones que detuvo el firewall, filtradas por dirección IP, acción, motivo y fecha/hora. |
| [Componentes de reglas](rule-components.md) | `components:view` | Las etapas de inspección en orden, sus opciones e interruptores, los componentes creados en el panel y una simulación en seco. |
| [Firewalls perimetrales](edge-firewalls.md) | `edge:view` | Los proveedores, sus ajustes y última sincronización, las direcciones que mantiene cada uno y los rangos de las redes perimetrales. |
| [Ajustes](configuration.md) | `settings:view` | Los ajustes en tiempo de ejecución y tu propio logotipo. |
| [Sistema](#página-del-sistema) | `system:view` | Cómo está configurada la instalación y si su estado es saludable. |
| [Usuarios](panel-accounts.md) | `users:view` | Las cuentas del panel, sus roles y permisos. |
| [Registro de auditoría](#registro-de-auditoría) | `audit:view` | Quién cambió qué. |
| [Aprobaciones](mcp.md) | `approvals:view` | Qué solicitaron cambiar los agentes de IA. |
| [Claves de API](api.md) | `api_keys:view` | Las claves para la API REST y el servidor MCP. |

![El panel principal del panel de administración de Shieldon: peticiones denegadas, desafiadas y puestas en cola en los últimos 7 días, peticiones bloqueadas por día, las reglas activas y la configuración.](../../images/panel-dashboard.png)

![La página de Reglas: añadir una autorización o un bloqueo para una dirección IP, y las reglas almacenadas con el estado de cada bloqueo en el borde.](../../images/panel-rules.png)

![La página de Registros: filtros por dirección IP, acción, motivo y fecha/hora, y las peticiones que detuvo el firewall.](../../images/panel-logs.png)

El servidor comprueba el permiso en cada llamada a la API; el panel solo oculta lo que una cuenta no puede usar.

## El menú de la cuenta

La cuenta con la que has iniciado sesión aparece al pie del menú: su botón abre un menú con tu **Cuenta** (contraseña y autenticación de dos factores), las **Claves de API** (con `api_keys:view`), el idioma (English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia, o العربية con diseño de derecha a izquierda; la configuración regional de la aplicación hasta que elijas otra, que este navegador recuerda) y **Cerrar sesión**. El enlace **Documentación de API** en la parte superior derecha (con `api_keys:view`) abre la referencia de la [API REST](api.md) y de [MCP](mcp.md).

En modo gate, el menú muestra al usuario de la aplicación y ofrece únicamente el idioma; consulta [Usar los usuarios de tu aplicación en su lugar](panel-accounts.md).

## Registro de auditoría

Cada cambio realizado en el panel queda registrado en un registro de auditoría (la tabla `shieldon_audit`): reglas, ajustes y credenciales perimetrales, los componentes de reglas y el orden del pipeline, las listas de bloqueo y rangos perimetrales, una sincronización solicitada, el logotipo, cuentas, roles y permisos, el requisito de dos factores, y la contraseña y el segundo factor propios de cada persona. También se registra:

- cada inicio de sesión y confirmación de un cambio sensible (con el segundo factor utilizado: un código de aplicación o un código de recuperación y cuántos quedan);
- cada contraseña o código fallido (con el nombre de usuario intentado, y un código incorrecto al configurar un segundo factor) y cada cierre de sesión;
- lo que modifican `shieldon:admin`, `shieldon:ban`, `shieldon:unban` y `shieldon:pipeline --reset`, con «artisan» y el nombre del comando;
- cada clave de API creada o revocada, cada cambio realizado con una clave y cada clave rechazada (consulta [API REST](api.md)), y cada solicitud de aprobación y su decisión (consulta [Agentes de IA y MCP](mcp.md)).

Cada entrada indica quién (la cuenta, la clave de API y su cuenta, o en modo gate el correo electrónico, nombre o identificador del usuario de la aplicación), qué, la dirección o cuenta afectada, los valores antes y después, y la dirección y navegador desde los que se originó. Los cambios sin nadie detrás (un bloqueo de un filtro, la fachada llamada desde el código de tu aplicación, los comandos programados) no se registran.

Nunca se registran secretos: ninguna contraseña, código, secreto TOTP ni código de recuperación, y una credencial perimetral solo se registra como establecida, borrada u olvidada, mediante su clave. El nombre se copia en la entrada para que siga siendo legible después de eliminar la cuenta.

![La página de Registro de auditoría: filtros por actor, área, evento y fecha/hora, y entradas de inicios de sesión y reglas añadidas o modificadas por cuentas del panel y por shieldon:ban en la línea de comandos, con la dirección y el navegador de origen de cada una.](../../images/panel-audit.png)

La página de Registro de auditoría (cuentas con `audit:view`: Propietarios y Administradores por defecto) muestra las entradas más recientes primero, filtradas por quién, área, evento y fecha/hora; cada una se abre para mostrar qué cambió. El registro incluye el rol y los permisos de cada cuenta y las direcciones desde las que inician sesión las personas, incluidos detalles de las cuentas que la página de Usuarios ocultaría, así que concede `audit:view` teniéndolo en cuenta. Guardar una cuenta o el requisito de dos factores sin cambios no añade ninguna entrada. `shieldon:prune` elimina las entradas con una antigüedad superior a `shieldon.audit.retention_days` (365 días; `null` las conserva todas), o `--audit-days`.

## Página del sistema

La página del sistema (`system:view`: Propietarios y Administradores por defecto) muestra cómo está configurada la instalación y si su estado es saludable, para que no tengas que abrir `.env` ni ejecutar artisan para averiguarlo:

![La página del sistema: la tarjeta de instalación con las versiones de Shieldon, PHP y Laravel, entorno de producción, modo de depuración desactivado, estado de la clave de aplicación, ruta del panel, modo de inicio de sesión y estado de la caché, mostrando la variable de entorno y la clave de configuración de cada ajuste configurable.](../../images/panel-system.png)

- **Instalación:** las versiones de Shieldon, PHP y Laravel, `APP_ENV`, modo de depuración, si `APP_KEY` está configurada, la ruta, dominio y modo de inicio de sesión del panel, y si la configuración y las rutas están en caché. Cuando lo están, un cambio en `.env` solo surte efecto tras `php artisan config:cache` (o `config:clear`), y activar o desactivar el panel, la API REST o el servidor MCP solo tras `php artisan route:cache` (o `optimize`); la página lo indica.
- **Funciones:** cada interruptor con su valor actual y la variable de entorno que lo define: el firewall, el registro y su retención, la API REST, el servidor MCP (desactivado con `SHIELDON_MCP_ENABLED=false`, `laravel/mcp` instalado o no, ausente de las rutas en caché, su URL), el controlador CAPTCHA, el preajuste de proxy de confianza, cada firewall perimetral (sin usar, listo o con ajustes faltantes) y su simulación en seco, cada ruta de alerta, el requisito de dos factores, la cola y los almacenes de caché. Un valor guardado desde el panel aparece marcado como tal, con un enlace a la página de Ajustes, Firewalls perimetrales o Usuarios donde se cambia.
- **Dónde se guardan los datos:** los almacenes y tablas, y si cada servidor los comparte; consulta [Ejecución en varios servidores](several-servers.md).
- **Variables de entorno:** cada variable que lee `config/shieldon.php`, localizada en el propio archivo (tu copia publicada o la del paquete), con su clave de configuración y el valor vigente.
- **Comprobaciones de estado:** las comprobaciones de `shieldon:doctor`, ejecutadas cada vez que se abre la página, con correcto, advertencia, error u omitido y la línea de detalle. No realizan llamadas de red; **Ejecutar comprobaciones de red** (además con `edge:test`, tres por minuto) también solicita a cada firewall perimetral su lista, como hace `shieldon:doctor --edge`. También se muestran el pipeline vigente y las etapas conmutadas en la página Componentes de reglas.

La página es de solo lectura. Una credencial, `APP_KEY`, un token, una URL de webhook, una dirección de alerta o una URL con contraseña solo se muestra como «configurado» o «no configurado», y el texto que una comprobación cita desde fuera (el mensaje de una excepción, el error de un proveedor) se depura eliminando los valores secretos guardados en la configuración y las credenciales almacenadas desde la página Firewalls perimetrales, de modo que un error de proveedor que cite alguno muestra `[hidden]`. La redacción propia de doctor y el mensaje propio de Shieldon para un ajuste que no encaja (que nombra su clave `shieldon.*` y nunca cita una credencial) nunca se modifican. La [API REST](api.md) sirve el mismo informe en `GET /system`, sin las comprobaciones de red.

## Tu propio logotipo

El logotipo de Shieldon en la parte superior izquierda se puede sustituir desde la pantalla de Ajustes (`settings:update`): elige un archivo PNG, JPEG, WebP o SVG de hasta 256 KB, revisa la vista previa y guárdalo. «Restaurar el logotipo predeterminado» recupera el configurado en `config/shieldon.php` o, en su defecto, el logotipo de Shieldon.

El logotipo se guarda en la tabla `shieldon_files`, de modo que todos los servidores muestran el mismo, y se dibuja con 40 píxeles de altura en su propio recuadro en la parte superior izquierda, encima del menú y tan alto como la barra superior, escalado para encajar y nunca deformado; su texto alternativo es el nombre de la aplicación (`app.name`). El logotipo de Shieldon, un archivo vectorial, se dibuja en el mismo recuadro y se incluye con los archivos compilados del panel, al igual que el favicon con su escudo y elefante.

Para configurarlo al desplegar en su lugar, asigna a `shieldon.panel.logo` (o `SHIELDON_PANEL_LOGO`) una URL o una ruta bajo `public/`; un logotipo subido desde el panel prevalece sobre ello.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Las subidas se validan por su contenido, nunca por su nombre ni por el tipo que envía el navegador, y cualquier otra cosa es rechazada. También se rechaza un SVG con scripts, manejadores de eventos, declaraciones o documentos incrustados, y los logotipos solo se muestran a través de `<img>`, donde un SVG no puede ejecutar scripts. El logotipo se sirve desde la propia dirección del panel (`/shieldon/logo`) con su `Content-Type`, `X-Content-Type-Options: nosniff` y una `Content-Security-Policy` de aislamiento, de modo que una `Content-Security-Policy` propia solo necesita `img-src 'self'` para él; la vista previa antes de guardar usa una URL `blob:`.

## Véase también

- [Cuentas del panel](panel-accounts.md): inicio de sesión, roles, autenticación de dos factores y modo gate.
- [API REST](api.md) y [Agentes de IA y MCP](mcp.md): las acciones del panel para scripts y agentes.
