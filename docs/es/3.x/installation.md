# Instalación

[Toda la documentación](README.md)

Esta guía instala Shieldon en una aplicación Laravel: el paquete, sus tablas, el middleware, la dirección del cliente detrás de un proxy, el worker de colas, la limpieza programada y la primera cuenta del panel de administración. Finaliza con las comprobaciones a ejecutar y qué hacer tras actualizar Shieldon. Para un sitio sin Laravel, consulta [Sin Laravel](without-laravel.md).

## Requisitos

- PHP 8.2 o posterior.
- Laravel 12 o 13 (Laravel 13 requiere PHP 8.3).
- Una base de datos para las reglas almacenadas, los registros y los ajustes: MySQL, MariaDB, PostgreSQL o SQLite.
- Un almacén de caché compartido por todos los workers (Redis, Memcached, base de datos; o archivos en un único servidor) para los contadores. El almacén `array` olvida todo después de cada petición, por lo que nunca se activaría ningún límite.
- La extensión GD para el CAPTCHA de imagen predeterminado y el rompecabezas deslizante; el CAPTCHA de prueba de trabajo no necesita nada; Google reCAPTCHA y Cloudflare Turnstile necesitan sus claves. Consulta [Controladores de CAPTCHA](captcha.md).

Opcional:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) para el [servidor MCP](mcp.md) que utilizan los agentes de IA.
- La extensión openssl para el [firewall perimetral](edge-firewalls.md) de Google Cloud Armor, que inicia sesión con la clave de una cuenta de servicio.

## Instalar el paquete

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` publica `config/shieldon.php` y los archivos compilados del panel de administración. Conserva un archivo de configuración publicado previamente a menos que pases `--force`; los archivos del panel siempre se actualizan. Al ejecutarse en una terminal, ofrece ejecutar las migraciones y crear la primera cuenta del panel.

## Migraciones

Las migraciones no se publican: `php artisan migrate` las ejecuta directamente desde el paquete, por lo que tras actualizar Shieldon, basta con ejecutar `php artisan migrate` para incorporar sus nuevas tablas y columnas.

Para modificar una migración, publícalas antes del primer `migrate`:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Cada migración publicada se ejecuta en lugar de la del paquete. Las copias publicadas después del primer `migrate` llevan nuevas marcas de tiempo e intentarían crear las tablas de nuevo. Establecer `shieldon.database.migrations` en `false` las excluye por completo de `migrate`, pensado para aplicaciones que gestionan las suyas propias.

Las tablas se nombran en `shieldon.database.tables`, y `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) elige una conexión distinta a la predeterminada. La migración crea las tablas con los nombres configurados en el momento en que se ejecuta: si cambias un nombre después, renombra la tabla o revierte la migración y vuelve a ejecutarla.

> **Ejecuta la migración antes de activar el middleware.** Las etapas predeterminadas leen la tabla de reglas de Shieldon en cada petición, y todas las peticiones necesitan sus ajustes. Hasta que existan las tablas, y siempre que la base de datos esté caída, las peticiones que pasan por el middleware fallan con un error en lugar de pasar sin comprobación: el firewall falla de forma cerrada. `php artisan shieldon:doctor` comprueba las tablas, los ajustes, las etapas, el almacén de contadores, el controlador de CAPTCHA y el panel; la [página del sistema](admin-panel.md) del panel ejecuta las mismas comprobaciones.

## Proteger tus rutas

Protege tus rutas con el middleware `shieldon`. Para todo el sitio, añádelo al final del grupo `web` en `bootstrap/app.php`, después del middleware de sesión (los filtros de sesión lo necesitan):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

o solo en algunas rutas:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Añadirlo al grupo `web` deja fuera `routes/api.php`, que es lo que necesitan los clientes de API si activas la [cookie de JavaScript](javascript-cookie.md). Dos partes de Shieldon funcionan por su cuenta fuera de este middleware: las rutas trampa del [honeypot](honeypot.md) y el middleware global `CatchProbes`, que permite que la etapa de [sondas de escáneres](scanner-probes.md) vea las rutas que ninguna ruta de la aplicación responde.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) desactiva el firewall sin quitar el middleware.

## Detrás de un CDN o un balanceador de carga

Detrás de un CDN o un balanceador de carga, la conexión proviene del proxy, no del visitante. Hasta que se lo indiques a Shieldon, cada visitante tendrá la dirección del proxy: todos compartirán un único conjunto de contadores, unos minutos con tráfico desafiarán a todo el mundo y cualquier bloqueo recaerá sobre el proxy y, con él, sobre todos los visitantes. Configura esto antes de activar el middleware:

- **Detrás de un servicio perimetral** (Cloudflare, Amazon CloudFront, balanceador de carga de Google, Azure Front Door), indícalo en `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon leerá entonces la dirección del cliente desde la cabecera del servicio perimetral, y solo cuando la conexión provenga de los rangos publicados de dicho servicio. Este ajuste predefinido es propio de Shieldon: para que `Request::ip()` funcione en el resto de tu aplicación, configura también `TrustProxies` de Laravel. Consulta [La IP real del cliente detrás de un servicio perimetral](edge-firewalls.md).
- **Detrás de un balanceador de carga o proxy inverso propio**, configura `TrustProxies` de Laravel con sus direcciones; Shieldon lee `Request::ip()`. Si además hay un servicio perimetral delante, consulta [Ejecución en varios servidores](several-servers.md).

`php artisan shieldon:doctor` comprueba el ajuste predefinido y la antigüedad de sus rangos.

## Ejecutar un worker de colas

Las peticiones bloqueadas se registran y las notificaciones se envían mediante trabajos en cola, nunca mientras el visitante espera, así que ejecuta un worker de colas:

```bash
php artisan queue:work
```

Con la conexión `sync`, el trabajo sí ocurre durante la petición. `shieldon.logs.queue` y `shieldon.notifications.queue` eligen la conexión y la cola (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Durante un ataque se genera un trabajo por cada petición bloqueada: asígnale una cola propia si tus otros trabajos no deben esperar detrás de ella.

## Programar la limpieza

Programa `shieldon:prune` en `routes/console.php`. Elimina reglas caducadas, registros antiguos, entradas antiguas del registro de auditoría y solicitudes de aprobación antiguas:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` es importante en cuanto hay varios servidores; consulta [Ejecución en varios servidores](several-servers.md).

## Crear la primera cuenta del panel

La primera cuenta del panel es un Propietario (Owner), y solo Artisan puede crearla (`shieldon:install` ofrece hacerlo):

```bash
php artisan shieldon:admin create admin
```

Luego inicia sesión en `/shieldon/login`. Consulta [Cuentas del panel](panel-accounts.md) para conocer las demás cuentas, roles y la autenticación en dos pasos, o para permitir el acceso con los propios usuarios de tu aplicación.

## Comprobar la configuración

```bash
php artisan shieldon:doctor
```

El comando doctor comprueba las tablas, los ajustes, las etapas, el almacén de contadores, el controlador de CAPTCHA, las alertas, los firewalls perimetrales y el panel, y advierte sobre cualquier elemento que solo funcione en un único servidor. `--edge` también solicita su lista a cada firewall perimetral. La [página del sistema](admin-panel.md) del panel ejecuta las mismas comprobaciones.

## Tras actualizar Shieldon (3.x)

Después de `composer update`:

1. Ejecuta `php artisan migrate` para las nuevas tablas y columnas.
2. Vuelve a publicar los archivos compilados del panel (el panel avisa cuando están desactualizados):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` hace lo mismo.
3. Si tienes rutas o configuración en caché, vuelve a cachearlas (`php artisan optimize`).

Para migrar un sitio en 2.x, consulta [UPGRADE.md](../../../UPGRADE.md).

## Consulta también

- [Cómo funciona](how-it-works.md): qué hace el middleware con cada petición.
- [Configuración](configuration.md): cada sección de `config/shieldon.php`.
- [Panel de administración](admin-panel.md): qué muestra el panel.
