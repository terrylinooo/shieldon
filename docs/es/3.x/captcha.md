# Controladores de CAPTCHA

[Toda la documentación](README.md)

Un visitante desafiado ve una página con un CAPTCHA. Resolverlo levanta su
bloqueo temporal y reinicia los contadores de los filtros, de modo que la
siguiente petición pasa. Esta página compara los controladores, explica
cómo conservan sus tokens los autoalojados y detalla la prueba de trabajo
y el rompecabezas deslizante: qué demuestra cada uno, qué no detiene y
cuál es su coste.

## Elegir un controlador

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) elige lo que debe
resolver un visitante desafiado; la página Configuración del panel puede
cambiarlo en tiempo de ejecución. Después de cambiarlo (en especial a
`slider`, cuyas claves, directorio de caché y vistas comprueba), ejecuta
`php artisan shieldon:doctor` una vez.

| Controlador | Qué hace el visitante | Tercero |
|---|---|---|
| `image` (por defecto) | Escribe los caracteres de una imagen dibujada con GD. | Ninguno. |
| `pow` | Nada: el navegador trabaja un instante y envía el formulario por sí solo. | Ninguno. |
| `slider` | Arrastra una pieza de puzle hasta el hueco de una imagen dibujada con GD (o usa las teclas de flecha). | Ninguno. |
| `recaptcha`, `recaptcha_v3` | Marca la casilla de Google, o nada (v3 evalúa en segundo plano). | Google. |
| `turnstile` | Normalmente nada; Cloudflare decide. | Cloudflare. |

- Los controladores `image` y `slider` necesitan la extensión GD
  (`ext-gd`); sin ella, el primer visitante desafiado obtiene una página de
  error.
- `recaptcha` y `recaptcha_v3` leen `RECAPTCHA_SITE_KEY` y
  `RECAPTCHA_SECRET_KEY`; `turnstile` lee `TURNSTILE_SITE_KEY` y
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 segundos) es el tiempo que
  Shieldon espera su respuesta.
- Con `recaptcha_v3`, un visitante con puntuación inferior a `min_score`
  (0.5) no tiene un rompecabezas alternativo y sigue viendo «la
  comprobación ha fallado» hasta que expira el bloqueo, así que no confíes
  únicamente en él para páginas a las que la gente deba poder acceder.
- Los scripts de los proveedores deben estar permitidos por tu
  Content-Security-Policy; las páginas de Shieldon usan el nonce de
  `Vite::useCspNonce()` cuando existe uno.

Para añadir un controlador propio, consulta
[Ampliación](extending.md).

## La ruta del desafío

El formulario envía un POST a `captcha.route.path` (`shieldon/challenge`) y
devuelve al visitante a la página que había solicitado. La ruta se ejecuta
fuera del grupo de middleware `web`: no necesita sesión ni token CSRF, y
el middleware que establece el idioma a partir de la sesión o del usuario
no se ejecuta en ella, por lo que una página mostrada tras una respuesta
incorrecta aparece en el idioma por defecto de la aplicación.

`captcha.route.middleware` (`throttle:10,1`, 10 por minuto) evita que los
clientes inunden a los proveedores con peticiones de verificación a través
de esta ruta, y es lo que frena a un resolvedor automatizado.

## Tokens autoalojados

Los tres controladores autoalojados no mantienen sesión: el formulario
lleva un token vinculado a la IP del visitante, válido para un único
intento y gastado en el almacén de contadores. Se firma con
`SHIELDON_CAPTCHA_SECRET` cuando está definido; de lo contrario, con una
clave derivada de `APP_KEY`. En varios servidores, cada uno necesita la
misma clave y el mismo almacén de contadores; consulta
[Ejecución en varios servidores](several-servers.md).

## Prueba de trabajo

La prueba de trabajo (`pow`) sigue el enfoque de
[ALTCHA](https://altcha.org/): la página publica el SHA-256 de una sal
aleatoria y un número secreto, y un script en el navegador prueba números
hasta encontrarlo y luego envía el formulario; el servidor comprueba la
respuesta con un solo hash. El script va en línea en la página, también en
páginas HTTP; no hay archivo externo, cookie ni seguimiento.

- Lo que demuestra es que el cliente ejecuta JavaScript; quemar CPU no es
  el objetivo. Un resolvedor automatizado (la misma búsqueda en código
  nativo) paga unos pocos milisegundos por token, y resolverlo levanta el
  desafío y reinicia los contadores de los filtros, por lo que ese cliente
  solo queda frenado por la limitación de la ruta del desafío
  (`captcha.route.middleware`, 10 por minuto); la escalada tampoco lo
  atrapa. Para detener a los scrapers, endurece esa limitación o usa
  `image`, `turnstile` o `recaptcha`.
- `max_number` fija la dificultad, el máximo de números que prueba el
  navegador (de 1.000 a 10.000.000). En el peor caso con el valor por
  defecto, 250.000: unos 0,3 segundos en Chrome de escritorio (medido), de
  1 a 1,5 segundos en un teléfono de gama media y unos 3 en uno antiguo de
  gama baja (estimado); la media es la mitad de eso. Duplicar `max_number`
  duplica todos los tiempos.
- Con una Content-Security-Policy, la página debe pasar su nonce
  (`Vite::useCspNonce()`; `FormOptions` sin Laravel) o el script quedará
  bloqueado. El CAPTCHA de imagen no necesita ningún script. Hasta que el
  script se ejecute, la línea de estado indica qué hacer si no lo hace:
  activar JavaScript o contactar con el sitio si su configuración bloquea
  la comprobación.
- Tras un intento fallido espera a que el visitante pulse el botón en
  lugar de enviar el formulario por sí mismo. En una pestaña en segundo
  plano sigue trabajando, en intervalos más largos.

## Rompecabezas deslizante

El rompecabezas deslizante (`slider`) sigue la interacción de
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD recorta
un hueco con forma de pieza de puzle en una imagen, y el visitante arrastra
la pieza hasta él con un ratón, un dedo o un lápiz, o la mueve con las
teclas de flecha (Shift para diez píxeles, Inicio y Fin) y pulsa Enter o el
botón. Al soltar se bloquea el tirador, se indica que se está enviando la
respuesta y se envía el formulario un instante después; nada parece válido
antes de que el servidor lo haya comprobado. Tras un intento fallido espera
al botón, y la pieza sigue pudiendo moverse.

### Qué no detiene

Su ventaja frente a `image` es la usabilidad en pantallas táctiles, nada
más. Ten claro qué es lo que no detiene:

- **Adivinación a ciegas.** Un script que nunca mire la imagen y envíe
  cualquier `x` dentro del alcance acierta en
  (2 × tolerance + 1) / positions de sus intentos: alrededor de un 5 % con
  los valores por defecto (medido: 5,4 % de 4.000 intentos). El
  controlador rechaza ajustes por encima del 6 %. Cada acierto levanta el
  desafío y reinicia los contadores.
- **Encontrar el hueco.** Es claramente visible en la imagen. El sombreado
  del hueco cambia en cada renderizado, lo que invalida una comparación de
  múltiplo fijo; aun así, una coincidencia de plantilla normalizada (una
  llamada a OpenCV), la detección de bordes o un modelo de visión lo
  encuentran. Puede recortarse un señuelo más tenue de otra forma a su
  derecha (nunca a su izquierda, donde un visitante que arrastra desde el
  inicio se lo encontraría primero): obliga a las personas a fijarse en la
  forma y no aporta nada frente a máquinas, ya que el hueco más oscuro o
  el situado más a la izquierda sigue siendo el real.
- **Arrastres falsificados.** Las comprobaciones del arrastre (al menos
  300 ms, `min_duration`; un rastro de puntero que no sea una línea recta
  perfecta a velocidad uniforme) se generan en el navegador del visitante,
  y una respuesta con teclado no tiene rastro alguno, por lo que un bot
  puede enviar lo que sea válido. Solo aumentan el coste de escribir un
  script, nada más.

### El límite de fallos

Lo que frena a un script es la limitación de la ruta del desafío
(`captcha.route.middleware`, 10 por minuto) y el **límite de fallos**:
tras `max_misses` respuestas erróneas (3), un cliente —contado como lo
cuentan los filtros (una dirección IPv4 o una red IPv6 de `ipv6_prefix`
bits)— espera hasta `miss_window` segundos (600) y su formulario indica
cuántos minutos faltan. Cada respuesta consume su intento al llegar, antes
de comprobarse, así que las respuestas enviadas a la vez también cuentan.
Un script a ciegas pasa entonces aproximadamente en una ventana de cada
seis (medido: 15,8 % de 3.000 ventanas de diez minutos). Solo cuentan las
respuestas con un token auténtico, por lo que nadie puede bloquear otra
dirección. Para scrapers, usa `turnstile` o `recaptcha`.

El coste del límite de fallos: **todos los que están detrás de una misma
dirección son un solo cliente.** Los visitantes tras el NAT de un operador
(CGNAT), en una oficina o en un `/64` de un centro educativo la comparten;
cuando uno de ellos falla tres veces, todos los visitantes desafiados allí
esperan hasta diez minutos. Los ajustes disponibles: aumentar `max_misses`,
acortar `miss_window`, fijar `max_misses` en `0` para desactivar el límite
(un script a ciegas acierta entonces en torno al 5,4 % de sus intentos,
frenado únicamente por la limitación de la ruta) o elegir otro controlador
para un sitio con muchos visitantes tras direcciones compartidas.

### Comprobación de una respuesta

Solo `x` es secreto y nunca sale del servidor: el token lleva un HMAC de
ese valor, y el servidor comprueba la `x` enviada y los píxeles dentro de
`tolerance` (4, de 1 a 10) de ella, como máximo 9 HMAC. Una respuesta por
token, correcta o errónea.

### Tamaño, imágenes y coste

La imagen mide `width` por `height` (320 por 160; de 200 a 640 por 100 a
400 píxeles) y la pieza `piece_size` (50; de 30 a 80). Cada `form()`
dibuja dos imágenes, insertadas en línea como URI `data:`. Medido en
nuestro contenedor de pruebas (PHP 8.4, sin extensión de cobertura): unos
3,6 ms de CPU frente a 1,0 ms para `image`, y una página de unos 30 KB
(una imagen PNG de 256 colores de unos 9 KB, la pieza de unos 2,5 KB,
codificadas en base64).

`backgrounds` acepta imágenes propias (rutas absolutas a archivos JPEG,
PNG, GIF o WebP de como máximo 12 megapíxeles; alrededor del doble del
tamaño del puzle es más que suficiente), recortadas para encajar y
enviadas como JPEG cuando GD lo admite. El primer uso de una imagen grande
la decodifica (un PNG de 12 MP: de 95 a 145 ms y 83 MB); se conserva una
copia escalada al doble del puzle en el proceso y en `cache_path`
(`storage/framework/cache/shieldon`; `null` la mantiene solo en el proceso),
tras lo cual una página tarda unos 6 ms en el mismo proceso y 17 ms (5 MB)
en uno nuevo.

### El directorio de caché

- Solo las páginas servidas escriben copias: el directorio lo crea la
  primera de ellas, con el modo por defecto menos la umask tal como crea
  su caché de archivos Laravel, y cada copia es legible únicamente por su
  propietario. Los comandos de Artisan nunca escriben allí, así que un
  comando ejecutado como root o como usuario de despliegue no deja nada que
  el usuario del servidor web no pueda usar; los workers de Octane
  conservan su copia en el proceso. El usuario del servidor web debe poder
  escribir en el directorio.
- Una copia se utiliza solo si pertenece al usuario del proceso lector y
  tiene el tamaño escalado; una nueva versión de la imagen, o un nuevo
  tamaño de puzle, sustituye la copia antigua del archivo. Las copias de
  imágenes que ya no uses permanecen: vacía `cache_path` después de
  cambiar `backgrounds`.
- El diagnóstico indica como qué usuario comprobó el directorio. La página
  Sistema del panel (`GET /system`) se ejecuta como el usuario del servidor
  web y advierte cuando ese usuario no puede escribir en el directorio o no
  es su propietario. `php artisan shieldon:doctor`, ejecutado como usuario
  de despliegue o root, solo anota el propietario y el modo del
  directorio, ya que un directorio creado por el servidor web no es suyo;
  compruébalo allí o ejecútalo como el usuario del servidor web
  (`sudo -u www-data php artisan shieldon:doctor`). Ambos advierten cuando
  el directorio falta y no puede crearse, y cuando una plantilla o vista de
  desafío publicada omite los estilos del deslizador.

### Estilos y accesibilidad

- La imagen se reduce proporcionalmente con la página; el script convierte
  los píxeles de pantalla en los de la imagen. Sus estilos están en la
  plantilla de desafío de Shieldon, que los toma de cualquier controlador
  que implemente `HasStyles`; una página propia necesita `$captcha->styles()`
  en su `<style>`. Una plantilla publicada debe conservar `@stack('styles')`;
  consulta [Configuración](configuration.md). Al igual que con `pow`, una
  CSP necesita el nonce, y la línea de estado indica qué hacer cuando el
  script está bloqueado.
- Accesibilidad: el tirador es un `role="slider"` con su valor, sus
  instrucciones de teclado se leen cuando recibe el foco y cada movimiento
  con el teclado activa el botón del formulario. Un visitante que no pueda
  ver la imagen no puede resolverlo: mantén el enlace de contacto de la
  página de desafío (`pages.contact_url`), u ofrece otro controlador.

## Véase también

- [Cómo funciona](how-it-works.md): el bloqueo temporal que levanta un
  CAPTCHA.
- [Sin Laravel](without-laravel.md): construir un controlador en PHP puro.
- [Ampliación](extending.md): un controlador propio.
