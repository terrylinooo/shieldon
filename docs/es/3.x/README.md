# Documentación de Shieldon 3.x

Las guías para instalar, configurar y ejecutar Shieldon 3.x, un firewall de aplicaciones web para PHP con integración de primer nivel para Laravel. Comienza por [Instalación](installation.md) y [Cómo funciona](how-it-works.md); el resto se puede leer en cualquier orden. La portada del proyecto es el [README](../../../README.md).

Las guías que aparecen a continuación están dirigidas a quienes instalan y administran Shieldon; sus nombres de archivo están en minúsculas. Los documentos de diseño para colaboradores viven aparte, en [design/](#para-colaboradores), con nombres en mayúsculas. Las guías de más de 400 líneas comienzan con una lista de sus secciones.

## Primeros pasos

| Documento | Qué cubre |
|---|---|
| [Instalación](installation.md) | Requisitos, el paquete, las migraciones, el middleware, la dirección del cliente detrás de un CDN o balanceador de carga, el worker de colas, la limpieza programada, la primera cuenta del panel y la actualización de Shieldon (3.x). |
| [Cómo funciona](how-it-works.md) | Los términos, las capas, el pipeline de inspección, los veredictos, las reglas, los filtros y los bloqueos. |
| [Configuración](configuration.md) | Las secciones de `config/shieldon.php`, los ajustes en tiempo de ejecución, y las páginas visibles para el visitante junto con sus traducciones. |

## Protección

| Documento | Qué cubre |
|---|---|
| [Componentes de reglas](rule-components.md) | Ordenar y activar o desactivar etapas en el panel, la comprobación de orden, componentes creados sin código y cómo probar una petición. |
| [Honeypot](honeypot.md) | URLs señuelo ocultas en tu JavaScript que bloquean a quien solicite una. |
| [Sondas de escáneres](scanner-probes.md) | Denegar las rutas que prueban los escáneres de vulnerabilidades y bloquear a quienes insisten. |
| [Bloquear peticiones hechas para otros sitios](cross-site-bans.md) | Por qué una petición realizada por un navegador hacia otro sitio no se bloquea por defecto, y el interruptor que la bloquea. |
| [La cookie de JavaScript](javascript-cookie.md) | Desafiar a clientes que no ejecutan JavaScript y mantener funcionando las peticiones AJAX y clientes de API. |
| [Controladores de CAPTCHA](captcha.md) | Imagen, prueba de trabajo, rompecabezas deslizante, reCAPTCHA y Turnstile: qué demuestra y qué cuesta cada uno. |

## Operaciones

| Documento | Qué cubre |
|---|---|
| [Alertas](alerts.md) | Alertas de bloqueo por correo, Slack, Discord y Telegram, y la protección contra inundaciones. |
| [Firewalls perimetrales](edge-firewalls.md) | Enviar bloqueos permanentes a Cloudflare, AWS WAF, Google Cloud Armor o Azure WAF, y leer la dirección del cliente detrás de un servicio perimetral. |
| [Bloqueo en el servidor con fail2ban](fail2ban.md) | Descartar direcciones bloqueadas en un único servidor al que se accede directamente. |
| [Ejecución en varios servidores](several-servers.md) | Qué estado reside en cada lugar y qué debe compartir cada servidor. |
| [Limitaciones conocidas](known-limitations.md) | Compromisos y limitaciones que conviene conocer. |

## El panel de administración y automatización

| Documento | Qué cubre |
|---|---|
| [Panel de administración](admin-panel.md) | Las páginas del panel, el registro de auditoría, la página del sistema y tu propio logotipo. |
| [Cuentas del panel](panel-accounts.md) | Cuentas, roles y permisos, autenticación en dos pasos y cómo permitir el acceso a los usuarios de tu aplicación. |
| [API REST](api.md) | Claves de API, endpoints, errores, límites y el documento OpenAPI. |
| [openapi.json](openapi.json) | El documento OpenAPI 3.1 de la API REST, mantenido al día con el código mediante una prueba. |
| [Agentes de IA y MCP](mcp.md) | El servidor MCP, sus herramientas, aprobaciones y límites estrictos, y cómo conectar un cliente. |
| [Comandos de Artisan y el facade](artisan.md) | Cada comando, el facade `Shieldon` y los eventos. |

## Más allá de Laravel

| Documento | Qué cubre |
|---|---|
| [Extensión](extending.md) | Etapas, controladores de CAPTCHA y ajustes propios. |
| [Sin Laravel](without-laravel.md) | PHP puro y WordPress: el controlador frontal, honeypot, sondas, alertas y sincronización perimetral. |

## Actualización

[UPGRADE.md](../../../UPGRADE.md) enumera lo que cambió desde la versión 2.x y cómo migrar una instalación 2.x; [CHANGELOG.md](../../../CHANGELOG.md) lista los cambios por cada lanzamiento.

## Para colaboradores

Los documentos en `design/` son los contratos de diseño frente a los cuales se evalúan el código y las revisiones. Los usuarios no los necesitan.

| Documento | Qué cubre |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Objetivos, capas, flujo de peticiones, patrones, estructura de directorios, líneas base de seguridad y rendimiento, y pruebas. |
| [EDGE.md](../../3.x/design/EDGE.md) | El diseño de la sincronización con firewalls perimetrales y cómo se comunica cada controlador con su proveedor. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Lo que se construyó en cada fase y lo que viene después. |
