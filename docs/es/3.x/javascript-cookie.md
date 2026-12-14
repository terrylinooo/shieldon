# La cookie de JavaScript

[Toda la documentación](README.md)

`CookieFilter` desafía a los clientes que no ejecutan JavaScript. Esta
página explica cómo activarlo, el script que establece la cookie, qué
peticiones la llevan (AJAX, aplicaciones de una sola página, otros hosts,
clientes de API) y qué no detiene el filtro. Está desactivado por defecto.

## Cómo activarlo

1. Descomenta `Filters\CookieFilter::class` en `stages` dentro de
   `config/shieldon.php` (o actívalo en la página
   [Componentes de reglas](rule-components.md) del panel).
2. Coloca el componente en el `<head>` de la plantilla que usa cada página
   protegida, antes de `@vite` y de tus propios scripts:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Imprime un único script en línea, que establece la cookie durante
   30 días:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

El navegador envía entonces la cookie con cada petición al mismo host,
incluidas las llamadas `fetch` y XHR desde la página, por lo que pasan el
filtro. Toda petición sin ella se contabiliza por cliente:
`filters.cookie.limit` de ellas (5) en `filters.cookie.window` segundos
(una hora) pasan, ya que una primera visita aún no tiene cookie; la
siguiente recibe un desafío y el cliente es bloqueado como cualquier otro
visitante desafiado.

## AJAX y API

Lo que importa es si el cliente ejecutó el script, no si la petición es
AJAX:

| Petición | ¿Tiene la cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire desde una página que imprimió el script | Sí, en el mismo host. |
| Una aplicación de una sola página cuyo HTML no es renderizado por Laravel, en el mismo host | Solo si la aplicación establece la cookie por sí misma (más abajo). |
| Un front-end en otro host (`app.example.com` llamando a `api.example.com`) | No: la cookie se establece solo para el host de la página. |
| curl, aplicaciones móviles, webhooks, otros servidores, clientes de API | No. |

Los clientes sin la cookie reciben un desafío tras `limit` peticiones; uno
que solicite JSON recibe un 403 `{"message", "action": "challenge"}`, que un
cliente de API no puede resolver. Por ello, mantén las rutas para esos
clientes fuera del middleware `shieldon`: añadirlo al grupo `web` ya deja
fuera `routes/api.php`. Las etapas se aplican a cada ruta en la que se
ejecuta el middleware, por lo que el filtro no puede desactivarse solo
para algunas rutas.

## Un front-end no renderizado por Blade

Un front-end que no esté renderizado por Blade establece la misma cookie
antes de su primera petición, con el nombre y el valor de
`filters.cookie.name` y `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Qué no detiene

La cookie no contiene ningún secreto y no puede ser `HttpOnly`, ya que la
escribe JavaScript. Un bot que la establezca manualmente pasará: el filtro
solo descarta los clientes que no ejecutan ningún script, y el filtro de
frecuencia sigue contando a todo el mundo.

Sin Laravel, imprime `$cookieFilter->script($nonce)` en lugar del
componente.

## Véase también

- [Cómo funciona](how-it-works.md): los demás filtros.
- [Controladores de CAPTCHA](captcha.md): lo que ve un cliente desafiado.
