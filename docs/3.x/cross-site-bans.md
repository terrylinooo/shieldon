# Ban requests made for other sites

[All documentation](README.md)

The [honeypot](honeypot.md) and the [scanner probes](scanner-probes.md)
ban a client for requesting a URL no visitor of your site asks for. This
page explains why a request a browser made for another site is denied
but not banned by default, what the switch that bans those requests too
catches, and what it costs.

## The risk

Both URLs are public, so anyone can put one in a page: an
`<img src="https://your-site/.env">` on a forum makes each reader's
browser request it, from the reader's address. Banning those requests
would let any page ban your visitors.

## What browsers send

Browsers say where a request comes from in `Sec-Fetch-Site`:

| Value | Request |
|---|---|
| `same-origin` | From your own pages. |
| `none` | An address typed, or a bookmark. |
| `same-site` | From another origin of the same site (a sibling subdomain). |
| `cross-site` | From any other site. |

By default, a request made for another site or origin (`cross-site` or
`same-site`) is denied and logged, but bans no one. Each stage has a
switch to ban those too: `honeypot.ban_cross_site` and
`probes.ban_cross_site` (*Ban requests made for other sites* on the
stage's card on the [Rule components](rule-components.md) page), both
off by default.

## The switch

- **Off** (the default): nobody can get your visitors banned by
  embedding the URL. The header is the client's word, though, so a
  scanner that sends `Sec-Fetch-Site: cross-site` with every request is
  denied each time and never banned.
- **On**: those scanners are banned, and so is any visitor whose browser
  a page made to request the URL (an image, a link ping, a prefetch, a
  link followed), on any site, as long as that page stays up.

The switch catches only a naive scanner that forges `cross-site`. One
that sends what a typed address sends (`Sec-Fetch-Site: none` with
`Sec-Fetch-Dest: document`) is denied and logged each time but never
banned, whichever way the switch is set: a person pasting the URL sends
the same headers.

## Why there are two switches

The switches are separate because the stakes are. A probe path is known
to everyone, so any page can embed one. A honeypot trap is hidden in
your scripts, and a page must read your bundle to find one first; turning
the honeypot's switch on costs less. Leave the probes' switch off unless
such scanners trouble you more than that risk.

A browser too old to send `Sec-Fetch-*` (Safari before 2023) is banned
either way, like a scanner.

## See also

- [Honeypot](honeypot.md#hits-that-do-not-ban): the other hits the
  honeypot denies without a ban.
- [Scanner probes](scanner-probes.md#hits-that-do-not-ban).
