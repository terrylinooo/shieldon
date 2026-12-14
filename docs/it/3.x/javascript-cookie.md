# Il cookie JavaScript

[Tutta la documentazione](README.md)

`CookieFilter` sottopone a verifica i client che non eseguono JavaScript.
Questa pagina spiega come attivarlo, lo script che imposta il cookie, quali
richieste lo trasportano (AJAX, applicazioni a pagina singola, altri host,
client API) e cosa il filtro non ferma. Per impostazione predefinita è
disattivato.

## Attivazione

1. Decommenta `Filters\CookieFilter::class` in `stages` dentro
   `config/shieldon.php` (oppure attivalo nella pagina
   [Componenti delle regole](rule-components.md) del pannello).
2. Inserisci il componente nel `<head>` del layout utilizzato da ogni
   pagina protetta, prima di `@vite` e dei tuoi script:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Stampa uno script inline che imposta il cookie per 30 giorni:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

Il browser invia quindi il cookie a ogni richiesta verso lo stesso host,
comprese le chiamate `fetch` e XHR dalla pagina, che quindi superano il
controllo. Una richiesta priva del cookie viene conteggiata per client:
`filters.cookie.limit` richieste (5) entro `filters.cookie.window` secondi
(un'ora) passano, poiché alla prima visita il cookie non è ancora
presente; la successiva viene sottoposta a verifica e il client viene
vietato come qualsiasi altro visitatore sottoposto a verifica.

## AJAX e API

Ciò che conta è se il client ha eseguito lo script, non se la richiesta è
AJAX:

| Richiesta | Ha il cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire da una pagina che ha stampato lo script | Sì, sullo stesso host. |
| Un'applicazione a pagina singola il cui HTML non è renderizzato da Laravel, sullo stesso host | Solo se l'app imposta il cookie autonomamente (vedi sotto). |
| Un front-end su un altro host (`app.example.com` che chiama `api.example.com`) | No: il cookie è impostato solo per l'host della pagina. |
| curl, app mobili, webhook, altri server, client API | No. |

I client privi del cookie vengono sottoposti a verifica dopo `limit`
richieste; un client che richiede JSON riceve un 403
`{"message", "action": "challenge"}`, che un client API non può risolvere.
Tieni quindi le rotte per questi client fuori dal middleware `shieldon`:
aggiungerlo al gruppo `web` lascia già fuori `routes/api.php`. Gli stage
si applicano a ogni rotta su cui viene eseguito il middleware, quindi il
filtro non può essere disattivato solo per alcune rotte.

## Un front-end non renderizzato da Blade

Un front-end non renderizzato da Blade imposta lo stesso cookie prima
della sua prima richiesta, usando nome e valore di `filters.cookie.name`
e `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Cosa non ferma

Il cookie non contiene alcun segreto e non può essere `HttpOnly`, poiché è
JavaScript a scriverlo. Un bot che lo imposta manualmente passa: il filtro
elimina solo i client che non eseguono alcuno script e il filtro di
frequenza continua comunque a conteggiare tutti.

Senza Laravel, stampa `$cookieFilter->script($nonce)` invece del componente.

## Vedi anche

- [Come funziona](how-it-works.md): gli altri filtri.
- [Driver CAPTCHA](captcha.md): cosa vede un client sottoposto a verifica.
