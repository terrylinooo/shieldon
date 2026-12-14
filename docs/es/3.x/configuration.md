# Configuración

[Toda la documentación](README.md)

Shieldon se configura en `config/shieldon.php`, y muchas de sus opciones también pueden cambiarse en tiempo de ejecución desde el panel de administración. Esta página relaciona las secciones del archivo con las páginas que las explican, indica qué opciones puede cambiar el panel y cómo se cachean los valores almacenados, y explica las páginas visibles para el visitante y sus traducciones.

## config/shieldon.php

Todo está en `config/shieldon.php`, documentado sección por sección (publícalo con `php artisan shieldon:install`):

| Sección | Qué contiene |
|---|---|
| `enabled` | Desactivar el firewall sin quitar el middleware (`SHIELDON_ENABLED`). |
| `stages` | Las reglas y filtros a ejecutar, en orden. Añade tus propias clases. Consulta [Cómo funciona](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Listas y límites de cada etapa. |
| `bans` | Duración del bloqueo temporal y escalado. Consulta [Cómo funciona](how-it-works.md). |
| `honeypot`, `probes` | El archivo trampa y el bloqueo del honeypot; el catálogo, grupos, patrones, excepciones y bloqueo de las sondas de escáneres. Consulta [Honeypot](honeypot.md) y [Sondas de escáneres](scanner-probes.md). |
| `captcha` | El controlador de CAPTCHA (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), sus claves y la ruta del desafío. Consulta [Controladores de CAPTCHA](captcha.md). |
| `pages` | Un enlace de contacto para personas bloqueadas por error; si las páginas muestran el motivo. Consulta [más abajo](#paginas-y-traducciones). |
| `panel` | La ruta del panel de administración, dominio, middleware, modo de inicio de sesión, tiempo de inactividad, días del panel principal y logotipo. Consulta [Panel de administración](admin-panel.md) y [Cuentas del panel](panel-accounts.md). |
| `api`, `mcp` | Las claves y límites de la API REST; el interruptor y aprobaciones del servidor MCP. Consulta [API REST](api.md) y [Agentes de IA y MCP](mcp.md). |
| `settings` | Cómo se cachean los ajustes en tiempo de ejecución. Consulta [más abajo](#ajustes-en-tiempo-de-ejecucion). |
| `logs`, `audit` | Retención y cola de registros; retención del registro de auditoría. |
| `notifications` | Dónde van las alertas (correo, Slack, Discord, Telegram, cualquier canal de notificación) y con qué frecuencia. Consulta [Alertas](alerts.md). |
| `edge`, `trusted_proxies` | Los firewalls perimetrales y sus credenciales; lectura de la dirección del cliente detrás de un servicio perimetral. Consulta [Firewalls perimetrales](edge-firewalls.md). |
| `database`, `counters`, `dns` | La conexión y los nombres de las tablas, y los almacenes de caché para contadores y respuestas DNS. Consulta [Ejecución en varios servidores](several-servers.md). |

La [página del sistema](admin-panel.md) del panel enumera cada variable de entorno que lee el archivo, junto con su clave de configuración y el valor vigente.

## Ajustes en tiempo de ejecución

Muchas opciones también pueden cambiarse en tiempo de ejecución, desde el panel de administración o con `Shieldon::updateSettings()`: las listas de las reglas, los límites y ventanas de los filtros, bloqueos y escalado, el controlador de CAPTCHA, las opciones de las páginas, la retención de registros, los eventos de notificación, las opciones del honeypot y de las sondas de escáneres, el orden e interruptores del pipeline y los firewalls perimetrales (`Shieldon\Core\Settings\SettingsSchema` enumera las claves). Un valor almacenado reemplaza al del archivo hasta que se restablece («Usar valor de configuración» en el panel). La lista de etapas, las conexiones y las rutas solo se leen del archivo, igual que todas las credenciales salvo las de los firewalls perimetrales.

![La página Configuración: subida de tu propio logotipo y ajustes en tiempo de ejecución para el controlador de CAPTCHA, retención de registros, eventos de notificación y páginas para visitantes, mostrando cada uno su valor de configuración.](../../images/panel-settings.png)

Las opciones de una etapa se encuentran en su tarjeta dentro de la página [Componentes de reglas](rule-components.md) en lugar de en la página Configuración; las de los firewalls perimetrales están en la página [Firewalls perimetrales](edge-firewalls.md).

Los ajustes almacenados se leen de la tabla de ajustes una vez y se cachean en `settings.cache_store` (null para el almacén predeterminado) durante `settings.cache_ttl` segundos (una hora; 0 lee la tabla en cada petición). Un cambio escribe los nuevos ajustes en la caché de inmediato, de modo que los servidores que comparten el almacén los ven en su siguiente petición; con un almacén que no es compartido (`file`), los demás servidores ven el cambio cuando caduca su caché. Bajo Octane, un worker conserva los ajustes con los que arrancó hasta que se reinicia.

Todas las peticiones que pasan por el middleware `shieldon` necesitan estos ajustes, sean cuales sean las etapas: hasta que exista la tabla de ajustes, o mientras la caché haya caducado y la base de datos esté caída, esas peticiones fallan en lugar de pasar sin comprobación, y lo mismo ocurre con un valor almacenado editado a mano que no sea válido. Establecer `enabled` en `false` omite Shieldon sin leerlos.

## Páginas y traducciones

Las páginas de desafío, rechazo y cola son vistas Blade con traducciones en inglés, chino tradicional, chino simplificado y japonés. Publícalas para modificarlas:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Un `layout.blade.php` publicado debe mantener `@stack('styles')` dentro de su etiqueta `<style>`: la página de desafío inserta ahí los estilos del controlador (los del rompecabezas deslizante o los de un controlador propio que implemente `HasStyles`). Un layout publicado antes de que existiera el controlador deslizante carece de él y el rompecabezas se muestra sin estilos; vuelve a publicarlo o añade la línea. `php artisan shieldon:doctor` advierte cuando el controlador es el deslizante y un layout publicado carece de la pila, o una vista de desafío publicada carece del bloque `@push('styles')`.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) añade un enlace para las personas bloqueadas por error: una URL `http(s)` o `mailto`, o una ruta; cualquier otro valor se omite y se registra en el log. `pages.show_reason` añade el código del motivo, como `minutely_limit`, a las páginas y al JSON; consulta [Veredictos](how-it-works.md).

## Consulta también

- [Instalación](installation.md).
- [Comandos de Artisan y el facade](artisan.md): `Shieldon::updateSettings()`.
- [Extensión](extending.md): ajustes propios.
