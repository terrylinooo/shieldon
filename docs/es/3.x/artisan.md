# Comandos Artisan y la fachada

[Toda la documentación](README.md)

Todo lo que hace el panel también puede hacerse desde el servidor. Esta página enumera los comandos Artisan de Shieldon, la fachada `Shieldon` para tu propio código y los eventos que Shieldon despacha.

## Comandos

| Comando | |
|---|---|
| `shieldon:install [--force]` | Publica la configuración y los archivos del panel; ofrece migrar y crear el primer Propietario. `--force` sobrescribe una configuración publicada anteriormente. |
| `shieldon:admin {task} [username]` | Gestiona las cuentas del panel: `create`, `password`, `delete`, `list`, `reset-2fa`. Consulta [Cuentas del panel](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Comprueba la configuración; `--edge` también solicita a cada proveedor perimetral su lista. La página del sistema del panel ejecuta las mismas comprobaciones. |
| `shieldon:ban {ip} [--seconds=]` | Bloquea una dirección, de forma permanente o temporal. Un CAPTCHA no puede levantarlo. |
| `shieldon:unban {ip} [--keep-counters]` | Levanta un bloqueo y reinicia los contadores de la dirección (`--keep-counters` los conserva, de modo que un cliente que siga por encima de un límite continúa siendo desafiado). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Lista las autorizaciones y bloqueos almacenados, los más recientes primero (`--type`: `allow`, `deny` o `temporary_deny`; 50 por página). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Elimina reglas caducadas, registros antiguos, entradas antiguas del registro de auditoría y solicitudes antiguas de aprobación; prográmalo diariamente. |
| `shieldon:migrate-config {path} [--dry-run]` | Convierte un `config.json` de la versión 2.x en ajustes. Consulta [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Genera el archivo de trampas del honeypot, lista sus trampas (`--json`: las rutas, para una compilación sin Vite) o comprueba que ninguna ruta responda a una. Consulta [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Muestra el orden de inspección vigente y las etapas conmutadas desde la página Componentes de reglas; `--reset` los devuelve a `shieldon.stages`, previa confirmación (`--force` sin terminal). Consulta [Componentes de reglas](rule-components.md). |
| `shieldon:alert-test` | Envía una alerta de prueba a cada ruta e informa sobre cada una. Consulta [Alertas](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Envía los bloqueos permanentes a los firewalls perimetrales; prográmalo. Consulta [Firewalls perimetrales](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Actualiza los rangos publicados del borde para el preajuste de proxy de confianza, en la base de datos que lee cada servidor; prográmalo semanalmente. `--file` lee un archivo descargado del proveedor (las etiquetas de servicio de Azure); `--path` escribe un archivo en un directorio en su lugar, para PHP plano. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` y `shieldon:pipeline --reset` quedan registrados en el [registro de auditoría](admin-panel.md).

## La fachada

Las mismas acciones desde código:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

La fachada también dispone de `unban($ip, resetCounters: false)`, `allow($ip, seconds: ...)` para una autorización que caduca, `revokeAllow($ip)`, `resetCounters($ip)`, `settings()` (los ajustes vigentes), `updateSettings($values, forget: [...])` para devolver claves al valor de la configuración y `prune($logDays)`.

`updateSettings()` escribe los ajustes directamente, sin [comprobación de orden](rule-components.md) para las claves `pipeline.*`; reserva la gestión del orden para el panel y `shieldon:pipeline`.

## Eventos

Cada acción despacha un evento (`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) a través del despachador de eventos de Laravel, de modo que puedes escucharlos como cualquier otro evento. [fail2ban](fail2ban.md) muestra un listener que registra cada bloqueo permanente. Una solicitud de aprobación de un agente despacha `Shieldon\Laravel\Events\ApprovalRequested`.

## Véase también

- [Instalación](installation.md): los comandos a ejecutar y programar.
- [Extensión](extending.md).
