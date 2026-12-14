# Sondas de escáneres

[Toda la documentación](README.md)

Los escáneres de vulnerabilidades prueban las mismas rutas en todos los sitios: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, el nombre de una web shell. La etapa `ProbeRule` deniega esas peticiones y bloquea al cliente que insiste. Esta página cubre el bloqueo, el catálogo de rutas, cómo elegir grupos y escribir patrones, por qué tus propias rutas siempre prevalecen y cómo la etapa ve peticiones que ninguna ruta responde. Fuera de Laravel, consulta [Sin Laravel](without-laravel.md).

## Qué hace

`ProbeRule` deniega una petición a una ruta sonda, con cualquier método, la registra con el motivo `scan_probe` y bloquea al cliente una vez que ha realizado `probes.ban_after` peticiones de este tipo dentro de `probes.ban_window` segundos (3 en 10 minutos por defecto) durante `probes.ban_seconds` (un día; 0 o null de forma permanente, lo que también lo envía a los [firewalls perimetrales](edge-firewalls.md)). Cada sonda se deniega de todos modos: el conteo solo protege a una persona que siguió un enlace antiguo, mientras que un escáner prueba docenas.

- El conteo se guarda en el almacén de contadores, por lo que es compartido por tus servidores cuando el almacén lo es (un almacén `array` lo olvida tras cada petición, así que no se bloquea nada mientras `ban_after` sea mayor que 1; doctor advierte de ello).
- Suma la ventana actual y la anterior, de modo que un escáner que espacia sus sondas al borde de la ventana sigue siendo contado.
- Cuenta a un cliente IPv6 por su red (`ipv6_prefix`, /64 por defecto), igual que hace el filtro de frecuencia; cada dirección que alcanza el conteo queda bloqueada.
- Las peticiones que llegan juntas guardan un único bloqueo.
- El bloqueo se [alerta](alerts.md) como `probe_ban`, que está desactivado en `notifications.events` por defecto, ya que las sondas son el ruido de fondo de cualquier sitio público.

## El catálogo

Las rutas vienen agrupadas, mantenidas en `Shieldon\Core\Probes\DefaultCatalogue` y actualizadas con el paquete:

| Grupo | Ejemplos |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, a cualquier profundidad |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (no `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` a cualquier profundidad; `/pma/`, `/adminer/` desde la raíz |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | Rutas de Drupal, Joomla, Magento, TYPO3 y otros CMS |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` desde la raíz |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` y sus archivos comprimidos, `backup.zip`, `site.tar.gz`, `*.php.bak` y otras copias de editor; `/backup/`, `/backups/` desde la raíz |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | Rutas de routers, pasarelas VPN, Exchange, Tomcat, WebLogic y Solr |
| `php_files` | Cualquier URL `.php`, `.asp`, `.aspx` o `.jsp`; desactivado por defecto, para aplicaciones que no sirven ninguno |

Un patrón que es una palabra corriente (`backups`, `adminer`, `actuator`) coincide solo desde la raíz, por lo que `/settings/backups` sigue siendo tuya.

## Elegir grupos y patrones

En `config/shieldon.php`:

| Clave | Qué contiene |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Consérvalo para que las actualizaciones traigan las rutas que los escáneres hayan adoptado desde entonces; reemplázalo para mantener una lista propia. |
| `probes.extra` | Grupos propios o patrones añadidos a un grupo con el mismo nombre. |
| `probes.disabled_groups` | Grupos desactivados. |
| `probes.enabled_groups` | Grupos de `DefaultCatalogue::OFF` activados. |
| `probes.patterns` | Patrones propios. |
| `probes.exceptions` | Rutas que nunca son sondas: las que tu sitio sirve sin una ruta o solía servir (un sitio que migró de WordPress conserva enlaces antiguos a `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | El bloqueo. |
| `probes.ban_cross_site` | Si una petición hecha para otro sitio también bloquea; consulta [Peticiones que no bloquean](#peticiones-que-no-bloquean). |
| `probes.catch_unrouted` | Si se ejecuta el middleware global `CatchProbes`; consulta [más abajo](#como-llegan-las-sondas-que-ninguna-ruta-responde). |

`DefaultCatalogue::OFF` nombra los grupos desactivados salvo que los actives (`php_files`), y los dos ajustes de grupos guardan únicamente tus cambios respecto a eso. Un grupo que añada una versión posterior estará activado, salvo que la versión lo incluya en `OFF` porque pueda afectar rutas que una aplicación normal sirve; en ambos casos, las elecciones que guardaste se mantienen tal como estaban.

En la página [Componentes de reglas](rule-components.md) del panel, la tarjeta de la etapa activa y desactiva los grupos, admite tus propios patrones y excepciones, ajusta el bloqueo, lista los patrones de cada grupo y prueba una ruta frente a las opciones guardadas, mostrando la ruta que la responde si existe (y si esa ruta solo busca la ruta, consulta más abajo); indica cuando la etapa está desactivada, caso en el cual no deniega nada. Los ajustes del panel prevalecen sobre la configuración, como en todo lo demás.

## Escribir un patrón

Un patrón se escribe igual que los del catálogo, sin expresiones regulares:

| Patrón | Coincide con |
|---|---|
| `/wp-login.php` | Esa ruta, desde la raíz. |
| `/wp-admin/` | Una `/` final: esa ruta y todo lo que hay debajo. |
| `/*.sql` | `*` representa cualquier carácter dentro de un segmento. |
| `**/.env` | Un primer segmento `**` coincide a cualquier profundidad: `/.env`, `/api/.env` y `/laravel/core/.env` por igual. |

No se distinguen mayúsculas y minúsculas. Un patrón necesita al menos 3 caracteres aparte de `*` y `/`, y como máximo 8 asteriscos, de modo que ninguno pueda abarcar todas las rutas. Un patrón no puede terminar un segmento con un punto, ya que ninguna ruta comparada lo conserva.

Las rutas se comparan decodificadas y resueltas, una `\` se lee como `/`, cada segmento se corta en un byte NUL y sin puntos ni espacios finales, de modo que `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` y `/.env.` son todas `/.env`.

## Una ruta de tu aplicación siempre prevalece

Una ruta que responde una ruta de tu aplicación nunca es una sonda, digan lo que digan los patrones: una aplicación que sirve `/info.php` lo conserva.

- Las rutas que responden a cualquier cosa no cuentan: la ruta fallback, una catch-all (solo parámetros, uno de los cuales acepta `/`, como `/{any}` con `->where('any', '.*')` o `->where('page', '.+\.html')`) y las trampas del honeypot.
- Una ruta que busca la ruta cuenta mientras la sirve, y deja de contar cuando responde 404: una solo de parámetros (`/{user}/{repo}`, `/{slug}`), o un prefijo con un parámetro que acepta `/` (`storage/{path}`, que sirve el disco local, `/docs/{path}`). Así, `/{slug}` conserva `/backup` si tiene esa página y la deniega si no, y `/storage/exports/data.sql` se descarga mientras el archivo esté ahí. Esto también aplica con el middleware `shieldon` en esa ruta o de forma global: el firewall dejó pasar la petición, la ruta respondió 404 y solo la etapa de sondas vuelve a comprobarla (ninguna otra etapa cuenta la petición dos veces), salvo que una etapa haya permitido la petición directamente (la lista de permitidos, un rastreador de confianza).
- Si un parámetro acepta `/` se determina comprobando su patrón frente a rutas de ejemplo, por lo que un patrón poco común puede pasarse por alto; da a esa ruta un segmento fijo o añade sus rutas a las excepciones.
- La búsqueda utiliza el esquema y el host que ve la aplicación (rutas de dominio, rutas `https`, un host reenviado por un proxy de confianza) y nunca enlaza modelos de ruta, por lo que la petición en curso conserva sus modelos.
- Una ruta que una ruta de tu aplicación responde solo para otros métodos (un 405) tampoco se intercepta.

`shieldon:doctor` lista las rutas del catálogo a las que responden tus rutas fijas, para que puedas distinguir si la ruta es intencionada (añade la ruta a `probes.exceptions` para indicarlo) o sirve algo que no debería.

### Aplicaciones SPA y rutas catch-all

Una aplicación de una sola página (SPA), o una ruta catch-all, envía todas las rutas a un único manejador, por lo que ninguna ruta sonda es nunca «tuya» para la etapa, y deniega cada una antes de que se ejecute el manejador. Cada petición que recibe esa ruta lee los ajustes y compara su ruta contra el catálogo (ambos compilados una vez por contenedor) antes de ejecutar el manejador. Si tu frontend enruta una ruta incluida en un patrón (una página `/backups`, una pantalla `/adminer`), añádela a `probes.exceptions` o desactiva su grupo; el comprobador del panel te dice qué patrón captura una ruta.

## Cómo llegan las sondas que ninguna ruta responde

![Cómo llega una sonda de escáner al firewall: los 404 sin ruta son capturados por el middleware global CatchProbes, las rutas catch-all como fallback o /{any} con where('any', '.*') se detienen en RouteMatched antes de que se ejecute su manejador, las rutas de búsqueda se comprueban solo cuando responden 404 (volviendo a ejecutar únicamente la etapa de sondas si el firewall ya se ejecutó), y las rutas fijas de la aplicación siempre prevalecen.](../../images/probes.svg)

La mayoría de las sondas no coinciden con ninguna ruta, por lo que el middleware `shieldon`, que se ejecuta en rutas, nunca las ve. El proveedor añade `CatchProbes` al final del middleware global (`probes.catch_unrouted`, activado por defecto) y escucha el evento `RouteMatched` del enrutador:

- Cuando el enrutador elige la ruta fallback o una ruta catch-all para una sonda, el firewall responde antes de que se ejecute el manejador de la ruta, de modo que el manejador nunca la ve.
- En caso contrario, el middleware deja pasar la petición y actúa solo ante un 404. Entonces compila el catálogo (una vez por contenedor: también por petición bajo Octane, igual que el pipeline) y, si es una sonda, ejecuta el firewall sobre la petición.

Una petición a la que responde una ruta fija tuya, incluida la página de inicio, cuesta únicamente la lectura del código de estado y nada más; el firewall se ejecuta una sola vez por petición sin importar cómo estén colocados ambos. Una petición cuya cabecera Host rechaza Symfony (no es un nombre de host o no es uno de tus hosts de confianza) sigue siendo inspeccionada y registrada; ninguna ruta tuya cuenta como si la sirviera.

Doctor advierte cuando nada permite que la etapa vea esas peticiones: `CatchProbes` eliminado del middleware global, o `catch_unrouted` desactivado sin el middleware `shieldon` allí. Una página cacheada delante de la aplicación (un CDN, un archivo estático servido por el servidor web) nunca llega a PHP; tampoco lo hace una sonda a la que responde el propio servidor web, como `/.git/config` bajo una regla que deniega archivos ocultos (dotfiles).

## Peticiones que no bloquean

El resto funciona igual que en el [honeypot](honeypot.md):

- Una dirección interna se deniega pero nunca se bloquea.
- Un bloqueo manual se mantiene tal como está.
- Un cliente que afirma tener el agente de usuario de un rastreador de confianza sin poder verificarse se bloquea durante 10 minutos como máximo.
- Una petición de navegador hecha para otro sitio (un `<img>` en la página de alguien apuntando a `/.env`) se deniega pero no se bloquea salvo que actives `probes.ban_cross_site`; consulta [Bloquear peticiones hechas para otros sitios](cross-site-bans.md) para ver qué captura este interruptor y qué no.

Mantén la etapa debajo de la regla de IP, las reglas almacenadas y los rastreadores de confianza, tal como viene por defecto; permite tus propios escáneres de seguridad antes de apuntarlos hacia el sitio.

## Consulta también

- [Honeypot](honeypot.md).
- [Bloquear peticiones hechas para otros sitios](cross-site-bans.md).
- [Componentes de reglas](rule-components.md): la tarjeta de la etapa y su comprobador de rutas.
