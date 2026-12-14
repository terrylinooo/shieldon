# Agentes de IA y MCP

[Toda la documentación](README.md)

Shieldon sirve un servidor [MCP](https://modelcontextprotocol.io) (Model Context Protocol) en `{panel.path}/mcp` (`/shieldon/mcp`), de modo que un agente de IA como Claude Code, o cualquier otro cliente MCP, puede ver qué bloquea el firewall y por qué y, cuando se lo permitas, bloquear o desbloquear una dirección o enviar los bloqueos a los firewalls perimetrales. Se autentica con una clave de API, las mismas claves que usa la [API REST](api.md), y no puede hacer más de lo que permitan los ámbitos de esa clave. Esta página cubre cómo activar el servidor, cómo crear una clave para un agente, las herramientas, las aprobaciones, los límites estrictos y cómo conectar un cliente.

## Activación

El servidor se basa en el paquete oficial [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`), que Shieldon sugiere pero no exige:

```bash
composer require laravel/mcp
```

Con el paquete instalado, el punto de enlace está disponible; sin él, o con `SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), no existe ruta `/mcp` alguna. Ejecuta `php artisan migrate` después de actualizar Shieldon: las solicitudes pendientes de aprobación se guardan en `shieldon_approvals` y las claves ganan dos columnas.

La ruta se decide cuando se registran las rutas. Si la aplicación las guarda en caché (`php artisan route:cache` o `optimize`, como hacen la mayoría de despliegues), vuelve a ejecutarlo después de instalar `laravel/mcp` o cambiar `SHIELDON_MCP_ENABLED`; con configuración en caché, ejecuta primero `php artisan config:clear` (o `config:cache`) tras modificar `.env`. La página de Claves de API y la página del sistema del panel informan sobre el punto de enlace a partir de las rutas en caché, por lo que nunca lo dan por listo sin ruta («ausente en las rutas en caché»).

Al igual que la API REST, el punto de enlace es sin estado: sin sesión, cookie ni token CSRF, una clave en cada petición (`Authorization: Bearer shd_...`), el límite de peticiones por minuto de la clave y nada en modo gate, donde las claves no existen. `shieldon.mcp.middleware` se ejecuta antes de comprobar la clave.

## En el panel

La página **Claves de API** del panel tiene una tarjeta **Conectar un agente de IA (MCP)** (el botón en la parte superior de la página salta a ella). Muestra:

- la URL del punto de enlace de esta instalación, construida a partir de la dirección con la que se accede al panel y `shieldon.panel.path` (y `shieldon.panel.domain`);
- si el servidor está listo, desactivado con `SHIELDON_MCP_ENABLED=false`, esperando `laravel/mcp` (con la línea `composer require` a ejecutar) o ausente en las rutas en caché;
- la clave recomendada (más abajo), las herramientas con los ámbitos que necesita cada una, y el comando de Claude Code junto a un bloque `mcpServers` para copiar, con `shd_YOUR_KEY` en lugar de la clave.

Justo después de crear una clave, se muestran el mismo comando y bloque con la nueva clave ya rellenada. Es la única vez: Shieldon solo guarda el hash de la clave, así que una vez cerrada la tarjeta no puede volver a mostrarse.

La pestaña **MCP** de la **Documentación de API** del panel (el enlace arriba a la derecha, `api_keys:view`) es la referencia: el punto de enlace y si está disponible, el transporte (Streamable HTTP) y la cabecera de la clave, las configuraciones de clientes, las salvaguardas y límites estrictos, las instrucciones que el servidor entrega a los agentes, y cada herramienta con su título, descripción, parámetros (nombre, tipo, si es obligatorio, descripción), los ámbitos que necesita, si escribe, `dry_run` y aprobación. Se construye a partir de las propias definiciones de herramientas del servidor (`Shieldon\Laravel\Enums\McpTool`, la lista que registra el servidor), así que lista las herramientas y sus parámetros incluso antes de instalar `laravel/mcp`, e indica qué falta. Los parámetros requieren Laravel 12.41 o posterior; la pestaña lo advierte en versiones anteriores de Laravel. La pestaña se muestra en el idioma del panel; lo que lee el agente permanece en inglés.

## Creación de una clave para un agente

Crea la clave en la página de [Claves de API](api.md) del panel, igual que para un script:

1. Nómbrala según el agente y dónde se ejecuta («Claude Code en el portátil de Ada»), para que el registro de auditoría y la página de Aprobaciones digan quién lo pidió.
2. Marca solo los ámbitos que necesiten las herramientas que deseas (abajo). Ver está marcado por defecto, así que una clave nueva solo lee a menos que le des más permisos.
3. Deja marcada **Las escrituras requieren la aprobación de una persona** (valor predeterminado). Los bloqueos, desbloqueos y sincronizaciones del agente esperan entonces en la página de Aprobaciones hasta que alguien los apruebe.
4. Mantén la caducidad corta, añade las direcciones desde las que se usa si son fijas y fija **Bloqueos por hora** por debajo del valor predeterminado si lo deseas.

La configuración recomendada es una clave que lee, más `rules:create` (y `rules:delete` o `edge:sync` si se desea) con la aprobación activada: el agente investiga por su cuenta y propone cambios, y una persona decide. Desmarca la aprobación únicamente para un agente en el que confíes para actuar solo, e incluso entonces siguen rigiendo los límites estrictos descritos abajo.

Una clave cuyas escrituras requieren aprobación solo lee en la API REST: la cola de aprobación pertenece al servidor MCP, así que la misma clave no puede saltársela escribiendo con `curl`. Una escritura que intente allí se rechaza con 403, `error.approval_required: true` y un mensaje que lo indica.

## Herramientas

| Herramienta | Qué hace | Ámbitos |
|---|---|---|
| `get_dashboard` | Qué bloqueó el firewall en el último día y días anteriores, las reglas que mantiene y cómo está configurado | `dashboard:view` |
| `search_logs` | El registro del firewall, lo más reciente primero, filtrado por dirección, acción, motivo y fecha/hora, paginado | `logs:view` |
| `list_rules` | Las autorizaciones y bloqueos almacenados, con caducidad y su estado en el borde | `rules:view` |
| `check_ip` | En qué estado está una dirección y si una clave puede bloquearla | `rules:view` |
| `explain_ip` | Por qué se bloqueó una dirección: su regla (quién o qué filtro, desde cuándo, hasta cuándo) y sus últimas entradas del registro, resumidas en una frase | `rules:view`, `logs:view` |
| `get_edge_status` | Los firewalls perimetrales, sus problemas de configuración y sus últimas sincronizaciones (nunca una credencial) | `edge:view` |
| `ban_ip` | Bloquea una dirección que aún no tenga regla, durante `seconds` o de forma permanente | `rules:create` |
| `unban_ip` | Levanta un bloqueo y reinicia los contadores de los filtros salvo que `reset_counters` sea false | `rules:delete` |
| `sync_edge` | Pone en cola una sincronización inmediata de los bloqueos permanentes hacia los firewalls perimetrales | `edge:sync` |

El servidor solo lista las herramientas que la clave puede usar, y vuelve a comprobar los ámbitos en cada llamada, al tiempo que se reducen si los permisos de la propia cuenta disminuyen. Las herramientas llaman a los propios controladores y Core Actions del panel, de modo que un agente lee lo mismo que muestra el panel y un cambio pasa las mismas comprobaciones.

### Herramientas de escritura

Toda herramienta de escritura acepta:

- `dry_run`: `true` responde lo que haría la llamada (`would`), si esperaría aprobación y, para un bloqueo, cuántos bloqueos le quedan a la clave esta hora, sin modificar nada. No se registra nada por una simulación en seco.
- `note`: por qué, en palabras del agente (500 caracteres como máximo), mostrado a la persona que lo aprueba.

La respuesta es `status: "done"` con lo realizado o, para una clave cuyas escrituras requieren aprobación, `status: "pending"` con el id de la solicitud y su caducidad: aún no ha ocurrido nada y el agente no debe volver a pedirlo.

Un rechazo (un límite estricto, una dirección que ya tiene regla, ningún bloqueo que levantar, ningún firewall perimetral activo) es un error de herramienta con un mensaje sobre el que el agente puede actuar.

## Aprobaciones

![La página de Aprobaciones: solicitudes pendientes de la clave de API de un agente de IA, cada una con el cambio propuesto, la nota del agente, la clave, cuándo y desde dónde se pidió, cuándo caduca y botones para aprobarla o rechazarla.](../../images/panel-approvals.png)

La página de Aprobaciones del panel (`approvals:view`) lista lo que pidieron los agentes: el cambio descrito en palabras, la nota del agente, la clave, cuándo y desde dónde lo solicitó, y cuándo caduca la solicitud. Aprobar una (`approvals:update` y el permiso propio del cambio, para que nadie apruebe lo que no podría hacer por sí mismo) realiza el cambio al instante, registrado a nombre de quien lo aprobó; rechazarla no hace nada. Cada solicitud se decide una sola vez. Los preajustes de Operador y Administrador pueden aprobar; los Lectores pueden ver la lista.

Nadie tiene por qué vigilar la página: cada solicitud se envía a las [rutas de alerta](alerts.md) en cuanto llega, nombrando la clave, el cambio, la dirección y la nota del agente, con un enlace a la página. Es el evento `approval_requested`, activo por defecto; quítalo de `notifications.events` (configuración o página de Ajustes) para detenerlo. Estas alertas no se limitan por frecuencia, ya que cada una espera una decisión. El enlace se genera bajo `app.url`, así que incluye en él cualquier subdirectorio desde el que se sirva la aplicación. Cada solicitud también despacha `Shieldon\Laravel\Events\ApprovalRequested`, para un listener propio. Sin una ruta configurada, no se envía nada y las solicitudes caducan sin ser vistas, así que configura una antes de repartir claves con aprobación activada.

Una clave puede tener hasta 50 solicitudes en espera a la vez (una decidida o caducada libera su puesto), contadas bajo un bloqueo (lock) para que las solicitudes enviadas juntas no puedan superarlo. El bloqueo reside en el almacén de caché de los ajustes, que debe ser uno compartido por todos los servidores: redis o base de datos (archivo solo en un único host; nunca array).

Antes de ejecutarse una solicitud aprobada, vuelve a comprobarse: la clave debe seguir existiendo, no haber caducado y mantener el ámbito, y el cambio debe seguir siendo posible, incluidos los límites estrictos. Si no es así, se marca como fallida, no se hace nada y la página explica por qué. Una solicitud no decidida dentro de `shieldon.mcp.approval_minutes` (1440, un día) caduca. `shieldon:prune` elimina las solicitudes decididas o caducadas hace más de `shieldon.mcp.approval_retention_days` (30) días; el registro de auditoría conserva las decisiones.

## Límites estrictos

Ninguna clave, ámbito ni aprobación supera estos límites, tanto en el servidor MCP como en la API REST. Una clave nunca puede bloquear:

- un rango privado o reservado (RFC 1918, loopback, link-local, documentación y otros rangos de propósito especial, IPv4 e IPv6);
- una dirección en `shieldon.edge.never_block`: las direcciones del propio servidor, sus balanceadores de carga, la oficina;
- una dirección permitida, en la lista de permitidas de los ajustes o como una regla allow;
- un rastreador de confianza, un rastreador de motor de búsqueda o red social verificado por DNS (`TrustedBotRule`), diga lo que diga `edge.skip_trusted_bots`.

Si no pueden leerse esas listas, todo bloqueo realizado con una clave se rechaza hasta que puedan leerse. Y cada clave realiza como máximo `shieldon.api.bans_per_hour` (20) bloqueos por hora, o el número asignado (de 0 a 1000; 0 para ninguno); superado ese número, el bloqueo se rechaza hasta que termine la hora (429 con `Retry-After` en la API REST). Una simulación en seco no cuenta. Con la aprobación activada, cada bloqueo cuenta cuando se solicita, se apruebe, se rechace o caduque después: el límite también controla cuántos bloqueos puede proponer un agente. Las personas que bloquean en el panel no están sujetas a estos límites: ven lo que bloquean.

`check_ip` informa por adelantado a un agente de si una dirección está protegida (`never_banned_by_keys`), para que no tenga que intentarlo.

## Registro de auditoría

Cada cambio realizado a través del servidor MCP se guarda en el [registro de auditoría](admin-panel.md) como uno hecho con la clave (su id público, su nombre y su cuenta): el propio bloqueo, desbloqueo o sincronización, cada solicitud de aprobación (`approvals.request`) y cada bloqueo rechazado por un límite estricto (`rules.ban_refused`). Las decisiones se registran bajo la persona que las tomó (`approvals.approve`, `approvals.reject`, `approvals.approve_failed`), y el cambio que ejecuta una aprobación nombra la solicitud de la que procede.

## Conexión de un cliente

El punto de enlace habla el transporte Streamable HTTP de MCP. Usa HTTPS fuera de tu propia máquina: la clave viaja en una cabecera.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

O en el `.mcp.json` del proyecto, leyendo la clave del entorno para que quede fuera del repositorio:

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Otros clientes.** Cualquier cliente MCP que hable Streamable HTTP y pueda enviar una cabecera funciona igual: la URL de arriba y `Authorization: Bearer shd_...`. Un cliente que solo hable stdio puede conectarse mediante un puente como `mcp-remote` (la cabecera se pasa mediante una variable de entorno, sin espacio tras los dos puntos, ya que algunos clientes dividen los argumentos por espacios):

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Después pregunta, por ejemplo: «¿Por qué fue bloqueada 203.0.113.7 ayer?» o «Revisa qué se bloqueó en la última hora y propón bloqueos para los peores infractores». Con la aprobación activada, los bloqueos aparecen en la página de Aprobaciones para que los apruebes.

## Cómo mantener segura una clave

- Trata la clave como una contraseña: guárdala en una variable de entorno o en un almacén de secretos, nunca en un archivo versionado. El prefijo `shd_` permite a los escáneres de secretos detectar una filtración; revócala en la página de Claves de API y se detendrá al instante.
- Una clave por agente y máquina, de modo que revocar una detenga solo a esa y el registro de auditoría las distinga.
- Un agente lee texto no confiable (rutas en registros, user-agents); con la aprobación activada, un prompt inyectado en un registro solo puede, como mucho, proponer un cambio que luego lee una persona.

## Véase también

- [API REST](api.md): las claves y las mismas acciones por HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog): cómo se construyen el catálogo de herramientas y la documentación de API, para colaboradores.
