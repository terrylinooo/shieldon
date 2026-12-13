<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'API REST de Shieldon',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Las reglas, los registros, los firewalls perimetrales y el registro de auditoría del firewall, para scripts y agentes.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Cada solicitud lleva una clave de API creada en la pantalla Claves de API del panel: `Authorization: Bearer shd_...`. Una clave tiene ámbitos ("recurso:acción") que su propia cuenta tiene, y se vuelve a comprobar en cada solicitud: deja de funcionar cuando se revoca, caduca, se usa desde una dirección fuera de su lista de permitidos o se elimina su cuenta, y pierde un ámbito en cuanto lo pierde su cuenta.

Todos los errores tienen la misma forma: `{"error": {"code", "message"}}`, con `fields` en 422, `permission` en 403 y `retry_after` en 429. Cada clave tiene un límite de solicitudes por minuto (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); si se supera, la respuesta es 429 con `Retry-After`.

Un bloqueo hecho con una clave se rechaza (422; `refusal` indica el motivo) si se trata de una dirección privada o reservada, de las direcciones propias del servidor (`never_block` perimetral), de una dirección permitida o de un rastreador de buscador verificado, y también si se superan los bloqueos por hora de la clave (429, `refusal`: `limit`). Una clave cuyas escrituras requieren la aprobación de una persona solo lee aquí; sus escrituras pasan por el servidor MCP, que las retiene hasta su aprobación.

Todos los cambios hechos con una clave se registran en el registro de auditoría con el nombre de la clave. Las horas se expresan en ISO 8601 y UTC. Los ejemplos usan direcciones reservadas para documentación (RFC 5737, RFC 3849); un bloqueo real hecho con una clave las rechaza por ser reservadas.',
    'The key in use.' => 'La clave en uso.',
    'What the firewall stopped lately.' => 'Lo que el firewall ha detenido últimamente.',
    'Stored allows and bans.' => 'Permisos y bloqueos guardados.',
    'Blocked and challenged requests.' => 'Solicitudes bloqueadas y enviadas a verificación.',
    'The edge firewalls: status, sync and blocklists.' => 'Los firewalls perimetrales: estado, sincronización y listas de bloqueo.',
    'The settings in force (read only; credentials never shown).' => 'La configuración vigente (solo lectura; las credenciales nunca se muestran).',
    'Who changed what.' => 'Quién cambió qué.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Cómo está configurada la instalación y si funciona correctamente (solo lectura; de los secretos solo se indica "definido" o "sin definir").',
    'The key in use: its name, scopes and limits.' => 'La clave en uso: su nombre, sus ámbitos y sus límites.',
    'OK.' => 'Correcto.',
    'This document.' => 'Este documento.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Las cifras del resumen y cómo está configurado el firewall.',
    'The stored rules, newest first; ?ip= for one address.' => 'Las reglas guardadas, de la más reciente a la más antigua; ?ip= para una sola dirección.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Permite o bloquea una dirección, de forma permanente o durante un número de segundos. 409 si ya tiene una regla.',
    'An IPv4 or IPv6 address.' => 'Una dirección IPv4 o IPv6.',
    'For how long; null or left out for good.' => 'Durante cuánto tiempo; null u omitido para que sea permanente.',
    'The rule of one address.' => 'La regla de una dirección.',
    'Store a rule for the address, replacing any it has.' => 'Guarda una regla para la dirección y sustituye la que tuviera.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Levanta un bloqueo o retira un permiso. Al levantar un bloqueo, los contadores de los filtros de la dirección vuelven a cero, salvo que reset_counters sea 0.',
    'Removed.' => 'Eliminada.',
    'The log of blocked and challenged requests, newest first.' => 'El registro de solicitudes bloqueadas y enviadas a verificación, de la más reciente a la más antigua.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Cómo están configurados los firewalls perimetrales y qué hizo la última sincronización de cada uno. Nunca incluye credenciales.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Pone en cola ahora una sincronización de los firewalls perimetrales. 422 si no hay ninguno activado.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Lee la lista del proveedor con la configuración guardada, sin cambiar nada. Un fallo se indica con "ok": false y un mensaje seguro.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Lo que el proveedor tiene tras su última sincronización, o los bloqueos pendientes o excluidos de él.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Bloquea una dirección de forma permanente; la siguiente sincronización la envía a todos los proveedores. 409 si ya tiene una regla.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Quita direcciones de los firewalls perimetrales: levanta sus bloqueos, o mantiene los bloqueos y añade las direcciones a never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'La configuración vigente, cada ajuste con su valor, su valor predeterminado y si está guardado.',
    'The audit log, newest first.' => 'El registro de auditoría, de la entrada más reciente a la más antigua.',
    'Part of the name an entry was recorded under, in any case.' => 'Parte del nombre con el que se registró una entrada, sin distinguir mayúsculas de minúsculas.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Cómo está configurada la instalación (versiones, entorno, los interruptores de config/shieldon.php con la variable de entorno que define cada uno, configuración y rutas en caché) y las comprobaciones de shieldon:doctor sin llamadas de red. Las credenciales, APP_KEY, los tokens y las URL de webhook solo aparecen como true (definido) o false (sin definir).',
    'An API key: "shd_" followed by its id and secret.' => 'Una clave de API: "shd_" seguido de su id y su secreto.',
    'ISO 8601, inclusive.' => 'ISO 8601, inclusive.',
    'ISO 8601, exclusive.' => 'ISO 8601, exclusive.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'No hay clave, o la clave es desconocida, está revocada o caducada, se usa desde una dirección que no permite o su cuenta ya no existe.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'La clave no tiene el permiso (error.permission), o no lo tiene su cuenta. Una clave cuyas escrituras requieren la aprobación de una persona solo lee aquí: una escritura que retiene responde con error.approval_required true; hágala a través del servidor MCP o con una clave sin aprobación.',
    'Not found.' => 'No encontrado.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'La dirección ya tiene una regla. En /edge/blocklist, el mensaje termina en cambio con "; change it on the Rules page.".',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Se rechazan los datos enviados; error.fields contiene los mensajes por campo y error.refusal, el motivo por el que no se puede hacer un bloqueo con una clave.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Se ha superado el límite de solicitudes de la clave o sus bloqueos por hora (error.refusal "limit"), o hay demasiadas claves rechazadas desde esta dirección; consulte Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'La clave tiene el permiso, pero sus escrituras requieren la aprobación de una persona: en la API REST solo lee.',
    'Why a hard limit refused a ban.' => 'Por qué un límite estricto rechazó un bloqueo.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Qué es la fila (mcp, rest_api, debug...), o el nombre de la variable de entorno en "variables".',
    'For kind "secret", only whether it is set.' => 'Para el tipo "secret", solo si está definido.',
    'The config key, such as shieldon.mcp.enabled.' => 'La clave de configuración, por ejemplo shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'La variable de entorno de la que lo lee config/shieldon.php.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'La página del panel en la que se puede cambiar: las opciones de una etapa se cambian en su tarjeta de la página Componentes de reglas.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'La etapa de inspección a la que pertenece la opción (ip, frequency...), que se muestra en la tarjeta de esa etapa en la página Componentes de reglas; null para las demás.',
    'A value stored from the panel is in force over the configuration.' => 'Un valor guardado desde el panel prevalece sobre la configuración.',
    'The command that changes it.' => 'El comando que lo cambia.',
    'Empty: it continues the check before it.' => 'Vacío: continúa la comprobación anterior.',
    'The configuration file the variables were read from.' => 'El archivo de configuración del que se leyeron las variables.',
    'The public id, after "shd_".' => 'El id público, después de "shd_".',
    'What the key was given.' => 'Lo que se concedió a la clave.',
    'What it may do now: its scopes its account still holds.' => 'Lo que puede hacer ahora: los ámbitos que su cuenta todavía tiene.',
    'Requests a minute.' => 'Solicitudes por minuto.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Sus escrituras requieren la aprobación de una persona: en esta API solo lee.',
    'The most bans it may make in an hour.' => 'El máximo de bloqueos que puede hacer en una hora.',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon es el firewall de aplicaciones web de este sitio. Use estas herramientas para ver qué
bloquea y por qué y, si la clave lo permite, para bloquear o desbloquear una dirección o enviar
los bloqueos a los firewalls perimetrales.

- Consulte primero: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Todas las herramientas de escritura (ban_ip, unban_ip, sync_edge) aceptan "dry_run": true para
  mostrar lo que harían sin hacerlo. Úselo antes de una llamada real e incluya una "note" con el motivo.
- Algunas claves requieren la aprobación de una persona para cada escritura: la respuesta es
  entonces "pending" y no ocurre nada hasta que alguien la aprueba en el panel. No vuelva a pedirlo.
- Algunas direcciones nunca se pueden bloquear con una clave: los rangos privados y reservados,
  las direcciones propias del servidor, las direcciones permitidas y los rastreadores de buscadores
  verificados. Cada clave tiene además un límite de bloqueos por hora. El rechazo indica cuál se
  aplica; no intente sortearlo.',
    'Get the dashboard' => 'Obtener el resumen',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Cuánto ha bloqueado el firewall en el último día y en los últimos días, las reglas que contiene y cómo está configurado (su interruptor, etapas, CAPTCHA, duración del bloqueo). Requiere dashboard:view.',
    'Search the firewall log' => 'Buscar en el registro del firewall',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Lo que el firewall hizo con los visitantes, de lo más reciente a lo más antiguo: la dirección, la acción (deny, challenge, queue), el motivo, la solicitud y cuándo, con filtros y paginación. Requiere logs:view.',
    'Only this IP address.' => 'Solo esta dirección IP.',
    'Only this action.' => 'Solo esta acción.',
    'Only this reason.' => 'Solo este motivo.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Desde esta hora ISO 8601, por ejemplo 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Antes de esta hora ISO 8601.',
    'The page, from 1.' => 'La página, empezando por 1.',
    'Entries a page, 25 by default.' => 'Entradas por página; 25 de forma predeterminada.',
    'List the rules' => 'Listar las reglas',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Las reglas guardadas, de la más reciente a la más antigua: permisos, bloqueos y bloqueos temporales del firewall, cada una con su motivo, su caducidad y su situación en los firewalls perimetrales. Requiere rules:view.',
    'Only the rule of this IP address.' => 'Solo la regla de esta dirección IP.',
    'Only rules of this type.' => 'Solo las reglas de este tipo.',
    'Rules a page, 25 by default.' => 'Reglas por página; 25 de forma predeterminada.',
    'Check an IP address' => 'Comprobar una dirección IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'La situación de una dirección IP: permitida, bloqueada, bloqueada temporalmente por el firewall o sin regla; y si una clave puede bloquearla (nunca pueden bloquearse los rangos privados y reservados, las direcciones propias del servidor, las direcciones permitidas ni los rastreadores verificados). Requiere rules:view.',
    'The IPv4 or IPv6 address.' => 'La dirección IPv4 o IPv6.',
    'Explain why an IP address is blocked' => 'Explicar por qué está bloqueada una dirección IP',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Por qué se bloqueó una dirección IP: su regla (un bloqueo hecho por una persona, o el bloqueo temporal del propio firewall y el filtro que lo aplicó), desde cuándo y hasta cuándo, y sus entradas de registro más recientes, resumido en una frase. Requiere rules:view y logs:view.',
    'Get the edge firewalls\' status' => 'Obtener el estado de los firewalls perimetrales',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Los firewalls perimetrales (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) a los que se envían los bloqueos permanentes: cuáles están activados, si solo simulan (dry run), los problemas de su configuración y lo que la última sincronización de cada uno añadió, quitó y excluyó. Nunca incluye credenciales. Requiere edge:view.',
    'Ban an IP address' => 'Bloquear una dirección IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Bloquea una dirección IP: se rechazan todas sus solicitudes, durante "seconds" o de forma permanente, y el bloqueo se envía a los firewalls perimetrales. Solo para una dirección que aún no tenga regla. Nunca un rango privado o reservado, las direcciones propias del servidor, una dirección permitida ni un rastreador verificado, y solo un número limitado de bloqueos por hora y clave. Pruébelo antes con dry_run. Con una clave cuyas escrituras requieren aprobación, espera a que una persona lo apruebe. Requiere rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Cuánto dura el bloqueo; omítalo para que sea permanente.',
    'Why: shown to the person who approves it.' => 'Motivo: se muestra a la persona que lo aprueba.',
    'Only say what would happen.' => 'Solo indicar lo que ocurriría.',
    'Lift the ban of an IP address' => 'Levantar el bloqueo de una dirección IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Levanta el bloqueo de una dirección IP, tanto si lo hizo una persona como si es del propio firewall, y pone a cero sus contadores de filtros salvo que reset_counters sea false. Pruébelo antes con dry_run. Con una clave cuyas escrituras requieren aprobación, espera a que una persona lo apruebe. Requiere rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Pone a cero los contadores de los filtros para ella (valor predeterminado), para que no se le vuelva a pedir un CAPTCHA de inmediato.',
    'Sync the edge firewalls' => 'Sincronizar los firewalls perimetrales',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Pone en cola ahora una sincronización de los bloqueos permanentes con los firewalls perimetrales, como el botón Sincronizar del panel, salvo que ya haya una en cola. Pruébelo antes con dry_run. Con una clave cuyas escrituras requieren aprobación, espera a que una persona lo apruebe. Requiere edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Dónde se guarda cada tipo de datos (contadores, reglas, registros, configuración): su almacén o conexión, controlador y tabla, o la clase que la aplicación vinculó en su lugar, y si todos los servidores ven los mismos datos.',
    'The firewall is switched on (shieldon.enabled).' => 'El firewall está activado (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Las etapas de inspección activadas, en el orden en que se ejecutan: una etapa por su nombre de clase, un componente creado en el panel como component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Cuánto tiempo queda bloqueado un visitante al que se pidió un CAPTCHA; null cuando la verificación dura solo lo que el intervalo que la activó.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Los intentos repetidos durante un bloqueo convierten un bloqueo temporal en permanente.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Las solicitudes bloqueadas y enviadas a verificación se registran (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Los proveedores activados (edge.drivers).',
    'A sync only logs what it would change.' => 'Una sincronización solo registra lo que cambiaría.',
    'The most bans pushed, the most recent first.' => 'El máximo de bloqueos enviados, primero los más recientes.',
    'Why a provider cannot be used, by its name.' => 'Por qué no se puede usar un proveedor, por su nombre.',
    'The last sync of each provider; null when they cannot be read.' => 'La última sincronización de cada proveedor; null cuando no se pueden leer.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'El preajuste de proxy de confianza (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Entradas en el proveedor, bloqueos pendientes y excluidos, y entradas que la siguiente sincronización quitará.',
    'Bans past max_entries, which are not pushed.' => 'Bloqueos por encima de max_entries, que no se envían.',
    'A sync is queued and has not started.' => 'Hay una sincronización en cola que todavía no ha empezado.',
    'Bans left out, by why.' => 'Bloqueos excluidos, por motivo.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Entradas que tiene el proveedor tras la sincronización; null cuando no se pudo leer su lista.',
    'Why the sync failed; null when it succeeded.' => 'Por qué falló la sincronización; null cuando tuvo éxito.',
    'The provider\'s last sync; null before the first.' => 'La última sincronización del proveedor; null antes de la primera.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Con keep_ban false: las direcciones cuyos bloqueos se levantaron.',
    'With keep_ban false: the addresses that had no ban.' => 'Con keep_ban false: las direcciones que no tenían bloqueo.',
    'With keep_ban true: the addresses added to never_block.' => 'Con keep_ban true: las direcciones añadidas a never_block.',
    'With keep_ban true: never_block as it is now.' => 'Con keep_ban true: never_block tal como queda ahora.',
    'Active rules by type.' => 'Reglas activas por tipo.',
    'Logged requests of the last 24 hours by action.' => 'Solicitudes registradas en las últimas 24 horas, por acción.',
    'Logged requests of the last "days" days by action.' => 'Solicitudes registradas en los últimos "days" días, por acción.',
    'Until it expires; null when it never does.' => 'Hasta cuándo dura; null si no caduca nunca.',
    'Requests the address kept sending while banned.' => 'Solicitudes que la dirección siguió enviando mientras estaba bloqueada.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'La situación de la regla en los firewalls perimetrales; null para una regla que nunca se ha enviado. Solo en la lista.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'En todos los proveedores, en algunos, excluida de todos o aún sin enviar.',
    'Why it is kept off a provider.' => 'Por qué está excluida de un proveedor.',
    'Where it stands with each provider, by its name.' => 'Su situación en cada proveedor, por su nombre.',
    'The entry as the provider holds it.' => 'La entrada tal como la tiene el proveedor.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'En el proveedor y se mantiene en la siguiente sincronización, en el proveedor y esta la quitará, la añadirá esta, o excluida.',
    'Why it is kept off or taken off.' => 'Por qué está excluida o se quitará.',
    'The ban it stands for; null when there is none.' => 'El bloqueo al que corresponde; null si no hay ninguno.',
    'The values it takes, when it takes only some.' => 'Los valores que admite, cuando solo admite algunos.',
    'Values it is likely to take; others are accepted.' => 'Valores probables; se aceptan otros.',
    'The value in force.' => 'El valor vigente.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'El valor que le da config/shieldon.php, que se recupera al descartar el valor guardado.',
    'The provider\'s list was read.' => 'Se leyó la lista del proveedor.',
    'It could not be read.' => 'No se pudo leer.',
    'With keep_ban false: the bans lifted.' => 'Con keep_ban false: los bloqueos levantados.',
    'With keep_ban true: the addresses kept off the edge.' => 'Con keep_ban true: las direcciones excluidas del perímetro.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Para una credencial, cuyos valor y valor predeterminado siempre son null: si hay una vigente.',
    'For a credential: whether config/shieldon.php gives one.' => 'Para una credencial: si config/shieldon.php define una.',
];
