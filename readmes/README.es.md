<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <strong>Español</strong> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Un firewall de aplicaciones web para PHP, con integración de primer nivel para Laravel.

Shieldon inspecciona cada solicitud antes de que llegue a tu aplicación. Deniega
las direcciones y rastreadores que no deseas, verifica los motores de búsqueda
mediante DNS, cuenta qué tan rápido y de qué forma anómala navega cada cliente,
y muestra un CAPTCHA a aquellos que parecen scripts. Un visitante que lo resuelve
continúa navegando; un script que insiste puede quedar bloqueado de forma
permanente. Un panel de administración muestra qué se bloqueó y te permite
modificar las reglas y los límites sin necesidad de desplegar de nuevo.

La lógica de decisión está escrita en PHP puro (`Shieldon\Core`) sin
dependencias de framework, por lo que también funciona en WordPress o en
cualquier aplicación PHP. Laravel obtiene middleware, configuración, migraciones,
comandos Artisan, eventos, notificaciones, registro en cola y el panel de
administración (`Shieldon\Laravel`).

![El panel principal de administración de Shieldon: solicitudes denegadas, desafiadas y puestas en cola en los últimos 7 días, solicitudes bloqueadas por día, las reglas activas y la configuración.](../docs/images/panel-dashboard.png)

## Cómo defiende

![Capas de Shieldon: las solicitudes pasan por la lista de bloqueo perimetral (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) que descarta a los clientes bloqueados, luego por una capa opcional de servidor con fail2ban y después por el middleware de firewall y la tubería de inspección de tu aplicación PHP, devolviendo permitir, denegar 403, desafío CAPTCHA o cola 503; los bloqueos que caducan permanecen en la aplicación mientras que los bloqueos permanentes (por escalado, desactivado por defecto) y los bloqueos manuales se envían al borde y se escriben en un registro para fail2ban.](../docs/images/layers.svg)

Cada solicitud atraviesa una tubería de etapas dentro de tu aplicación. Las
reglas deciden según el aspecto de la solicitud y los filtros según el
comportamiento del cliente. Un cliente sospechoso recibe un CAPTCHA y un
bloqueo temporal; uno que insiste es bloqueado de forma permanente y los
bloqueos permanentes se envían a tu firewall perimetral, de modo que el cliente
es descartado antes de alcanzar el servidor. En un único servidor sin capa
perimetral delante, [fail2ban](https://terrylinooo.github.io/shieldon/es/3.x/fail2ban.html) puede descartarlos
directamente en el firewall del propio servidor. Consulta
[Cómo funciona](https://terrylinooo.github.io/shieldon/es/3.x/how-it-works.html).

## Características

- **[Reglas](https://terrylinooo.github.io/shieldon/es/3.x/how-it-works.html)**: listas de IP permitidas y
  denegadas, bloqueos almacenados, agentes de usuario, cabeceras y DNS inverso.
- **[Rastreadores de confianza](https://terrylinooo.github.io/shieldon/es/3.x/how-it-works.html)**: Google, Bing
  y otros verificados por DNS; los impostores son denegados.
- **[Filtros de comportamiento](https://terrylinooo.github.io/shieldon/es/3.x/how-it-works.html)**: tasas de
  solicitudes, una cookie de JavaScript, el referer, sesiones por cliente y
  visitantes en línea.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/es/3.x/captcha.html)**: una imagen, prueba de trabajo o un
  rompecabezas deslizante sin terceros, o bien reCAPTCHA y Turnstile.
- **[Honeypot](https://terrylinooo.github.io/shieldon/es/3.x/honeypot.html)**: URL señuelo ocultas en tu
  JavaScript bloquean a los escáneres que las solicitan.
- **[Sondeos de escáneres](https://terrylinooo.github.io/shieldon/es/3.x/scanner-probes.html)**: se deniegan
  `/.env`, `/wp-login.php` y las demás rutas que prueban los escáneres, y si un
  escáner sigue intentándolo, queda bloqueado.
- **[Componentes de reglas](https://terrylinooo.github.io/shieldon/es/3.x/rule-components.html)**: reordena y
  activa o desactiva las etapas, y crea tus propias reglas desde el panel.
- **[Firewalls perimetrales](https://terrylinooo.github.io/shieldon/es/3.x/edge-firewalls.html)**: bloqueos
  permanentes enviados a Cloudflare, AWS WAF, Google Cloud Armor o Azure WAF.
- **[Alertas](https://terrylinooo.github.io/shieldon/es/3.x/alerts.html)**: correo electrónico, Slack, Discord y
  Telegram, con protección contra inundaciones.
- **[Panel de administración](https://terrylinooo.github.io/shieldon/es/3.x/admin-panel.html)**: panel principal,
  reglas, registros, ajustes, registro de auditoría y comprobación de estado,
  con [cuentas, roles y autenticación en dos factores](https://terrylinooo.github.io/shieldon/es/3.x/panel-accounts.html).
- **[API REST](https://terrylinooo.github.io/shieldon/es/3.x/api.html)** y **[servidor MCP](https://terrylinooo.github.io/shieldon/es/3.x/mcp.html)**:
  los scripts y agentes de IA trabajan con claves de API, con aprobaciones y
  límites estrictos para agentes.
- **[Varios servidores](https://terrylinooo.github.io/shieldon/es/3.x/several-servers.html)**: almacenes
  compartidos, una sola sincronización programada, sin estado por servidor.
- **[Sin Laravel](https://terrylinooo.github.io/shieldon/es/3.x/without-laravel.html)**: el mismo firewall en
  PHP puro o WordPress.

## Requisitos

- PHP 8.2 o superior.
- Laravel 12 o 13 para la integración con Laravel (Laravel 13 requiere PHP 8.3).
- Una base de datos (MySQL, MariaDB, PostgreSQL o SQLite) y un almacén de caché
  que compartan todos los workers para los contadores (Redis, Memcached o la
  base de datos; el almacén de archivos en un único servidor).
- La extensión GD para el CAPTCHA de imagen predeterminado.

[Instalación](https://terrylinooo.github.io/shieldon/es/3.x/installation.html) contiene todos los detalles.

## Inicio rápido

Instala el paquete, publica sus archivos y crea sus tablas:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Ejecuta la migración antes de activar el middleware: el firewall lee sus tablas
en cada solicitud y falla de forma segura (fail-closed) si no existen. Luego
protege todo el sitio añadiendo el middleware al grupo `web` en
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Detrás de un CDN o un balanceador de carga, indícaselo primero a Shieldon
(`SHIELDON_TRUSTED_PROXY_PRESET` para una capa perimetral como Cloudflare, o
`TrustProxies` de Laravel para un balanceador de carga), o de lo contrario todos
los visitantes parecerán tener la dirección del proxy y el propio proxy acabará
bloqueado; consulta [Instalación](https://terrylinooo.github.io/shieldon/es/3.x/installation.html).

Ejecuta un worker de colas, ya que las solicitudes bloqueadas se registran
mediante trabajos en cola:

```bash
php artisan queue:work
```

y programa la limpieza en `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Crea la primera cuenta del panel de administración, comprueba la configuración
e inicia sesión en `/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[Instalación](https://terrylinooo.github.io/shieldon/es/3.x/installation.html) cubre cada paso en detalle.

## Documentación

El [índice de documentación](https://terrylinooo.github.io/shieldon/es/3.x/) describe cada documento y
enumera los documentos de diseño para colaboradores.

- **Primeros pasos:** [Instalación](https://terrylinooo.github.io/shieldon/es/3.x/installation.html),
  [Cómo funciona](https://terrylinooo.github.io/shieldon/es/3.x/how-it-works.html),
  [Configuración](https://terrylinooo.github.io/shieldon/es/3.x/configuration.html).
- **Protección:** [Componentes de reglas](https://terrylinooo.github.io/shieldon/es/3.x/rule-components.html),
  [Honeypot](https://terrylinooo.github.io/shieldon/es/3.x/honeypot.html),
  [Sondeos de escáneres](https://terrylinooo.github.io/shieldon/es/3.x/scanner-probes.html),
  [Bloquear solicitudes destinadas a otros sitios](https://terrylinooo.github.io/shieldon/es/3.x/cross-site-bans.html),
  [La cookie de JavaScript](https://terrylinooo.github.io/shieldon/es/3.x/javascript-cookie.html),
  [Controladores CAPTCHA](https://terrylinooo.github.io/shieldon/es/3.x/captcha.html).
- **Operaciones:** [Alertas](https://terrylinooo.github.io/shieldon/es/3.x/alerts.html),
  [Firewalls perimetrales](https://terrylinooo.github.io/shieldon/es/3.x/edge-firewalls.html),
  [Bloqueo en el servidor con fail2ban](https://terrylinooo.github.io/shieldon/es/3.x/fail2ban.html),
  [Ejecución en varios servidores](https://terrylinooo.github.io/shieldon/es/3.x/several-servers.html),
  [Limitaciones conocidas](https://terrylinooo.github.io/shieldon/es/3.x/known-limitations.html).
- **El panel de administración y la automatización:** [Panel de administración](https://terrylinooo.github.io/shieldon/es/3.x/admin-panel.html),
  [Cuentas del panel](https://terrylinooo.github.io/shieldon/es/3.x/panel-accounts.html),
  [API REST](https://terrylinooo.github.io/shieldon/es/3.x/api.html), [Agentes de IA y MCP](https://terrylinooo.github.io/shieldon/es/3.x/mcp.html),
  [Comandos Artisan y el facade](https://terrylinooo.github.io/shieldon/es/3.x/artisan.html).
- **Más allá de Laravel:** [Extensión](https://terrylinooo.github.io/shieldon/es/3.x/extending.html),
  [Sin Laravel](https://terrylinooo.github.io/shieldon/es/3.x/without-laravel.html).

## Actualización desde 2.x

La versión 3.0 es una reescritura completa. [UPGRADE.md](../UPGRADE.md) detalla
qué ha cambiado y cómo migrar una instalación 2.x, empezando por
`php artisan shieldon:migrate-config`. [CHANGELOG.md](../CHANGELOG.md) enumera
los cambios por versión.

## También disponible para

El núcleo de Shieldon también está portado a otros tres lenguajes, cada uno con su propio paquete, un middleware genérico y documentación:

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [documentación](https://terrylinooo.github.io/shieldon.py/es/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [documentación](https://terrylinooo.github.io/shieldon.js/es/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [documentación](https://terrylinooo.github.io/shieldon.go/es/) (net/http)

## Autor

Creado por **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Español)](https://terryl.in/es/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## Licencia

MIT
