# Honeypot

[All documentation](README.md)

Scanners pull API endpoints out of a site's scripts and try them. The
honeypot gives them some to find: decoy URLs that look like payment,
order and account endpoints, hidden in your built JavaScript, that no
person ever requests. This page covers what happens when one is
requested, the requests that are denied without a ban, how to set the
traps up with the Vite plugin, and how to keep them working. Outside
Laravel, see [Without Laravel](without-laravel.md#honeypot).

![The honeypot: shieldon:honeypot generate writes decoy paths to shieldon-honeypot.json; the Vite plugin spreads decoy code through the built JavaScript chunks; a scanner that requests a decoy is denied and banned, while a cross-site browser request is denied and logged but not banned by default.](../images/honeypot.svg)

## What a trap does

A request to a trap, with any method, is denied and the address banned
for `honeypot.ban_seconds` (a day; 0 or null for good, which also pushes
it to the [edge firewalls](edge-firewalls.md); a ban that expires stays
in the app). It is logged with the reason `honeypot`, and
[alerted](alerts.md) as `honeypot_ban`. The ban length can be changed at
run time on the stage's card on the
[Rule components](rule-components.md) page.

## Hits that do not ban

Some hits are denied without a ban, so nobody can turn the honeypot on
your own visitors:

- A browser's request that is not the site's own script fetching: only
  `Sec-Fetch-Site` `same-origin` (or `none`), `Sec-Fetch-Dest` `empty`,
  `Sec-Fetch-Mode` `cors` (or `same-origin`) and no `Sec-Purpose` are
  banned. An `<img>` on another site pointing at a trap, a link to one,
  and an `<a ping>` or `<link rel=prefetch>` in HTML your users post ban
  nobody. A request without any of these headers (scanners, scripts,
  command-line clients) is banned, unless it sends `Sec-Purpose` (a
  prefetch or prerender).

  The headers are the client's word: a scanner that sends
  `Sec-Fetch-Site: cross-site` with every request escapes the ban. Each
  of its requests to a trap is still denied and logged, but its address
  is not banned for the rest of the site. To ban it anyway, switch on
  `honeypot.ban_cross_site` (the panel's *Ban requests made for other
  sites*, off by default): a request that says `Sec-Fetch-Site:
  cross-site` or `same-site` then bans whatever its other headers say.
  The price is the attack the default prevents: any page your visitors
  open can then put a trap in an `<img>` and get them banned. A trap is
  hidden in your scripts, so a page must read your bundle to find one;
  see [Ban requests made for other sites](cross-site-bans.md).
- An internal address (loopback, private, CGNAT). Behind a proxy that
  `TrustProxies` does not trust, every client looks like the proxy;
  banning it would ban everyone. Trust your proxies first;
  `shieldon:doctor` warns when every address is trusted, since a forged
  `X-Forwarded-For` can then get any address banned on a server
  reachable without the proxy.

## Setting it up

1. Make the trap file and commit it with the app:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   This writes `shieldon-honeypot.json` (`shieldon.honeypot.file`,
   `SHIELDON_HONEYPOT_FILE`) with paths such as
   `/api/v2/payments/paypal/capture/8f3a1c` or
   `/billing/invoices/2210984/pdf`. A path a route of your app, the panel
   or the challenge form answers is never made. `shieldon.honeypot.count`
   and `shieldon.honeypot.keywords` hold the defaults.

2. Add the Vite plugin, which reads the file when you build:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   It adds code naming the traps (endpoint maps, route tables, request
   helpers) to the start, middle and end of the first, middle and last
   JavaScript chunk, after minification. The code is never called: it
   runs nothing and requests nothing. Source maps stay correct; CSS and
   other files are not touched, nor is a server (SSR) bundle. List it
   before plugins that hash or list the built files (subresource
   integrity, a PWA's precache manifest), so they see the final code.
   It does nothing under `vite dev`, and needs no package.

   | Option | What it does |
   |---|---|
   | `file` | The trap file, from the Vite config's directory (`shieldon-honeypot.json`). |
   | `base` | The path of an app served from a subdirectory, such as `'/shop'`, put before each trap. |
   | `positions` | Where in a chunk the code goes (`['start', 'middle', 'end']`). |
   | `chunks` | A filter of the chunks to use. |
   | `missing` | `'warn'` (the default), `'error'` or `'ignore'` when there is no trap file. |
   | `enabled` | `false` turns the plugin off. |

3. Deploy, with the trap file. The provider routes each trap through
   the firewall, so a trap is caught even where the `shieldon`
   middleware runs only on the `web` group. Run `php artisan route:cache`
   in production: without it, every request reads the trap file and
   registers its routes (the doctor warns). Cache the routes again after
   a new trap file; under Octane, restart the workers. On
   [several servers](several-servers.md), the file ships with each
   deploy, like the code.

### Without Vite

`php artisan shieldon:honeypot list --json` prints the paths as a JSON
list for your build to put in a script, the way you choose: as strings
any scanner reading the script would take for endpoints. The file is
plain JSON, so you can also edit the paths by hand (`shieldon:doctor`
says if it no longer reads).

### Ziggy and Wayfinder

The trap routes have no name, so Ziggy's `@routes` and Wayfinder's
named routes never list them in a page; they are marked with the route
default `_shieldon_trap` instead. If a tool of yours lists every
route's path, leave out the routes with that default. Wayfinder also
writes an action file per controller, `HoneypotController`'s with the
trap paths under a telling name: never import it (nor a barrel of the
`Shieldon` namespace), or delete `resources/js/actions/Shieldon` after
`php artisan wayfinder:generate`.

## Managing the traps

`shieldon:honeypot list` shows the traps; `shieldon:honeypot check` fails
if a route of the app answers one since; `shieldon:doctor` says how many
traps there are, or that the honeypot is not set up. To rotate the
traps, run `generate --force`, rebuild the front end and deploy both
together. The stage reads a new or edited trap file on the next
request, but with cached routes the trap routes are the cached ones until
you run `php artisan route:cache` again (restart Octane's workers too).

Laravel matches routes in their letter case, so `/API/V2/...` for a trap
`/api/v2/...` reaches the firewall only where the `shieldon` middleware
runs on every request; elsewhere it is a 404, as for any unknown path.
The routes are registered even while the stage is off, and answer 404.

## Where it sits in the order

`HoneypotRule` is in `shieldon.stages` and on by default; without a trap
file it does nothing beyond a `stat()` per request. Keep it below the IP
rule, the stored rules and the trusted crawlers, as it is by default (the
[order check](rule-components.md#the-order-check) warns otherwise): an
allowed address and a trusted crawler, which renders scripts and
may follow a URL it finds, skip it.

A client that claims a crawler's user agent the trusted crawlers stage
could not verify (its lookup budget spent, or DNS failing) is banned for
10 minutes at most; with that stage off, below the honeypot or with
`deny_impostors` false, nothing checks the claim, and it is banned like
anyone. A visitor already under a temporary ban gets the challenge page
on a trap, as on any page: the ban comes after the temporary ban. Allow
your own monitors and security scanners before you point them at the
site.

## See also

- [Scanner probes](scanner-probes.md): the other stage that bans for a
  URL no visitor asks for.
- [Ban requests made for other sites](cross-site-bans.md).
- [Artisan commands](artisan.md): `shieldon:honeypot`.
