# Bloquear peticiones hechas para otros sitios

[Toda la documentación](README.md)

El [honeypot](honeypot.md) y las [sondas de escáner](scanner-probes.md)
bloquean a un cliente por solicitar una URL que ningún visitante de tu
sitio pide. Esta página explica por qué una petición hecha por un navegador
desde otro sitio se deniega pero no se bloquea por defecto, qué detecta la
opción que también bloquea esas peticiones y cuál es su coste.

## El riesgo

Ambas URL son públicas, así que cualquiera puede incluir una en una página:
un `<img src="https://your-site/.env">` en un foro hace que el navegador de
cada lector la solicite, desde la dirección del lector. Bloquear esas
peticiones permitiría que cualquier página web hiciera bloquear a tus
visitantes.

## Qué envían los navegadores

Los navegadores indican de dónde procede una petición en `Sec-Fetch-Site`:

| Valor | Petición |
|---|---|
| `same-origin` | Desde tus propias páginas. |
| `none` | Una dirección escrita o un marcador. |
| `same-site` | Desde otro origen del mismo sitio (un subdominio hermano). |
| `cross-site` | Desde cualquier otro sitio. |

Por defecto, una petición hecha para otro sitio u origen (`cross-site` o
`same-site`) se deniega y se registra, pero no bloquea a nadie. Cada etapa
tiene una opción para bloquear también esas peticiones:
`honeypot.ban_cross_site` y `probes.ban_cross_site` (*Bloquear peticiones
hechas para otros sitios* en la tarjeta de la etapa de la página
[Componentes de reglas](rule-components.md)), ambas desactivadas por
defecto.

## La opción

- **Desactivada** (por defecto): nadie puede hacer que tus visitantes sean
  bloqueados incrustando la URL. Sin embargo, la cabecera depende de lo que
  declare el cliente, por lo que un escáner que envíe
  `Sec-Fetch-Site: cross-site` en cada petición es denegado cada vez pero
  nunca bloqueado.
- **Activada**: esos escáneres son bloqueados, y también lo es cualquier
  visitante cuyo navegador haya sido inducido por una página a solicitar la
  URL (una imagen, un ping de enlace, una precarga o un enlace seguido), en
  cualquier sitio, mientras esa página siga publicada.

Esta opción solo atrapa a un escáner ingenuo que falsifique `cross-site`.
Uno que envíe lo mismo que una dirección escrita manualmente
(`Sec-Fetch-Site: none` con `Sec-Fetch-Dest: document`) es denegado y
registrado cada vez, pero nunca bloqueado, sin importar cómo esté
configurada la opción: una persona que pega la URL envía las mismas
cabeceras.

## Por qué hay dos opciones

Las opciones están separadas porque el riesgo también lo está. Una ruta de
sonda es conocida por todo el mundo, así que cualquier página puede
incrustar una. Una trampa de honeypot está oculta en tus scripts, y una
página tiene que leer primero tu paquete de código para encontrar una;
activar la opción del honeypot tiene un coste menor. Deja desactivada la
opción de las sondas a menos que esos escáneres te causen más problemas
que ese riesgo.

Un navegador demasiado antiguo para enviar `Sec-Fetch-*` (Safari anterior
a 2023) es bloqueado en cualquier caso, como un escáner.

## Véase también

- [Honeypot](honeypot.md): los otros accesos que el honeypot deniega sin
  bloqueo.
- [Sondas de escáner](scanner-probes.md).
