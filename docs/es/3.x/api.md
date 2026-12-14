# API REST

[Toda la documentación](README.md)

Una API REST bajo `{panel.path}/api/v1` (`/shieldon/api/v1`) permite a scripts y agentes leer y modificar lo que hace el panel. Esta página cubre la creación de claves, las llamadas a la API, su paginación y errores, sus límites, el documento OpenAPI y la documentación de API dentro del panel. Los agentes de IA también pueden usar las mismas claves a través del [servidor MCP](mcp.md).

## Qué cubre

La API lee y modifica el panel principal, las reglas, los registros, los firewalls perimetrales (estado, una sincronización, una prueba de conexión, las listas de bloqueo), los ajustes vigentes (solo lectura), el registro de auditoría y el informe de la [página del sistema](admin-panel.md) (`GET /system`, solo lectura, sin las comprobaciones de red). Acepta una clave de API, nunca una sesión: sin cookies, sin token CSRF.

Las cuentas, las claves de API, los ajustes y las credenciales perimetrales solo se modifican en el panel. Allí, cambiar un ajuste requiere `settings:update`; gestionar cuentas, crear una clave, cambiar una credencial perimetral y un cambio en el pipeline que relaje la protección también piden de nuevo la contraseña (o un código) ([modo sudo](panel-accounts.md)). El pipeline y los componentes de reglas todavía no están en la API.

Establece `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) para desactivar la API; con rutas en caché, vuelve a ejecutar `php artisan route:cache`. `shieldon.api.middleware` se ejecuta antes de comprobar la clave. Las claves pertenecen a las cuentas propias del panel, por lo que en modo gate la API y la página de Claves de API no están disponibles.

## Claves

![La página de Claves de API: botones para conectar un agente de IA o crear una clave, la tabla de claves con su cuenta, ámbitos y límites, caducidad y último uso, y la tarjeta del punto de enlace del servidor MCP.](../../images/panel-api-keys.png)

Crea una en la página de Claves de API del panel (`api_keys:create`; vuelve a pedir la contraseña después de 15 minutos). Dale un nombre, una caducidad (90 días salvo que elijas otra, `shieldon.api.key_days`, como máximo `shieldon.api.max_key_days`, 365; solo los Propietarios pueden crear una que nunca caduque), opcionalmente las direcciones o rangos CIDR desde los que puede usarse y su propio límite de peticiones por minuto (como máximo `shieldon.api.max_rate_limit`, 1000), y marca sus ámbitos. Solo puedes marcar permisos que poseas tú mismo, y al inicio solo está marcado ver (`view`), de modo que una clave únicamente lee salvo que le concedas más. Una clave creada para un agente también puede requerir la aprobación de una persona para sus escrituras; consulta [Agentes de IA y MCP](mcp.md).

La clave se muestra una sola vez, con un botón para copiar: `shd_` y el id de la clave, y luego su secreto. Shieldon solo guarda un hash SHA-256 del secreto, de modo que una clave perdida no puede recuperarse; crea otra y revoca la antigua. El prefijo `shd_` permite a los escáneres de secretos detectar una que se haya filtrado (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Una clave nunca hace más que su cuenta: los permisos de la cuenta se leen en cada petición, así que una clave pierde un ámbito en el momento en que su cuenta lo pierde. Una clave que nunca caduca deja de funcionar en cuanto su cuenta deja de ser Propietario. Eliminar una cuenta revoca sus claves con ella. La página lista cada clave con su cuenta, ámbitos (y lo que queda de ellos cuando la cuenta ha perdido alguno), caducidad y último uso (hora y dirección); revocar una (`api_keys:delete`) la detiene al instante.

La creación, la revocación y cada cambio realizado con una clave quedan en el [registro de auditoría](admin-panel.md), bajo el nombre de la clave y el de su cuenta; lo mismo ocurre con una clave rechazada (secreto incorrecto, caducada, desde una dirección no permitida o sin caducidad con una cuenta que ya no es Propietario).

## Llamadas a la API

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Paginación y errores

Los listados aceptan `page` y `per_page` (como máximo 100) y responden `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`. Todo error tiene una única forma, sea cual sea su causa:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Estado | Cuándo |
|---|---|---|
| `unauthenticated` | 401 | Sin clave, o una clave rechazada. |
| `forbidden` | 403 | La clave carece del `permission` que indica la respuesta. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Con una cabecera `Allow` que indica los métodos aceptados por la ruta. |
| `conflict` | 409 | La dirección ya tiene una regla. |
| `invalid` | 422 | Con `fields`. |
| `throttled` | 429 | Con `retry_after`. |
| `server_error` | 500 | Nunca se muestra la excepción. |

## Límites

- Cada clave puede enviar `shieldon.api.rate_limit` (60) peticiones por minuto, salvo que se le haya asignado un límite propio; las respuestas incluyen `X-RateLimit-Limit` y `X-RateLimit-Remaining`.
- Una dirección que envíe 20 claves rechazadas en un minuto queda bloqueada durante el resto de ese minuto.
- Un bloqueo realizado con una clave está sujeto a los [límites estrictos](mcp.md) del servidor MCP: se rechaza con `invalid` y un `refusal` que indica por qué (`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`), o `throttled` con `refusal: "limit"` al superar los bloqueos por hora de la clave (`shieldon.api.bans_per_hour`, 20, salvo que se le haya asignado un límite propio).
- Una clave cuyas escrituras necesiten la aprobación de una persona solo lee aquí: una escritura que intente devuelve `forbidden` con `approval_required: true` (realízala mediante el servidor MCP o usa una clave sin aprobación).

## El documento OpenAPI

El documento OpenAPI 3.1 se sirve en `/shieldon/api/v1/openapi.json` (con una clave) y se guarda en [openapi.json](../../3.x/openapi.json); cada operación indica su permiso en `x-shieldon-permission`.

## En el panel

![La página de Documentación de API: la pestaña API REST con la URL base de esta instalación, el botón de descarga de OpenAPI, la cabecera de autenticación y los parámetros de paginación.](../../images/panel-api-docs.png)

El enlace **Documentación de API** en la parte superior derecha del panel (para cuentas con `api_keys:view`) abre el mismo documento, consultable dentro del panel: su pestaña **API REST** muestra la URL base de esta instalación y si la API está activa, cómo autenticarse, el formato de error y la paginación, y luego cada punto de enlace por etiqueta con el ámbito que requiere, sus parámetros, cuerpo y respuestas, y un ejemplo de `curl` con `shd_YOUR_KEY` en lugar de una clave, además de un botón **Descargar openapi.json**. Nada allí envía petición alguna. La página se lee en el idioma del panel; el documento descargado permanece en inglés. El panel lo lee desde `GET {panel.path}/api/docs/openapi.json` con su sesión, generado por el mismo `OpenApi::document()` que la copia de la API y la confirmada en el repositorio, con la URL de esta instalación como servidor. La pestaña **MCP** se describe en [Agentes de IA y MCP](mcp.md).

## Véase también

- [Agentes de IA y MCP](mcp.md): las mismas claves, para agentes de IA.
- [Cuentas del panel](panel-accounts.md): los permisos de los que proceden los ámbitos de una clave.
