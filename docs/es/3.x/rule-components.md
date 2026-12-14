# Componentes de reglas

[Toda la documentación](README.md)

La página **Componentes de reglas** del panel ordena las etapas de inspección, las activa y desactiva, guarda sus opciones y crea nuevos componentes sin código. Esta página explica de dónde proviene el orden, la comprobación de orden que evalúa cada cambio, cómo se separan los cambios realizados por varias personas, los componentes que creas en el panel y la prueba de ejecución que evalúa una petición frente al pipeline. Para conocer las etapas en sí, consulta [Cómo funciona](how-it-works.md).

## La página

![La página Componentes de reglas: cada etapa de inspección como una tarjeta en el orden en que se ejecuta, con lo que decide, lo que cuesta en una petición, sus opciones, un interruptor y botones para subir y bajar.](../../images/panel-components.png)

La página (`components:view`) enumera cada etapa del pipeline como una tarjeta, en el orden en que se ejecuta: qué decide y qué cuesta en una petición (comprobado en memoria, una consulta a la base de datos, escrituras en contadores o consultas DNS), sus opciones (los ajustes que estaban en la página Configuración, guardados desde la tarjeta con `settings:update`), un interruptor y botones para subir y bajar. Un lector de pantalla anuncia cada movimiento («Request frequency moved to position 3 of 12»). Cada cambio se aplica a partir de la siguiente petición y queda registrado en el [registro de auditoría](admin-panel.md).

Cuatro permisos cubren la página:

| Permiso | Qué permite |
|---|---|
| `components:view` | Ver la página, comprobar un orden y probar una petición. |
| `components:create` | Crear un componente. |
| `components:update` | Modificar un componente, guardar el orden y los interruptores, y devolver el pipeline a la configuración. |
| `components:delete` | Eliminar un componente. |

![La pestaña Acerca de de la página Componentes de reglas: cómo funciona el pipeline de inspección y la comprobación de orden del lado del servidor informando que no hay nada que corregir.](../../images/panel-components-about.png)

La pestaña **Acerca de** de la página explica cómo funciona el orden y muestra lo que la [comprobación de orden](#la-comprobacion-de-orden) encuentra en el orden que se está editando; la pestaña muestra un punto cuando hay errores o advertencias.

## De dónde proviene el orden

`shieldon.stages` sigue siendo el valor predeterminado, y la página almacena únicamente lo que cambias sobre él, en tres ajustes que solo esta página modifica (el endpoint de Configuración los rechaza):

- `pipeline.order`: el orden, guardado solo cuando difiere del predeterminado.
- `pipeline.enabled` y `pipeline.disabled`: las etapas activadas o desactivadas respecto a su valor predeterminado. Una etapa cuyo interruptor nunca tocaste sigue la configuración.

Se combinan con la configuración en cada petición:

- Sin nada guardado, las etapas configuradas se ejecutan en su orden. Las etapas propias de Shieldon que `shieldon.stages` omite también aparecen listadas, desactivadas, después de la etapa integrada que las precede en el orden predeterminado; los componentes creados en el panel se colocan antes del primer filtro, desactivados.
- Un orden guardado se conserva. Una etapa añadida después (una clase añadida a `shieldon.stages` o un nuevo componente) se ubica tras la etapa anterior a ella en el orden predeterminado; una etapa que desapareció se omite y es nombrada por `shieldon:doctor` y por la página hasta que se vuelva a guardar el orden.
- Una etapa en `pipeline.disabled` está desactivada, una en `pipeline.enabled` está activada y cualquier otra está activada cuando `shieldon.stages` la incluye. Así, añadir una clase a `shieldon.stages` o quitarla sigue funcionando después de que la página haya guardado un orden, salvo que esa etapa se haya cambiado desde allí.

Una etapa desactivada nunca se instancia, por lo que su constructor no cuesta nada y sus opciones mal configuradas no pueden romper una petición.

### Volver a la configuración

La página marca cada interruptor cambiado allí («Configurado aquí»). **Volver a la configuración** (`components:update`, auditado; la API es `DELETE /shieldon/api/components/pipeline`) descarta los tres ajustes. Su confirmación indica cuántos componentes creados allí desactiva (un componente está desactivado salvo que se active desde allí), y se evalúa igual que un orden: un restablecimiento que deja las reglas almacenadas desactivadas mientras los bloqueos están activos vuelve a pedir la contraseña.

`php artisan shieldon:pipeline --reset` hace lo mismo desde el servidor: lista las etapas que desactiva y lo que encuentra la comprobación de orden, y pide confirmación; sin terminal (en un script de despliegue) necesita `--force`. También queda registrado en el registro de auditoría. `shieldon:pipeline` por sí solo imprime el orden vigente y qué etapas activó o desactivó la página; lo mismo hacen `shieldon:doctor` y la [página del sistema](admin-panel.md).

## La comprobación de orden

Cada orden se evalúa en el servidor antes de guardarse (y cada cambio en un componente que está activado), y la página muestra lo que encuentra mientras editas. Un orden con un error es rechazado (422, con los hallazgos). Solo se evalúan las etapas que declaran lo que son ([`DescribedStage`](extending.md)).

Algunas reglas se aplican a cualquier etapa, según lo que declara hacer:

| Hallazgo | Tipo | Por qué |
|---|---|---|
| Una etapa que puede permitir se ejecuta debajo de un filtro | error para las etapas propias de Shieldon, advertencia para un componente o una etapa de la aplicación | El visitante al que deja pasar es contado, y puede ser desafiado, primero. Un componente puede hacerlo a propósito (contar a todos y luego dejar pasar una API más allá de la comprobación de cookie). |
| Una etapa que deniega o desafía (que no es un filtro y no puede permitir) se ejecuta debajo de un filtro | advertencia | La petición se cuenta primero, y el filtro puede desafiarla o bloquearla en su lugar. |
| Una consulta DNS que no puede permitir se ejecuta antes que una etapa más barata que deniega | advertencia | La petición que la etapa barata denegaría cuesta una consulta DNS. |
| Todas las etapas están desactivadas | advertencia | Se deja pasar todas las peticiones. |

Otras protegen lo que un administrador espera de las etapas propias de Shieldon, por su identificador:

| Hallazgo | Tipo | Por qué |
|---|---|---|
| Las reglas almacenadas (`rule_list`) se ejecutan debajo de una etapa que bloquea (no un filtro), distinta de la regla de IP y de una etapa que puede permitir (la fila siguiente) | error | Una dirección permitida en la página Reglas aún puede ser bloqueada. |
| Una etapa que puede permitir, distinta de la regla de IP, se ejecuta encima de las reglas almacenadas | error para los rastreadores de confianza, advertencia para un componente o una etapa de la aplicación | Quien entra por ella se salta los bloqueos manuales y temporales. |
| La regla de IP (`ip`) se ejecuta debajo de una etapa que bloquea, distinta de las reglas almacenadas | error | Su lista de permitidos deja de prevalecer. |
| Las reglas almacenadas se ejecutan encima de la regla de IP | advertencia | Un bloqueo prevalece sobre la lista de permitidos por IP. |
| Un componente o etapa de la aplicación que puede permitir se ejecuta encima de la regla de IP | advertencia | Quien entra por ella se salta la lista de denegados por IP. |
| Una etapa que bloquea (no un filtro) y no puede permitir, distinta de la regla de IP, las reglas almacenadas y una etapa que solicita bloqueos, se ejecuta encima de los rastreadores de confianza | advertencia | Un buscador real con el que coincida es bloqueado antes de ser verificado. |
| Una etapa que solicita bloqueos (el honeypot, las sondas de escáneres) se ejecuta encima de una etapa que puede permitir, distinta de la regla de IP y las reglas almacenadas | advertencia | Quien esa etapa dejaría pasar, como un rastreador de confianza, queda bloqueado en su lugar. |
| El límite en línea se ejecuta sin el filtro de frecuencia encima | advertencia | Un bot que descarta su cookie ocupa una plaza en cada petición. |
| Las reglas almacenadas están desactivadas mientras los bloqueos temporales están activos | advertencia | Los bloqueos se almacenan pero nada actúa sobre ellos. |

Por tanto, mantén el [honeypot](honeypot.md) y las [sondas de escáneres](scanner-probes.md) debajo de la regla de IP, las reglas almacenadas y los rastreadores de confianza, tal como están por defecto.

### Cambios que relajan el firewall

Un cambio que introduce un hallazgo que relaja el firewall vuelve a pedir la contraseña como los demás cambios sensibles (423 hasta que se proporciona): desactivar todas las etapas, desactivar las reglas almacenadas mientras los bloqueos temporales están activos, o colocar un componente o etapa de la aplicación que puede permitir por encima de las reglas almacenadas o de la regla de IP (quien entra por ella, mediante una cabecera o un agente de usuario que cualquiera puede enviar, se salta los bloqueos o la lista de denegados por IP). Esto aplica al guardar un orden, al modificar un componente que está activado (un denegar cambiado a permitir) y al restablecer. Es la [ventana de confirmación](panel-accounts.md) habitual: durante los 15 minutos siguientes a introducir la contraseña no se solicita de nuevo, y la tarjeta de hallazgos sigue indicando qué relaja el cambio.

## Guardar al mismo tiempo

Los cambios en el orden y en los componentes se realizan de uno en uno bajo un bloqueo de caché (`settings.cache_store`), y cada uno se evalúa contra el estado dentro del bloqueo, de modo que dos personas guardando a la vez no puedan almacenar juntas lo que ninguna comprobación habría permitido por separado; quien espera demasiado recibe un 409 y lo intenta de nuevo. El bloqueo es tan fiable como el almacén: uno sin bloqueos, o el controlador `null` o `array`, no bloquea nada entre dos peticiones, y `file` o `apc` bloquean solo en un servidor (`shieldon:doctor` avisa de ello en cuanto hay componentes en uso).

La página también envía de vuelta la versión del pipeline que cargó (`version` en `GET /shieldon/api/components`, un hash de los tres ajustes y los componentes almacenados) con cada guardado, restablecimiento o cambio a un componente: si otra persona modificó el pipeline mientras tanto, el servidor responde 409, la página lo recarga, conserva tu edición adaptada a él y vuelves a guardar. Un script que llame a la API del panel puede omitir `version` y quedarse con la última escritura.

`Shieldon::updateSettings()` y `shieldon:migrate-config` escriben los ajustes directamente, sin comprobación de orden ni bloqueo. `updateSettings()` también acepta las claves `pipeline.*`, por lo que un orden escrito así no se evalúa; `migrate-config` nunca las escribe (indica qué clases añadir a `shieldon.stages`). Deja la gestión del orden a la página y a `shieldon:pipeline`.

## Componentes creados en el panel

Con `components:create`, puedes crear un componente sin código: un nombre, para qué sirve, de una a 20 condiciones y si una petición debe cumplir todas ellas o cualquiera, para luego permitirla, denegarla o desafiarla. Una condición lee la ruta, el método, una cabecera (se envía, es, contiene), el agente de usuario (contiene, es) o la dirección (en un rango IPv4 o IPv6), y puede negarse.

### Cómo se compara una ruta

- La ruta de una petición se lee de dos maneras, ambas decodificadas una vez: tal como la compara el enrutador de Laravel (sin la `/` final y luego decodificada, de modo que una `//` inicial, `.`, `..` y una `/` codificada se mantienen), y resuelta, con estos colapsados. Así, `/%61dmin` y `/admin/` son `/admin` de ambas formas, mientras que `/x/../admin`, `//admin` y `/admin%2F` son otras rutas para el enrutador (una ruta catch-all las responde) y `/admin` una vez resueltas. Otros enrutadores pueden leer una ruta de forma distinta; como una autorización exige ambas lecturas, esto peca de cautela. «Empieza por» nunca considera un segmento vacío como inferior a la ruta, de modo que `/webhooks//x` no está bajo `/webhooks`.
- Un componente que deniega o desafía coincide cuando sus condiciones se cumplen en cualquiera de las dos lecturas, así que `/x/../admin` sigue bloqueado por una denegación sobre `/admin`; uno que permite coincide solo cuando se cumplen en ambas, de modo que `/x/../webhooks` o `/webhooks/../admin` no pueden aprovechar una autorización escrita para `/webhooks`. Una condición de ruta negada sigue la misma regla: una denegación sobre «POST y no `/api`» bloquea `POST /login/../api`.
- La ruta de una condición se escribe resuelta (el formulario rechaza escapes `%`, `//`, `.`, `..` y una `/` final).
- «Es» compara la ruta completa; «empieza por» se detiene en un segmento, de modo que `/webhooks` coincide con `/webhooks` y `/webhooks/github` pero no con `/webhooksevil`; el `*` de un patrón representa cualquier secuencia de caracteres, `/` incluida.
- Un método `GET` también coincide con `HEAD`, que Laravel enruta igual.

No hay expresiones regulares, así que una condición no puede volverse lenta; un patrón admite como máximo 8 `*` y se evalúa en tiempo O(n·m) en el peor caso (longitud de la ruta por longitud del patrón, ambas acotadas).

### Usar un componente

Una petición que un componente bloquea se registra con el motivo `custom_rule` y el nombre del componente. Un componente nuevo comienza desactivado: prueba una petición primero, luego actívalo y guarda el orden.

Los componentes se almacenan en la tabla `shieldon_components` (como máximo 100) y se cachean con los ajustes (`settings.cache_store`, `settings.cache_ttl`); cada servidor compila un componente una vez por versión de la tabla, y solo se leen los componentes activados, de modo que un sitio que no usa ninguno no paga nada por ellos.

Una fila que ya no es válida (editada a mano en la base de datos) aparece en la página con lo que está mal y puede eliminarse allí. Mientras está desactivada nadie la lee; mientras está activada todas las peticiones que pasan por el middleware fallan con un 500, ya que el firewall falla de forma cerrada en lugar de saltarse una regla, hasta que se elimina en la página; `shieldon:doctor` falla en ella hasta entonces.

Los componentes no pueden leer la cadena de consulta ni el cuerpo (un `Visitor` no guarda ninguno de los dos). Para cualquier cosa que una condición no pueda expresar, escribe una [etapa propia](extending.md).

## Probar una petición

La página ejecuta una petición de prueba (dirección, método, ruta, agente de usuario, cabeceras) a través del orden guardado o del que se está editando, e indica qué etapa la decidiría y por qué. Solo se ejecutan las etapas que se comprueban en memoria: se omiten las reglas almacenadas, los rastreadores de confianza, la regla de DNS inverso y los filtros, de modo que una prueba no cuenta, no almacena ni consulta nada.

## Consulta también

- [Cómo funciona](how-it-works.md): las etapas y sus veredictos.
- [Extensión](extending.md): etapas propias, que aparecen en esta página.
- [Limitaciones conocidas](known-limitations.md): la API REST y el servidor MCP aún no leen ni modifican el pipeline.
