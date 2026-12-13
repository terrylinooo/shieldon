# The JavaScript cookie

[All documentation](README.md)

`CookieFilter` challenges clients that run no JavaScript. This page
covers turning it on, the script that sets the cookie, which requests
carry it (AJAX, single-page apps, other hosts, API clients) and what the
filter does not stop. It is off by default.

## Turning it on

1. Uncomment `Filters\CookieFilter::class` in `stages` in
   `config/shieldon.php` (or switch it on on the panel's
   [Rule components](rule-components.md) page).
2. Put the component in the `<head>` of the layout every protected page
   uses, before `@vite` and your own scripts:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   It prints one inline script, which sets the cookie for 30 days:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

The browser then sends the cookie with every request to the same host,
including `fetch` and XHR calls from the page, so they pass. A request
without it is counted per client: `filters.cookie.limit` of them (5) within
`filters.cookie.window` seconds (an hour) pass, since a first visit has no
cookie yet; the next one is challenged, and the client is banned like any
other challenged visitor.

## AJAX and APIs

What matters is whether the client ran the script, not whether the
request is AJAX:

| Request | Has the cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire from a page that printed the script | Yes, on the same host. |
| A single-page app whose HTML is not rendered by Laravel, on the same host | Only if the app sets the cookie itself (below). |
| A front-end on another host (`app.example.com` calling `api.example.com`) | No: the cookie is set for the page's host only. |
| curl, mobile apps, webhooks, other servers, API clients | No. |

Clients without the cookie are challenged after `limit` requests; one
that asks for JSON gets a 403 `{"message", "action": "challenge"}`, which
an API client cannot solve. So keep routes for such clients out of the
`shieldon` middleware: appending it to the `web` group already leaves
`routes/api.php` out. The stages apply to every route the middleware runs
on, so the filter cannot be turned off for some routes only.

## A front-end not rendered by Blade

A front-end not rendered by Blade sets the same cookie before its first
request, with the name and value of `filters.cookie.name` and `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## What it does not stop

The cookie carries no secret and cannot be `HttpOnly`, since JavaScript
writes it. A bot that sets it by hand passes: the filter only weeds out
clients that run no script at all, and the frequency filter still counts
everyone.

Without Laravel, print `$cookieFilter->script($nonce)` instead of the
component.

## See also

- [How it works](how-it-works.md#filters): the other filters.
- [CAPTCHA drivers](captcha.md): what a challenged client sees.
