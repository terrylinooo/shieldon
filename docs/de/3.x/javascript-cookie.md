# Das JavaScript-Cookie

[Gesamte Dokumentation](README.md)

`CookieFilter` fordert Clients mit einem Challenge auf, die kein JavaScript
ausführen. Diese Seite beschreibt das Aktivieren des Filters, das Skript,
das das Cookie setzt, welche Anfragen es mitsenden (AJAX, Single-Page-Apps,
andere Hosts, API-Clients) und was der Filter nicht aufhält. Er ist
standardmäßig deaktiviert.

## Aktivieren

1. Kommentieren Sie `Filters\CookieFilter::class` unter `stages` in
   `config/shieldon.php` ein (oder aktivieren Sie ihn im Panel auf der
   Seite [Regelkomponenten](rule-components.md)).
2. Fügen Sie die Komponente in den `<head>` des Layouts ein, das jede
   geschützte Seite verwendet, vor `@vite` und Ihren eigenen Skripten:

   ```blade
   <x-shieldon::cookie-script />
   {{-- Mit einer Content-Security-Policy-Nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Sie gibt ein Inline-Skript aus, das das Cookie für 30 Tage setzt:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

Der Browser sendet das Cookie dann bei jeder Anfrage an denselben Host mit,
einschließlich `fetch`- und XHR-Aufrufen von der Seite, sodass diese
durchgehen. Anfragen ohne dieses Cookie werden pro Client gezählt:
`filters.cookie.limit` solcher Anfragen (5) innerhalb von
`filters.cookie.window` Sekunden (eine Stunde) gehen durch, da ein erster
Besuch noch kein Cookie hat; die nächste Anfrage erhält ein Challenge, und
der Client wird wie jeder andere herausgeforderte Besucher gesperrt.

## AJAX und APIs

Entscheidend ist, ob der Client das Skript ausgeführt hat, nicht ob es sich
um eine AJAX-Anfrage handelt:

| Anfrage | Hat das Cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire von einer Seite, die das Skript ausgegeben hat | Ja, auf demselben Host. |
| Eine Single-Page-App, deren HTML nicht von Laravel gerendert wird, auf demselben Host | Nur, wenn die App das Cookie selbst setzt (siehe unten). |
| Ein Frontend auf einem anderen Host (`app.example.com` ruft `api.example.com` auf) | Nein: Das Cookie wird nur für den Host der Seite gesetzt. |
| curl, mobile Apps, Webhooks, andere Server, API-Clients | Nein. |

Clients ohne Cookie erhalten nach `limit` Anfragen ein Challenge; ein
Client, der JSON anfordert, erhält ein 403 `{"message", "action": "challenge"}`,
das ein API-Client nicht lösen kann. Halten Sie Routen für solche Clients
daher aus der `shieldon`-Middleware heraus: Das Anhängen an die `web`-Gruppe
lässt `routes/api.php` bereits außen vor. Die Stages gelten für jede
Route, auf der die Middleware läuft, sodass der Filter nicht nur für
einzelne Routen abgeschaltet werden kann.

## Ein Frontend ohne Blade-Rendering

Ein Frontend, das nicht von Blade gerendert wird, setzt vor seiner ersten
Anfrage dasselbe Cookie mit dem Namen und Wert aus `filters.cookie.name`
und `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Was der Filter nicht aufhält

Das Cookie enthält kein Geheimnis und kann nicht `HttpOnly` sein, da
JavaScript es schreibt. Ein Bot, der es manuell setzt, kommt durch: Der
Filter sortiert nur Clients aus, die überhaupt kein Skript ausführen, und
der Frequenzfilter zählt weiterhin jeden.

Ohne Laravel geben Sie statt der Komponente `$cookieFilter->script($nonce)`
aus.

## Siehe auch

- [Funktionsweise](how-it-works.md): die weiteren Filter.
- [CAPTCHA-Treiber](captcha.md): was ein herausgeforderter Client sieht.
