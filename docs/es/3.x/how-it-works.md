# Cómo funciona

[Toda la documentación](README.md)

Esta página explica qué hace Shieldon con una petición: los términos que utiliza, las capas en las que defiende, el pipeline de inspección por el que pasa cada petición, los veredictos a los que puede llegar, las reglas y filtros que los emiten y los bloqueos resultantes. Las páginas enlazadas desde aquí cubren cada parte en detalle.

## Términos

| Término | Significado |
|---|---|
| Etapa | Un paso del pipeline de inspección: una regla o un filtro. |
| Regla | Una etapa que decide a partir de la apariencia de la petición (su dirección, agente de usuario, cabeceras, ruta). |
| Filtro | Una etapa que decide a partir de cómo se comporta el cliente a lo largo del tiempo (sus contadores). |
| Componente | Una etapa tal como la muestra la página [Componentes de reglas](rule-components.md) del panel; también una etapa creada en esa página sin código. |
| Veredicto | Lo que decide una etapa: permitir (`allow`), denegar (`deny`), desafiar (`challenge`) o poner en cola (`queue`). |
| Bloqueada | Una petición que recibió cualquier veredicto distinto de permitir. Las peticiones bloqueadas se registran. |
| Rastreador de confianza | Un rastreador de buscadores (Google, Bing y otros) verificado mediante DNS. |
| Bloqueo temporal | Un bloqueo que comienza cuando una etapa (normalmente un filtro) desafía a un visitante; termina al cabo de un tiempo o cuando el visitante resuelve el CAPTCHA. |
| Bloqueo permanente | Un bloqueo que nunca termina por sí solo y que un CAPTCHA no puede levantar: un bloqueo escalado, un bloqueo manual sin caducidad o un bloqueo solicitado por una etapa sin caducidad. Estos, junto con los bloqueos manuales con caducidad, se envían a los [firewalls perimetrales](edge-firewalls.md). |
| Bloqueo manual | Un bloqueo creado en el panel, con Artisan, el facade, la API o un agente de IA, con o sin caducidad. Un CAPTCHA no puede levantarlo. |
| Bloqueo solicitado por una etapa | Un bloqueo que una etapa pide al denegar, como el del honeypot: durante un día por defecto, o sin caducidad. |

## Capas

![Capas de Shieldon: las peticiones pasan por la lista de bloqueo perimetral (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) que descarta a los clientes bloqueados, luego por una capa opcional de servidor con fail2ban, y después por el middleware de firewall y el pipeline de inspección de tu aplicación PHP que devuelve allow, deny 403, challenge CAPTCHA o queue 503; los bloqueos que caducan permanecen en la aplicación mientras que los bloqueos permanentes (por escalado, desactivado por defecto) y los bloqueos manuales se envían al borde y se escriben en un registro para fail2ban.](../../images/layers.svg)

Shieldon defiende por capas. De fuera hacia dentro, una petición se encuentra con:

- **Perimetral (Edge).** Cloudflare, AWS WAF, Google Cloud Armor o Azure WAF, delante del servidor. Los bloqueos permanentes se envían allí, de modo que un cliente bloqueado se descarta antes de consumir recursos del servidor. Detrás de un servicio perimetral, Shieldon lee la dirección real del cliente desde la cabecera de dicho servicio. Consulta [Firewalls perimetrales](edge-firewalls.md).
- **Servidor** (opcional). fail2ban, entre el servicio perimetral y la aplicación. Shieldon nunca modifica el firewall propio del servidor, pero unas pocas líneas tuyas pueden escribir cada bloqueo permanente en un registro que fail2ban lee, para que el firewall del servidor descarte al cliente antes de que se ejecute PHP. Esto es ideal para un único servidor al que los visitantes acceden directamente; detrás de un servicio perimetral, el servidor solo ve la dirección del servicio perimetral. Consulta [fail2ban](fail2ban.md).
- **Aplicación.** Shieldon se ejecuta delante de tu código. Sus reglas deciden según el aspecto de la petición y sus filtros según el comportamiento del cliente; un cliente sospechoso recibe un CAPTCHA y un bloqueo temporal, y uno que insiste puede ser bloqueado de forma definitiva.

## El pipeline de inspección

![Cómo avanza una petición por el pipeline de inspección: las etapas se ejecutan en orden, primero la regla de IP y las reglas almacenadas, luego los rastreadores de confianza, el honeypot, las sondas de escáneres y el resto de reglas, y después los filtros; la primera etapa que devuelve un veredicto decide; allow deja pasar la petición a la aplicación, deny responde 403, challenge muestra un CAPTCHA e inicia un bloqueo temporal, queue responde 503; una petición que ninguna etapa decide queda permitida.](../../images/pipeline.svg)

Cada petición se convierte en un `Visitor` (IP, agente de usuario, cabeceras, sesión, método, ruta). El `Firewall` lo pasa por el pipeline de inspección: las etapas activadas, en orden (`shieldon.stages`, o el orden guardado en la página [Componentes de reglas](rule-components.md) del panel). La primera etapa que devuelve un veredicto decide; un visitante que supera todas las etapas queda permitido.

El orden predeterminado, en `config/shieldon.php`:

| Etapa | Activada por defecto | A partir de qué decide |
|---|---|---|
| `IpRule` | Sí | Las listas de permitidos y denegados por IP en la configuración y los ajustes. |
| `RuleListRule` | Sí | Las autorizaciones y bloqueos almacenados en la base de datos. |
| `TrustedBotRule` | Sí | Rastreadores de confianza: motores de búsqueda, verificados por DNS. |
| `HoneypotRule` | Sí (no hace nada hasta que existe el archivo trampa) | Una petición a una [URL señuelo](honeypot.md). |
| `ProbeRule` | Sí | Una ruta que prueban los [escáneres de vulnerabilidades](scanner-probes.md). |
| `UserAgentRule` | Sí | El agente de usuario. |
| `HeaderRule` | Sí (sus listas empiezan vacías) | Las cabeceras de la petición. |
| `RdnsRule` | No | El nombre DNS inverso del cliente. |
| `FrequencyFilter` | Sí | Cuántas peticiones ha enviado el cliente. |
| `CookieFilter` | No | Si el cliente ejecutó el script de la [cookie de JavaScript](javascript-cookie.md). |
| `RefererFilter` | No | Peticiones sin cabecera `Referer`. |
| `MultiSessionFilter` | No | Sesiones por cliente. |
| `SessionLimitFilter` | No | Visitantes en línea simultáneos. |

Mantén las reglas antes que los filtros: una IP permitida o un rastreador de confianza se salta todas las etapas posteriores a su regla. Una etapa desactivada nunca se instancia, por lo que no tiene ningún coste. Una petición que ninguna etapa decide obtiene `Verdict::undecided()`, que equivale a permitir; consulta [Extensión](extending.md) antes de comparar veredictos en tu propio código.

## Veredictos

| Veredicto | Qué recibe el visitante |
|---|---|
| `allow` | Tu aplicación. |
| `deny` | Una página de rechazo 403. |
| `challenge` | Una página 403 con un [CAPTCHA](captcha.md). Resolverlo levanta el bloqueo temporal del visitante, reinicia sus contadores y lo devuelve a la página que solicitó. |
| `queue` | Una página 503 que indica que el sitio está ocupado (el límite de usuarios en línea). |

Los clientes que esperan JSON reciben `{"message", "action"}` en su lugar, con `retry_after` y una cabecera `Retry-After` cuando el bloqueo tiene fin, o una `position` en la cola. `Retry-After` también se envía con las páginas 403, a propósito: un bloqueo temporal caduca, y es la cabecera que los clientes ya interpretan como «vuelve más tarde». Para un visitante que acaba de disparar un filtro, corresponde a la duración del bloqueo temporal, no a la ventana del filtro.

Los códigos internos de motivo (como `minutely_limit`) nunca se muestran salvo que actives `pages.show_reason`: útil para soporte, pero revela a un scraper qué límite alcanzó. Las páginas en sí son vistas Blade que puedes publicar; consulta [Configuración](configuration.md).

## Reglas

Las **reglas** deciden a partir de la apariencia de la petición:

- `IpRule`: direcciones IPv4 e IPv6 y rangos CIDR. Prevalece la lista de permitidos; `deny_all` deniega a todo el que no esté permitido.
- `RuleListRule`: las autorizaciones y bloqueos almacenados en la base de datos (autorizaciones y bloqueos manuales, bloqueos temporales y los bloqueos solicitados por etapas).
- `TrustedBotRule`: Google, Bing, Yahoo, Yandex, Facebook y Twitter, además de cualquier rastreador que añadas, verificados mediante DNS inverso y directo. Se permite a los rastreadores de confianza; se deniega a los impostores que usan su agente de usuario. Cada resultado se recuerda por dirección, y las direcciones nuevas se verifican dentro de un presupuesto de consultas por cliente y en total (`rules.trusted_bots`), de modo que una avalancha de rastreadores falsos no pueda bloquear a todos los workers realizando consultas DNS.
- `HoneypotRule`: bloquea a un cliente que solicita una URL señuelo; consulta [Honeypot](honeypot.md).
- `ProbeRule`: deniega las rutas que prueban los escáneres de vulnerabilidades, como `/.env` o `/wp-login.php`, y bloquea al cliente que insiste; consulta [Sondas de escáneres](scanner-probes.md).
- `UserAgentRule`: fragmentos de agentes de usuario a denegar (rastreadores de SEO y archivadores por defecto) y, opcionalmente, un agente de usuario vacío.
- `HeaderRule`: valores de cabeceras a denegar y cabeceras que todo navegador envía y que una petición debe incluir.
- `RdnsRule`: deniega nombres de host bajo los dominios que indiques y, opcionalmente, clientes sin nombre de host o cuyo nombre de host no resuelve de vuelta. Realiza una consulta DNS en cada petición (cacheada por dirección) sin presupuesto de consultas, así que actívala solo detrás de algo que limite ese tráfico, como un CDN o un límite de tasa en el proxy.

`config/shieldon.php` documenta las opciones de cada regla bajo `rules`.

## Filtros

Los **filtros** cuentan lo que hace cada cliente y desafían a quien supera un límite:

- `FrequencyFilter`: peticiones por segundo, minuto, hora y día (5, 60, 1.000 y 5.000 por defecto; `null` desactiva un límite).
- `CookieFilter`: una cookie establecida mediante JavaScript; consulta [La cookie de JavaScript](javascript-cookie.md).
- `RefererFilter`: peticiones sin cabecera `Referer`.
- `MultiSessionFilter`: sesiones distintas por cliente. Requiere que el middleware de sesión se ejecute antes que el de Shieldon.
- `SessionLimitFilter`: visitantes en línea a la vez. En lugar de un desafío, el visitante que supera el límite se pone en cola (un 503). Los visitantes se cuentan por sesión, por lo que un bot que descarta su cookie de sesión ocupa una plaza nueva en cada petición: mantén el filtro de frecuencia delante.

Un cliente es una dirección IPv4 o un bloque IPv6 `/64` (`shieldon.ipv6_prefix`). Los contadores se guardan en el almacén de caché de contadores (`shieldon.counters.cache_store`), que todos los workers deben compartir.

## Bloqueos

- **Bloqueos temporales.** Un visitante al que una etapa (normalmente un filtro) desafía queda bloqueado durante `bans.temporary_seconds` (una hora) y ve el CAPTCHA en cada petición hasta que lo resuelve o termina el bloqueo. `null` desactiva esto: en ese caso, el desafío dura solo lo que dure la ventana que se disparó.
- **Escalado** (desactivado por defecto, como en 2.x). Un visitante bloqueado que sigue enviando peticiones en rápida sucesión queda bloqueado de forma permanente: `bans.escalation.attempts` (10) peticiones, cada una como máximo `within` (5) segundos después de la anterior; una pausa mayor que `reset_after` (1.800) segundos reinicia la cuenta. Cuesta una escritura en base de datos por cada petición de un visitante bloqueado. Actívalo con precaución: un bloqueo permanente nunca caduca, y los usuarios reales también pueden dispararlo (alguien recargando la página del desafío, una aplicación SPA que lanza varias peticiones por vista, muchos usuarios detrás de una misma IP compartida, o rastreadores de redes sociales que obtienen un enlace varias veces).
- **Bloqueos manuales** se crean en la página Reglas del panel, con [`shieldon:ban`](artisan.md), el [facade](artisan.md), la [API REST](api.md) o un [agente de IA](mcp.md). Un CAPTCHA no puede levantarlos.
- **Bloqueos solicitados por una etapa.** El [honeypot](honeypot.md) y las [sondas de escáneres](scanner-probes.md) bloquean al cliente por sí mismos, durante un día por defecto; una [etapa propia](extending.md) también puede hacerlo.

Los bloqueos los lee la etapa `RuleListRule`. Sin ella, los bloqueos temporales se siguen guardando pero nada actúa sobre ellos, así que pon también `bans.temporary_seconds` a `null`. Los bloqueos permanentes pueden enviarse a los [firewalls perimetrales](edge-firewalls.md) y a [fail2ban](fail2ban.md).

## Consulta también

- [Componentes de reglas](rule-components.md): reordenar las etapas, activarlas o desactivarlas y crear las tuyas en el panel.
- [Configuración](configuration.md): cada opción de las reglas, filtros y bloqueos.
- [Limitaciones conocidas](known-limitations.md).
