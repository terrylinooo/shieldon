# CAPTCHA drivers

[All documentation](README.md)

A challenged visitor sees a page with a CAPTCHA. Solving it lifts their
temporary ban and starts the filter counts over, so the next request goes
through. This page compares the drivers, explains how the self-hosted
ones keep their tokens, and covers proof of work and the slider puzzle in
detail: what each proves, what it does not stop, and what it costs.

## Choosing a driver

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) picks what a
challenged visitor solves; the panel's Settings page can switch it at run
time. After switching (to `slider` especially, whose keys, cache
directory and views it checks), run `php artisan shieldon:doctor` once.

| Driver | What the visitor does | Third party |
|---|---|---|
| `image` (default) | Types the characters of an image drawn with GD. | None. |
| `pow` | Nothing: the browser works for a moment and submits the form itself. | None. |
| `slider` | Drags a puzzle piece into the gap of a picture drawn with GD (or uses the arrow keys). | None. |
| `recaptcha`, `recaptcha_v3` | Ticks Google's checkbox, or nothing (v3 scores in the background). | Google. |
| `turnstile` | Usually nothing; Cloudflare decides. | Cloudflare. |

- The `image` and `slider` drivers need the GD extension (`ext-gd`);
  without it the first challenged visitor gets an error page.
- `recaptcha` and `recaptcha_v3` read `RECAPTCHA_SITE_KEY` and
  `RECAPTCHA_SECRET_KEY`; `turnstile` reads `TURNSTILE_SITE_KEY` and
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 seconds) is how long
  Shieldon waits for them to answer.
- With `recaptcha_v3`, a visitor scored under `min_score` (0.5) has no
  puzzle to fall back on and keeps seeing "the check failed" until the
  ban expires, so do not rely on it alone for pages people must reach.
- The providers' scripts must be allowed by your
  Content-Security-Policy; Shieldon's pages use the nonce from
  `Vite::useCspNonce()` when there is one.

To add a driver of your own, see
[Extending](extending.md#your-own-captcha).

## The challenge route

The form posts to `captcha.route.path` (`shieldon/challenge`) and sends
the visitor back to the page they asked for. The route runs outside the
`web` middleware group: it needs no session or CSRF token, and middleware
that sets the locale from the session or the user does not run for it,
so a page shown after a wrong answer is in the app's default locale.

`captcha.route.middleware` (`throttle:10,1`, 10 a minute) keeps clients
from flooding the providers with verification requests through this
route, and is what holds a scripted solver back.

## Self-hosted tokens

The three self-hosted drivers keep no session: the form carries a token
bound to the visitor's IP, good for one try and spent in the counter
store. It is signed with `SHIELDON_CAPTCHA_SECRET` when set, otherwise
with a key derived from `APP_KEY`. On several servers, each needs the
same key and the same counter store; see
[Running on several servers](several-servers.md).

## Proof of work

Proof of work (`pow`) is in the spirit of
[ALTCHA](https://altcha.org/): the page publishes the SHA-256 of a random
salt and a secret number, and a script in the browser tries numbers
until it finds it, then submits the form; the server checks the answer
with one hash. The script is inlined in the page, on HTTP pages too;
there is no external file, cookie or tracking.

- What it proves is that the client runs JavaScript; burning CPU is not
  the point. A scripted solver (the same search in native code) pays a
  few milliseconds per token, and solving lifts the challenge and starts
  the filters' counts over, so such a client is held back only by the
  challenge route's throttle (`captcha.route.middleware`, 10 a minute);
  escalation does not catch it either. To stop scrapers, tighten that
  throttle or use `image`, `turnstile` or `recaptcha`.
- `max_number` sets the difficulty, the most numbers the browser tries
  (1,000 to 10,000,000). Worst case at the default, 250,000: about 0.3
  seconds in desktop Chrome (measured), 1 to 1.5 seconds on a mid-range
  phone and about 3 on an old low-end one (estimated); the average is
  half of that. Doubling `max_number` doubles every time.
- With a Content-Security-Policy, the page must pass its nonce
  (`Vite::useCspNonce()`; `FormOptions` without Laravel) or the script is
  blocked. The image CAPTCHA needs no script. Until the script runs, the
  status line says what to do when it does not: turn JavaScript on, or
  contact the site if its settings block the check.
- After a failed try it waits for the visitor to press the button instead
  of sending the form itself. In a background tab it keeps working, in
  longer slices.

## Slider puzzle

The slider puzzle (`slider`) follows the interaction of
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD cuts
a jigsaw-shaped gap out of a picture, and the visitor drags the piece
into it with a mouse, a finger or a pen, or moves it with the arrow keys
(Shift for ten pixels, Home and End) and presses Enter or the button.
Letting go locks the handle, says the answer is being sent and sends the
form a moment later; nothing looks like a pass before the server has
checked it. After a failed try it waits for the button, and the piece
can still be moved.

### What it does not stop

Its upside over `image` is usability on touch screens, nothing more. Be
clear about what it does not stop:

- **Blind guessing.** A script that never looks at the picture, posting
  any x within reach, passes (2 × tolerance + 1) / positions of its
  tries: about 5% at the defaults (measured: 5.4% of 4,000 tries). The
  driver refuses settings above 6%. Each pass lifts the challenge and
  starts the counts over.
- **Finding the gap.** It is plainly visible in the picture. The gap's
  shading changes with every render, which defeats a fixed-multiple
  comparison; normalized template matching (one OpenCV call), edge
  detection or a vision model still find it. A fainter decoy of another
  shape may be cut to its right (never to its left, where a visitor
  dragging from the start would meet it first): it makes people look at
  the shape and adds nothing against machines, since the darkest gap or
  the leftmost one is still the real one.
- **Faked drags.** The drag checks (at least 300 ms, `min_duration`; a
  pointer trail that is not a ruler-straight line at an even speed) are
  made by the visitor's browser, and a keyboard answer has no trail at
  all, so a bot can send whatever passes. They raise the cost of a
  script, nothing more.

### The miss limit

What holds a script back is the challenge route's throttle
(`captcha.route.middleware`, 10 a minute) and the **miss limit**: after
`max_misses` wrong answers (3) a client, counted as the filters count
it (an IPv4 address, or an IPv6 network of `ipv6_prefix` bits), waits up
to `miss_window` seconds (600) and its form says how many minutes. Each
answer takes its try as it arrives, before it is checked, so answers
posted at once count too. A blind script then passes about one window in
six (measured: 15.8% of 3,000 ten-minute windows). Only answers with an
authentic token count, so nobody can lock out another address. For
scrapers, use `turnstile` or `recaptcha`.

The miss limit's cost: **everyone behind one address is one client.**
Visitors on a carrier's NAT (CGNAT), in an office or on a school's /64
share it; when one of them misses three times, every visitor challenged
there waits up to ten minutes. The knobs: raise `max_misses`, shorten
`miss_window`, set `max_misses` to `0` to turn the limit off (a blind
script then passes about 5.4% of its tries, held back only by the
route's throttle), or choose another driver for a site with many
visitors behind shared addresses.

### Checking an answer

Only x is secret, and it never leaves the server: the token carries an
HMAC of it, and the server checks the posted x and the pixels within
`tolerance` (4, from 1 to 10) of it, at most 9 HMACs. One answer per
token, right or wrong.

### Size, pictures and cost

The picture is `width` by `height` (320 by 160; 200 to 640 by 100 to 400
pixels) and the piece `piece_size` (50; 30 to 80). Each `form()` draws
two images, inlined as `data:` URIs. Measured on our test container (PHP
8.4, no coverage extension): about 3.6 ms of CPU against 1.0 ms for
`image`, and a page of about 30 KB (a 256-colour PNG picture of about
9 KB, the piece about 2.5 KB, base64 encoded).

`backgrounds` takes pictures of your own (absolute paths to JPEG, PNG,
GIF or WebP files of at most 12 megapixels; about twice the puzzle's
size is plenty), cropped to fit and sent as JPEG when GD has it. The
first use of a large one decodes it (a 12 MP PNG: 95 to 145 ms and
83 MB); a copy scaled to twice the puzzle is kept in the process and in
`cache_path` (`storage/framework/cache/shieldon`; `null` keeps it in the
process only), after which a page takes about 6 ms in the same process
and 17 ms (5 MB) in a new one.

### The cache directory

- Only pages served write copies: the directory is made by the first
  one, with the default mode less the umask as Laravel's file cache
  makes its own, and each copy is readable by its owner alone. Artisan
  commands never write there, so a command run as root or a deploy user
  leaves nothing the web server's user cannot use; Octane workers keep
  their copy in the process. The web server's user must be able to write
  the directory.
- A copy is taken only if the reading process's user owns it and it has
  the scaled size; a new version of the picture, or a new puzzle size,
  replaces the file's old copy. Copies of pictures you no longer use
  stay: empty `cache_path` after changing `backgrounds`.
- The doctor says which user it checked the directory as. The panel's
  System page (`GET /system`) runs as the web server's user and warns
  when that user cannot write the directory or does not own it.
  `php artisan shieldon:doctor`, run as a deploy user or root, only
  notes the directory's owner and mode, since a directory the web
  server made is not its own; check there, or run it as the web
  server's user (`sudo -u www-data php artisan shieldon:doctor`). Both
  warn when the directory is missing and cannot be made, and when a
  published layout or challenge view leaves out the slider's styles.

### Styles and accessibility

- The picture scales down with the page; the script turns screen pixels
  into the picture's. Its styles are in Shieldon's challenge layout,
  which takes them from any driver that implements `HasStyles`; a page
  of your own needs `$captcha->styles()` in its `<style>`. A published
  layout must keep `@stack('styles')`; see
  [Configuration](configuration.md#pages-and-translations). As with
  `pow`, a CSP needs the nonce, and the status line says what to do when
  the script is blocked.
- Accessibility: the handle is a `role="slider"` with its value, its
  keyboard instructions are read out when it gets focus, and each
  keyboard move turns the form's button on. A visitor who cannot see the
  picture cannot solve it: keep the challenge page's contact link
  (`pages.contact_url`), or offer another driver.

## See also

- [How it works](how-it-works.md#bans): the temporary ban a CAPTCHA lifts.
- [Without Laravel](without-laravel.md): building a driver in plain PHP.
- [Extending](extending.md#your-own-captcha): a driver of your own.
