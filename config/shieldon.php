<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Filters;
use Shieldon\Core\Inspection\Rules;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Laravel\Notifications\FirewallAlert;

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Turn the firewall off without removing the middleware.
    |
    */

    'enabled' => env('SHIELDON_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Inspection stages
    |--------------------------------------------------------------------------
    |
    | Classes implementing Shieldon\Core\Inspection\Stage, resolved from the
    | container and run in this order. The first stage that returns a verdict
    | decides; a visitor that passes every stage is allowed. An allowed IP or
    | a verified search engine skips every stage after its rule, so keep the
    | rules before the filters.
    |
    | The built-in stages read their options from the sections below. Add
    | your own classes anywhere in the list.
    |
    | RuleListRule applies the rules stored in the database (manual allows
    | and bans, temporary bans); see "bans" and "database" below.
    |
    | This list is the default order. The panel's Rule components page can
    | reorder the stages, switch them on and off (a built-in stage left out
    | here is listed there switched off) and add components built without
    | code. It stores only what differs from this list: the order once it
    | moved (pipeline.order) and the stages switched there
    | (pipeline.enabled, pipeline.disabled). A stage added here later takes
    | its place after the stage before it and runs, and one taken out
    | stops, unless the page switched it. `php artisan shieldon:pipeline
    | --reset` forgets what the page stored. A stage that is off is never
    | built.
    |
    */

    'stages' => [
        Rules\IpRule::class,
        Rules\RuleListRule::class,
        Rules\TrustedBotRule::class,
        Rules\HoneypotRule::class,                // does nothing until the trap file exists; see "honeypot"
        Rules\ProbeRule::class,                   // paths scanners try (/.env, /wp-login.php...); see "probes"
        Rules\UserAgentRule::class,
        Rules\HeaderRule::class,
        // Rules\RdnsRule::class,
        Filters\FrequencyFilter::class,
        // Filters\CookieFilter::class,          // needs <x-shieldon::cookie-script /> in your layout
        // Filters\RefererFilter::class,
        // Filters\MultiSessionFilter::class,
        // Filters\SessionLimitFilter::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rules
    |--------------------------------------------------------------------------
    |
    | Allow and deny decisions from what the request looks like. Lists are
    | checked when the application boots; a malformed entry throws instead
    | of being ignored.
    |
    */

    'rules' => [

        // IPv4 and IPv6 addresses or CIDR ranges. The allow list wins and
        // skips every later stage. "deny_all" denies everyone not allowed.
        'ip' => [
            'allow' => [],
            'deny' => [],
            'deny_all' => false,
        ],

        // Crawlers verified by reverse and forward DNS are allowed and skip
        // every later stage; impostors using their user agent are denied.
        // "defaults" are Google, Bing, Yahoo, Yandex, Facebook and Twitter.
        // Add your own as 'name' => ['user_agents' => [...], 'domains' => [...]].
        //
        // Anyone can send a crawler's user agent, and a DNS lookup holds the
        // worker until the system resolver gives up. So each outcome is
        // remembered per address ("remember_*", seconds), and new addresses
        // are verified at most "lookups_per_client" times a minute per client
        // and "lookups_total" times a minute in all (null: no total). Claims
        // over that are neither verified nor denied: they go on to the
        // filters like any visitor. These budgets are kept in the "counters"
        // cache store below, which must be shared by every worker.
        //
        // A lookup an attacker leaves unanswered can take the resolver's
        // whole timeout: glibc waits 5 seconds per try, with retries and per
        // nameserver. Size "lookups_total" for the workers you can spare,
        // and set "options timeout:1 attempts:1" in /etc/resolv.conf or use
        // a local caching resolver to keep each stall short.
        'trusted_bots' => [
            'defaults' => true,
            'bots' => [],
            'deny_impostors' => true,
            'lookups_per_client' => 10,
            'lookups_total' => 100,
            'remember_verified' => 3600,
            'remember_impostors' => 300,
        ],

        // Case-insensitive fragments of User-Agent headers to deny.
        'user_agent' => [
            'deny' => [
                'Ahrefs',     // https://ahrefs.com/robot
                'roger',      // rogerbot (Moz)
                'moz.com',    // Moz crawlers
                'MJ12bot',    // Majestic
                'findlinks',  // https://wortschatz.uni-leipzig.de/findlinks
                'Semrush',    // https://www.semrush.com/bot/
                'domain',     // Domain name information crawlers
                'copyright',  // Copyright information crawlers
                'archive',    // Wayback Machine and other archivers
            ],
            'deny_empty' => false,
        ],

        // "deny" maps a header name to a fragment or a list of fragments
        // that deny the request when the header's value contains one, for
        // example ['X-Forwarded-Host' => ['evil.example']]. "require" lists
        // headers every browser sends; a request without one, or with it
        // blank, is denied; for example ['Accept', 'Accept-Language',
        // 'Accept-Encoding'] (2.x strict mode). Header names and fragments
        // are compared without regard to letter case, and fragments are
        // plain text, not regular expressions.
        'header' => [
            'deny' => [],
            'require' => [],
        ],

        // Needs a DNS lookup on every request (cached per address, see "dns"
        // below). Unlike trusted_bots it has no lookup budget: a client that
        // rotates IPv6 addresses misses the cache every time and can hold
        // workers in slow lookups. Enable it only behind something that
        // bounds that, such as a CDN or a proxy rate limit. "deny" lists
        // domains: a hostname that is one of them or under it is denied,
        // without regard to letter case ("example.com" covers
        // "crawler.example.com", not "badexample.com").
        'rdns' => [
            'deny' => ['webcrawler.link'],
            'require_hostname' => false,
            'require_forward_match' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Filters
    |--------------------------------------------------------------------------
    |
    | Behaviour checks that count requests per client. A client is an IPv4
    | address or an IPv6 network of "ipv6_prefix" bits. Visitors over a
    | limit are challenged; the session limit queues them instead.
    |
    | Windows are in seconds. Set a frequency limit to null to turn it off.
    |
    | Counters are kept in the "counters" cache store below.
    |
    */

    'ipv6_prefix' => 64,

    'filters' => [

        'frequency' => [
            'per_second' => 5,
            'per_minute' => 60,
            'per_hour' => 1000,
            'per_day' => 5000,
        ],

        // The JavaScript cookie (Filters\CookieFilter in 'stages'). Put
        // <x-shieldon::cookie-script /> in the <head> of your layout: it
        // sets the cookie name=value in the browser, which then sends it
        // with every request, AJAX included. A client without it (no
        // JavaScript: curl, scripts, apps) is challenged after 'limit'
        // requests within 'window' seconds. Keep API routes for such
        // clients out of the shieldon middleware. See
        // docs/3.x/javascript-cookie.md.
        'cookie' => [
            'name' => 'ssjd',
            'value' => '1',
            'limit' => 5,
            'window' => 3600,
        ],

        'referer' => [
            'limit' => 10,
            'window' => 3600,
        ],

        // Distinct sessions per client. Needs the session middleware to
        // run before Shieldon's. A solved CAPTCHA starts the count over.
        // On several servers, both session filters need the shared counter
        // store and one APP_KEY (they count by the id in the session
        // cookie), whatever the session driver: docs/3.x/several-servers.md.
        'multi_session' => [
            'limit' => 5,
            'window' => 3600,
        ],

        // Visitors online at once; a visitor stays online "period" seconds
        // after their last request. Visitors are counted by session, so a
        // bot that drops its session cookie takes a new seat per request
        // and can queue everyone else: keep the frequency filter in front.
        'session_limit' => [
            'limit' => 1000,
            'period' => 300,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Bans
    |--------------------------------------------------------------------------
    |
    | A visitor that a stage challenges (a filter limit, for instance) is
    | banned for "temporary_seconds" and challenged on every request until
    | the ban expires or they pass the challenge (see "captcha" below).
    | Null turns this off: the challenge then lasts only as long as the
    | window that tripped.
    |
    | Escalation (off by default, as in 2.x): a temporarily banned visitor
    | that keeps sending requests, each at most "within" seconds after the
    | last, is taken for a script, and after "attempts" such requests the
    | ban becomes permanent. A pause longer than "reset_after" seconds starts
    | the count over. This costs one database write per request from a
    | banned visitor.
    |
    | Turn it on with care. A permanent ban never expires, and people trip
    | it too: someone reloading the challenge page, a single-page app that
    | fires several requests per view, or many users behind one shared IP
    | (an office, a mobile carrier's NAT). Social media crawlers that fetch
    | a link several times are caught the same way.
    |
    | Bans are read by the RuleListRule stage. Without it in "stages",
    | temporary bans are still stored but nothing acts on them, so set
    | "temporary_seconds" to null as well.
    |
    */

    'bans' => [
        'temporary_seconds' => 3600,
        'escalation' => [
            'enabled' => false,
            'attempts' => 10,
            'within' => 5,
            'reset_after' => 1800,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Honeypot
    |--------------------------------------------------------------------------
    |
    | Decoy URLs no person ever requests. `php artisan shieldon:honeypot
    | generate` makes "count" of them around "keywords" (payment, order and
    | user endpoints that look real, each with a random id, such as
    | /api/v2/payments/apple-pay/validate-merchant/7f3a9c2e) and writes them
    | to "file". Commit that file with the app: the Vite plugin shipped in
    | this package (resources/vite/honeypot.js) reads it at build time and
    | hides the paths in your built scripts, where scanners that pull
    | endpoints out of scripts find them. Without Vite, `shieldon:honeypot
    | list --json` prints the paths for your own build to embed. A request
    | to one, any method, is denied and its address banned for
    | "ban_seconds" (null or 0: for good), then logged and alerted
    | (notifications.events: honeypot_ban). Only a ban for good is pushed to
    | the edge firewalls, as a manual ban is: a ban that expires stays in
    | the app. The ban length can be changed at run time on the Rule
    | components page.
    |
    | Not every hit bans. A browser's request that is not the site's own
    | script fetching (only Sec-Fetch-Site same-origin or none, Dest empty,
    | Mode cors or same-origin and no Sec-Purpose ban: an <img> or a link
    | to a trap, an <a ping> or a prefetch do not) is denied only, so
    | nobody can get your visitors banned by embedding a trap. The headers
    | are the client's word: a scanner that sends them as a browser would
    | (Sec-Fetch-Site cross-site, or none with Dest document) escapes the
    | ban, though each of its requests to a trap is denied.
    | "ban_cross_site" (off by default; also on the Rule components page)
    | bans requests made for another site (Sec-Fetch-Site cross-site or
    | same-site) too: that catches a scanner forging cross-site, not one
    | imitating a browser opening the URL itself, and gets banned every
    | visitor of any page that embeds a trap, which anyone who read your
    | scripts can do. See "probes" below, which has the same switch, for
    | the full trade-off. An internal address (loopback, private, CGNAT) is
    | never banned either: it is a proxy you have not trusted yet, and
    | banning it would ban everyone behind it. Trust your proxies
    | (TrustProxies) before switching the stage on behind one.
    |
    | HoneypotRule is in "stages" and on by default: without the file it
    | does nothing beyond a stat() per request. With one, each trap gets a
    | route of its own, through the firewall, so a trap is caught even
    | where the shieldon middleware only runs on the "web" group. Without
    | route:cache, every request reads the file to register those routes
    | (under PHP-FPM, once per request; under Octane, once per worker, so
    | restart the workers after a new file): run route:cache when you
    | deploy, which also keeps the traps it was built with, so run it again
    | with a new file. The routes are registered even while the stage is
    | off, and answer 404 then. Laravel matches routes in their letter
    | case: /API/... reaches a trap /api/... only where the shieldon
    | middleware runs on every request.
    |
    | generate never makes a path your routes or the panel answer, and
    | `shieldon:honeypot check` finds the traps a route took since. To
    | rotate the traps, generate again with --force, rebuild the front end
    | and deploy both together.
    |
    | Keep the stage below rules.ip, the stored rules and the trusted
    | crawlers, as here: an allowed address and a verified crawler (Google
    | renders scripts and may follow a URL it finds in one) skip it. A
    | client claiming a crawler's user agent that the trusted crawlers
    | stage could not verify (its lookup budget spent, or DNS failing) is
    | banned for 10 minutes at most; with that stage off, below the
    | honeypot or with deny_impostors false, nothing checks the claim, so
    | it is banned like anyone. Allow your own monitors and scanners before running them
    | against the site.
    |
    | The settings live under "honeypot", not "rules.honeypot": the file
    | and its generator are more than the stage's rule, and the command and
    | the Vite plugin read them too. "keywords" are the generator's own
    | (TrapGenerator::KEYWORDS), listed here to edit.
    |
    */

    'honeypot' => [
        'file' => env('SHIELDON_HONEYPOT_FILE', base_path('shieldon-honeypot.json')),
        'ban_seconds' => 86400,
        'ban_cross_site' => false,
        'count' => 12,
        'keywords' => [
            'payment', 'order', 'user', 'apple-pay', 'paypal', 'google-pay', 'invoice', 'checkout',
            'refund', 'wallet', 'billing', 'card', 'subscription', 'payout', 'account', 'admin',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Scanner probes
    |--------------------------------------------------------------------------
    |
    | Paths vulnerability scanners try on every site: /.env and other
    | dotfiles, WordPress's login and admin, phpMyAdmin, framework debug
    | tools, backups and dumps, web shells, routers' and VPN gateways'
    | pages. A request for one that no route of your app answers is denied,
    | whatever the method, and logged with the reason "scan_probe". Your
    | routes always win: a path a route answers is never a probe, whatever
    | a pattern says. A fallback route and a catch-all route (a parameter
    | of parameters only one of which takes "/", such as /{any} with
    | where('any', '.*')) do not count. A route that looks the path up,
    | /{slug}, /{user}/{repo} or a prefix and a parameter taking "/" such
    | as storage/{path}, counts unless it answers 404, so /storage/x.sql
    | stays yours while the file is there.
    |
    | "catalogue" holds the paths in groups. Shieldon ships them in
    | DefaultCatalogue, updated with the package: keep it, so updates bring
    | the paths scanners took up since, and add yours in "extra" (a group
    | of the same name gets your patterns too). DefaultCatalogue::OFF
    | names the groups off unless you switch them on: php_files, every
    | .php, .asp or .jsp URL, for an app that serves none. Both lists hold
    | only your changes from that: "disabled_groups" switches groups off,
    | "enabled_groups" switches groups of DefaultCatalogue::OFF on. So a
    | group a release adds is on, unless the release adds it to OFF, which
    | it does for a group risky to switch on unasked; a site that saved
    | its choices keeps them either way. "patterns" are your own, "exceptions" the paths that are never
    | probes: those your site serves without a route, or used to serve (a
    | site that moved off WordPress keeps old links to /wp-content/...). An
    | app whose catch-all route serves pages (a single-page app, a CMS)
    | should test its own paths on the Rule components page and list those
    | a group takes. The groups switched off and on, your patterns, your
    | exceptions and the ban can be changed at run time on that page.
    |
    | Patterns ignore letter case:
    |
    |   /wp-login.php       that path, from the root
    |   /wp-admin/          a trailing "/": the path and everything below
    |   /*.sql              "*": any characters within one segment
    |
    | and a first segment "**" matches at any depth: the catalogue's ".env"
    | pattern takes /.env, /api/.env and /laravel/core/.env alike.
    |
    | Paths are compared decoded and resolved, a "\" read as "/", each
    | segment without trailing dots and spaces, so /%2eenv, //.env,
    | /x/../.env, /.ENV and /.env. are /.env. A pattern cannot end a
    | segment with a dot, which no path compared keeps.
    |
    | Each probe is denied. A ban waits for "ban_after" probes from the
    | client (an IPv4 address, an IPv6 /64: ipv6_prefix) within this
    | "ban_window" of seconds and the one before, so a person following one
    | stale link is not banned while a scanner, trying dozens of paths a
    | minute, is; it lasts "ban_seconds" (null or 0: for good, which pushes
    | it to the edge firewalls) and is alerted as probe_ban. The count is in
    | the counter store: an "array" store counts nothing, and no ban waiting
    | for more than one probe is made.
    |
    | Bans rest on headers the client volunteers. A browser's request made
    | for another site or origin (Sec-Fetch-Site cross-site or same-site:
    | an <img> on someone else's page pointing at /.env, a link ping, a
    | prefetch) is denied but bans nobody, so no page can get your visitors
    | banned by embedding a probe URL. "ban_cross_site" bans those too. That
    | catches only a scanner that sends "Sec-Fetch-Site: cross-site"; one
    | that imitates a browser opening the URL itself (Sec-Fetch-Site none)
    | is denied each time and never banned either way. On, it also bans
    | every visitor of any page that embeds a probe URL, as long as the
    | page stays up. Leave it off unless such scanners trouble you more
    | than that risk. An internal address is never banned, a manual ban is
    | never replaced, and a client claiming to be a crawler the trusted
    | crawlers stage could not verify is banned for 10 minutes at most.
    |
    | Probes are mostly for paths no route answers, which a route
    | middleware never sees: with "catch_unrouted", the provider appends a
    | small middleware to the global stack. When the router picks a
    | catch-all or fallback route for a probe, it runs the firewall before
    | the route's controller; when no route took a request (a 404), or a
    | route that looks the path up answered 404, it runs it after (only
    | the probes stage, if the firewall already ran on the request). A
    | request a fixed route answered costs it a status read; one a
    | catch-all route takes costs a match of the catalogue. Without it, the stage sees only
    | the requests of the routes behind the shieldon middleware, unless
    | that runs on every request; `shieldon:doctor` says so.
    |
    | Keep the stage below rules.ip, the stored rules and the trusted
    | crawlers, as here: an allowed address and a verified crawler skip
    | it. Allow your own monitors and security scanners before running
    | them against the site.
    |
    */

    'probes' => [
        'catalogue' => DefaultCatalogue::GROUPS,
        'extra' => [
            // 'legacy' => ['/old-admin/', '**/install.php'],
        ],
        'disabled_groups' => [],
        'enabled_groups' => [],
        'patterns' => [],
        'exceptions' => [],
        'ban_seconds' => 86400,
        'ban_after' => 3,
        'ban_window' => 600,
        'ban_cross_site' => false,
        'catch_unrouted' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Challenges
    |--------------------------------------------------------------------------
    |
    | A challenged visitor sees a page with a CAPTCHA. Solving it lifts their
    | temporary ban and starts the filter counts over, so the next request
    | goes through. The form posts to "route.path" and sends the visitor
    | back to the page they asked for.
    |
    | Drivers: "image" (drawn with the GD extension; no third party, keys
    | derived from APP_KEY), "pow" (proof of work: a script in the browser
    | finds a number and submits the form; no third party, nothing to type.
    | It proves the client runs JavaScript, no more: a scripted solver
    | pays almost nothing, and a solved challenge starts the counts over,
    | so only "route.middleware"'s throttle holds such a client back. To
    | stop scrapers, tighten that throttle or use another driver. With a
    | Content-Security-Policy it needs the nonce from
    | Vite::useCspNonce()), "recaptcha" (Google reCAPTCHA v2 checkbox),
    | "recaptcha_v3" (Google's invisible score; a visitor scored under
    | "min_score" has no puzzle to fall back on and keeps seeing "the check
    | failed" until the ban expires, so do not rely on it alone for pages
    | people must reach) and "turnstile" (Cloudflare).
    | Add your own with CaptchaManager::extend(). The providers' scripts
    | must be allowed by your Content-Security-Policy; Shieldon's pages use
    | the nonce from Vite::useCspNonce() when there is one.
    |
    | The image driver needs the GD extension (ext-gd); without it the first
    | challenged visitor gets an error page.
    |
    | The route runs outside the "web" middleware group: it needs no session
    | or CSRF token, and middleware that sets the locale from the session or
    | the user does not run for it, so a page shown after a wrong answer is
    | in the app's default locale. The image, proof-of-work and slider
    | CAPTCHAs allow one try per challenge; "throttle" keeps clients from flooding
    | the providers with verification requests through this route.
    |
    */

    'captcha' => [
        'driver' => env('SHIELDON_CAPTCHA_DRIVER', 'image'),

        'route' => [
            'path' => 'shieldon/challenge',
            'middleware' => ['throttle:10,1'],
        ],

        // Seconds to wait for reCAPTCHA or Turnstile to answer.
        'timeout' => 5,

        'drivers' => [
            'image' => [
                // Null derives a key from APP_KEY.
                'secret' => env('SHIELDON_CAPTCHA_SECRET'),
                'length' => 6,
                // Seconds a visitor has to answer.
                'ttl' => 600,
                'width' => 200,
                'height' => 64,
            ],
            'pow' => [
                // Null derives a key from APP_KEY for this driver alone. Set,
                // the image and slider drivers share it; each signs with its
                // own label.
                'secret' => env('SHIELDON_CAPTCHA_SECRET'),
                // The difficulty, 1000 to 10000000: the browser tries up to
                // this many numbers. Worst case at 250000: about 0.3 seconds
                // in desktop Chrome, 1 to 1.5 on a mid-range phone, about 3
                // on an old low-end one; the average is half of that.
                'max_number' => 250000,
                // Seconds the browser has to solve it and send the form.
                'ttl' => 300,
            ],
            'slider' => [
                // Null derives a key from APP_KEY for this driver alone. Set,
                // the other self-hosted drivers share it, each with its own
                // label. Easier than the image driver on touch screens, no
                // stronger: a script finds the gap in the picture, and the
                // drag checks are made by the browser. The challenge route's
                // throttle and the miss limit below hold scripts back.
                'secret' => env('SHIELDON_CAPTCHA_SECRET'),
                // The picture, 200 to 640 by 100 to 400 pixels, and the side
                // of the piece, 30 to 80. The page scales it down to fit.
                'width' => 320,
                'height' => 160,
                'piece_size' => 50,
                // Pixels the piece may be off, 1 to 10.
                'tolerance' => 4,
                // Seconds the visitor has, and the shortest drag accepted in
                // milliseconds.
                'ttl' => 300,
                'min_duration' => 300,
                // Pictures to cut the puzzle from (absolute paths to JPEG,
                // PNG, GIF or WebP files of at most 12 megapixels; about
                // twice the puzzle's size is plenty), cropped to fit; empty
                // draws one. Photos are sent as JPEG when GD has it.
                'backgrounds' => [],
                // Where the backgrounds' scaled copies are kept, so each is
                // decoded once per server rather than once per request;
                // null keeps them for one process only. Made by the first
                // page served, never by Artisan: the web server's user must
                // be able to write it. shieldon:doctor warns when it cannot.
                // Empty it after changing "backgrounds".
                'cache_path' => storage_path('framework/cache/shieldon'),
                // Answers a client (an IPv4 address or an IPv6 network of
                // "ipv6_prefix" bits) may get wrong before it must wait up
                // to "miss_window" seconds; each answer takes a try as it
                // arrives. A blind guess passes about 5% of tries at the
                // defaults, so a script gets about one window in six.
                // Everyone behind one address counts as one client: one
                // person on a carrier's NAT, an office or a school network
                // who misses that often makes everyone challenged there
                // wait. Raise "max_misses", shorten "miss_window", set
                // "max_misses" to 0 to turn the limit off (a blind guess
                // then passes about 5% of every try, held back only by the
                // route's throttle), or choose another driver for a site
                // with many visitors behind shared addresses.
                'max_misses' => 3,
                'miss_window' => 600,
            ],
            'recaptcha' => [
                'site_key' => env('RECAPTCHA_SITE_KEY'),
                'secret_key' => env('RECAPTCHA_SECRET_KEY'),
            ],
            'recaptcha_v3' => [
                'site_key' => env('RECAPTCHA_SITE_KEY'),
                'secret_key' => env('RECAPTCHA_SECRET_KEY'),
                'min_score' => 0.5,
                'action' => 'shieldon_challenge',
            ],
            'turnstile' => [
                'site_key' => env('TURNSTILE_SITE_KEY'),
                'secret_key' => env('TURNSTILE_SECRET_KEY'),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    |
    | The challenge, rejection and queue pages are Blade views in the
    | "shieldon" namespace; publish them (and the translations: en, zh_TW,
    | zh_CN, ja) to change them:
    |
    |     php artisan vendor:publish --tag=shieldon-views
    |     php artisan vendor:publish --tag=shieldon-lang
    |
    | Clients that expect JSON get {"message", "action"} instead, plus
    | "retry_after" (seconds; also a Retry-After header) or a queue
    | "position" when they apply. Retry-After is sent with the 403 pages
    | too, on purpose: a temporary ban ends, and it is the header clients
    | already read for "come back later". For a visitor who just tripped a
    | filter it is the length of the temporary ban, not the filter window.
    |
    | "contact_url" adds a link for people blocked by mistake (an http(s) or
    | mailto URL, or a path; anything else is left out and logged). "show_reason" adds the reason code, such as
    | "minutely_limit", to pages and JSON: useful for support, but it tells
    | a scraper which limit it hit.
    |
    */

    'pages' => [
        'contact_url' => env('SHIELDON_CONTACT_URL'),
        'show_reason' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin panel
    |--------------------------------------------------------------------------
    |
    | A dashboard, the stored rules, the logs and the settings edited at run
    | time, at "path" (https://your-app.test/shieldon by default) and its
    | JSON API under "path"/api. Publish its built files first; repeat this
    | after every upgrade (the panel says when they are out of date):
    |
    |     php artisan vendor:publish --tag=shieldon-assets --force
    |
    | No one gets in without signing in, in any environment. "auth" picks
    | how:
    |
    |   "shieldon"  Shieldon's own accounts and login page ("path"/login),
    |               apart from the app's users. Create the first Owner with
    |               "php artisan shieldon:admin create"; Owners add the
    |               others on the Users screen. A sign-in ends after
    |               "session_minutes" without a request.
    |   "gate"      The app's signed-in users the "viewShieldon" gate allows
    |               (for single sign-on). Define it in a service provider's
    |               boot() method:
    |
    |                   Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
    |
    |               Every permission is then granted, unless the app defines
    |               the gate "shieldon:<resource>:<action>" for it, such as
    |               "shieldon:rules:delete". Until viewShieldon is defined,
    |               no one gets in. The Users and Account screens are off:
    |               the app keeps its users and their second factor, and
    |               sudo mode too: the panel does not ask for the password
    |               again before a sensitive change. Guard those
    |               permissions with "shieldon:<resource>:<action>" gates
    |               if they need a recent confirmation (see
    |               docs/3.x/panel-accounts.md).
    |
    | "middleware" must start a session and check the CSRF token, as "web"
    | does: the API is called with the session's cookie, so without the
    | token check another site could ban addresses in your name. In gate
    | mode only, add your authentication middleware ("auth") to send
    | guests to the app's login page instead of a 403; in "shieldon" mode
    | leave it out, or the app's login comes before the panel's own.
    |
    | "path" must not be empty (the panel would take the app's home page);
    | set "enabled" to false to turn it off. "dashboard_days" is how many
    | days the dashboard counts, 1 to 90. Every panel response forbids being
    | shown in a frame (X-Frame-Options and CSP frame-ancestors).
    |
    | "logo" replaces the Shieldon logo at the top left of the panel: a URL
    | (https://...) or a path under public/ (images/logo.svg), shown in a
    | box 40 pixels high. A logo uploaded on the Settings screen (PNG, JPEG,
    | WebP or SVG, at most 256 KB, kept in the "files" table) wins over it.
    |
    */

    'panel' => [
        'enabled' => env('SHIELDON_PANEL_ENABLED', true),
        'path' => env('SHIELDON_PANEL_PATH', 'shieldon'),
        'domain' => env('SHIELDON_PANEL_DOMAIN'),
        'middleware' => ['web'],
        'auth' => env('SHIELDON_PANEL_AUTH', 'shieldon'),
        'session_minutes' => (int) env('SHIELDON_PANEL_SESSION_MINUTES', 30),
        'dashboard_days' => 7,
        'logo' => env('SHIELDON_PANEL_LOGO'),
    ],

    /*
    |--------------------------------------------------------------------------
    | REST API
    |--------------------------------------------------------------------------
    |
    | The REST API under {panel.path}/api/v1, for scripts and agents. It
    | takes an API key in the Authorization header ("Bearer shd_..."), made
    | on the panel's API keys screen by a signed-in account: no session, no
    | cookie, no CSRF token. A key holds scopes the account holds itself
    | (read-only unless more are ticked) and never more than the account
    | holds on each request: a key stops working when its account is
    | deleted, and loses a scope the moment the account does. Keys belong
    | to the panel's own accounts, so the API is off in gate mode. The
    | OpenAPI 3.1 document is at {panel.path}/api/v1/openapi.json.
    |
    | "key_days" is how long a new key lasts unless its maker picks another
    | length, at most "max_key_days"; only Owners may make a key that never
    | expires. "rate_limit" is how many requests a key may send a minute
    | unless it was given its own limit, at most "max_rate_limit".
    | "bans_per_hour" is how many bans a key may make in an hour unless it
    | was given its own limit (0 to 1000), on this API and the MCP server
    | alike. "middleware" runs before the key is checked (the panel's "web" group
    | is not used: the API is stateless).
    |
    */

    'api' => [
        'enabled' => env('SHIELDON_API_ENABLED', true),
        'key_days' => 90,
        'max_key_days' => 365,
        'rate_limit' => 60,
        'max_rate_limit' => 1000,
        'bans_per_hour' => 20,
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP server for AI agents
    |--------------------------------------------------------------------------
    |
    | An MCP (Model Context Protocol) server at {panel.path}/mcp, so an AI
    | agent such as Claude Code can read the dashboard, the logs and the
    | rules, explain why an address was blocked, and ban, unban or sync
    | the edge firewalls. It needs the laravel/mcp package:
    |
    |     composer require laravel/mcp
    |
    | Without it, or with "enabled" false, there is no /mcp endpoint. The
    | agent signs in with an API key ("Authorization: Bearer shd_..."), and
    | each tool needs the key's scope for it, as the REST API does. Every
    | write tool takes "dry_run" to see what it would do. A key made with
    | "writes need approval" turns each write into a request a person
    | approves or rejects on the panel's Approvals screen; one still
    | pending after "approval_minutes" expires. Whatever the key, no ban
    | ever reaches an allowed address, one in edge.never_block, a verified
    | search engine crawler or a private or reserved range, and a key bans
    | at most its own limit an hour (api.bans_per_hour unless it was given
    | one). shieldon:prune deletes requests decided or expired more than
    | "approval_retention_days" ago. See docs/3.x/mcp.md.
    |
    */

    'mcp' => [
        'enabled' => env('SHIELDON_MCP_ENABLED', true),
        'approval_minutes' => 1440,
        'approval_retention_days' => 30,
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings edited at run time
    |--------------------------------------------------------------------------
    |
    | Some options can be changed without a deploy, from the admin panel or
    | with Shieldon::updateSettings(): the lists of the rules, the filter
    | limits and windows, bans and escalation, the CAPTCHA driver, the page
    | options, the log retention, the notification events and the edge
    | firewalls (see Shieldon\Core\Settings\SettingsSchema for the exact
    | keys). A stored value replaces the one in this file; forgetting it
    | brings this file's value back. The stage list, connections, routes
    | and every credential but the edge firewalls' are only ever read from
    | this file.
    |
    | Stored settings are read from the "settings" table once and cached in
    | this cache store (null for the default store) for "cache_ttl" seconds
    | (0 reads the table on every request); a change writes the new settings
    | into the cache at once, so servers sharing the store see them on their
    | next request; with a store that is not shared (file), the other
    | servers see a change when their cache expires. Under Octane a worker
    | keeps the settings it started with until it restarts. The refreshed
    | edge ranges (trusted_proxies) are cached here the same way.
    |
    | Every request through the shieldon middleware needs these settings,
    | whatever the stages: until the "settings" table exists, or while the
    | cache has expired and the database is down, those requests fail
    | instead of going through unchecked, and so does a stored value edited
    | by hand that does not fit. Setting "enabled" to false skips Shieldon
    | without reading them. php artisan shieldon:doctor checks the table.
    |
    */

    'settings' => [
        'cache_store' => null,
        'cache_ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Logs
    |--------------------------------------------------------------------------
    |
    | Every blocked request is written to the "logs" table by a queued job,
    | never while the visitor waits, so run a queue worker. On the "sync"
    | connection the write happens during the request after all. "queue"
    | picks the connection and queue (null for the defaults). During an
    | attack that is one job per blocked request: give it a queue of its own
    | if your other jobs must not wait behind it.
    |
    | "retention_days" is how long shieldon:prune keeps entries (null keeps
    | them forever). Schedule it in routes/console.php, on one server when
    | there are several (docs/3.x/several-servers.md):
    |
    |     Schedule::command('shieldon:prune')->daily()->onOneServer();
    |
    */

    'logs' => [
        'enabled' => env('SHIELDON_LOGS_ENABLED', true),
        'retention_days' => 30,
        'queue' => [
            'connection' => env('SHIELDON_QUEUE_CONNECTION'),
            'name' => env('SHIELDON_QUEUE'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | Who changed what: every change made in the admin panel (rules,
    | settings and edge credentials, the edge blocklists and ranges, the
    | logo, accounts and second factors), by shieldon:admin, shieldon:ban
    | and shieldon:unban, and every sign-in, failed or not. Accounts with
    | audit:view read it on the panel's Audit page. Secrets are never
    | recorded: a credential shows only as set, cleared or forgotten.
    |
    | "retention_days" is how long shieldon:prune keeps entries (null keeps
    | them forever). Keep it as long as your own policy on access records
    | asks.
    |
    */

    'audit' => [
        'retention_days' => 365,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Laravel Notifications sent to "routes" when one of "events" happens:
    |
    |   ban_escalated  a temporary ban became permanent (escalation, above)
    |   temporary_ban  a challenged visitor was banned for a while; on a busy
    |                  site this is frequent
    |   manual_ban     an administrator banned an address
    |   honeypot_ban   a client requested a decoy URL and was banned (see
    |                  "honeypot" above)
    |   probe_ban      a client kept probing for paths scanners try and was
    |                  banned (see "probes" above); frequent on any site
    |                  reachable from the internet, so off by default
    |   stage_ban      a stage of your own denied a visitor and asked for a
    |                  ban (Verdict::deny(ban: ...))
    |   approval_requested
    |                  an API key whose writes need a person's approval asked
    |                  for one (ban, unban, edge sync) through the MCP server;
    |                  the alert links to the panel's Approvals page, since
    |                  the request expires if nobody decides it
    |
    | The ban names are the values of Shieldon\Core\Enums\AlertKind, and the
    | message keys in lang/<locale>/notifications.php are those of
    | Shieldon\Core\Alerts\AlertComposer::MESSAGES, so plain PHP alerts and
    | these notifications share one list of names. approval_requested and
    | its "approval" messages are Laravel's own: approvals are a panel
    | feature. It is not throttled: a key may have 50 requests waiting at
    | once, and one decided or expired frees its place.
    |
    | "routes" maps a channel to its route. Built in:
    |
    |   mail      an address, or a list of them
    |   slack     an incoming webhook URL (https://hooks.slack.com/...)
    |   discord   a webhook URL (https://discord.com/api/webhooks/...)
    |   telegram  a bot's "token" (from @BotFather) and the "chat_id" to post
    |             to (a number or a string); "api_base" points at your own
    |             Bot API server
    |
    | Webhook URLs and bot tokens are secrets: keep them in .env, as below.
    | They are read from here when an alert is sent, never stored in the
    | queue or the database, and never shown in errors or logs. Other
    | channels work too: add the channel's route here and set
    | "notification" to your subclass of
    | Shieldon\Laravel\Notifications\FirewallAlert with its to<Channel>()
    | method. Nothing is sent while "routes" is empty. Check them all with
    | "php artisan shieldon:alert-test".
    |
    | "throttle" keeps a flood of bans from flooding the routes: one alert
    | of each kind per "window" seconds (null or 0, which
    | SHIELDON_NOTIFY_THROTTLE_WINDOW=null or =0 gives, sends every alert;
    | an empty value is the default), then one summary, "N more bans during
    | this period", queued for the end of the window. The count lives in
    | the counters' cache store, so every worker shares it. A summary
    | nobody sent is kept for "lookback" windows. On a sync queue
    | connection no job is queued for it: the next ban of its kind sends
    | it, if one comes within the lookback.
    | Windows follow the clock (10:00, 10:10, ...), not the first ban.
    | Changing the window drops the summaries still waiting. On SQS, which
    | delays a job by 15 minutes at most, keep the window that short.
    |
    | Notifications are queued on "queue" (null for the defaults) and
    | written in "locale" (null for the app's current locale; set it if a
    | middleware switches the locale per visitor). The webhooks wait
    | "timeout" seconds for an answer.
    |
    */

    'notifications' => [
        'events' => ['ban_escalated', 'approval_requested'],
        'routes' => [
            'mail' => env('SHIELDON_NOTIFY_MAIL'),
            'slack' => env('SHIELDON_NOTIFY_SLACK_WEBHOOK'),
            'discord' => env('SHIELDON_NOTIFY_DISCORD_WEBHOOK'),
            'telegram' => [
                'token' => env('SHIELDON_NOTIFY_TELEGRAM_TOKEN'),
                'chat_id' => env('SHIELDON_NOTIFY_TELEGRAM_CHAT_ID'),
                'api_base' => env('SHIELDON_NOTIFY_TELEGRAM_API_BASE'),
            ],
        ],
        'throttle' => [
            'window' => env('SHIELDON_NOTIFY_THROTTLE_WINDOW', 600),
            'lookback' => 6,
        ],
        'timeout' => 5,
        'notification' => FirewallAlert::class,
        'locale' => null,
        'queue' => [
            'connection' => env('SHIELDON_QUEUE_CONNECTION'),
            'name' => env('SHIELDON_QUEUE'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Edge firewalls
    |--------------------------------------------------------------------------
    |
    | Push the permanent bans (manual bans and escalated ones; temporary
    | bans never) to an edge firewall, so those clients are dropped before
    | they reach the server: a Cloudflare IP list, AWS WAF IP sets, Google
    | Cloud Armor address groups or an Azure WAF policy. Set up each
    | provider as docs/3.x/edge-firewalls.md says, then list it in "drivers"
    | (cloudflare, aws, google or gcp, azure:
    | SHIELDON_EDGE_DRIVERS=cloudflare,aws). Nothing is pushed while
    | "drivers" is empty.
    |
    | The sync reconciles: each run diffs the bans against what the
    | provider holds and applies the difference, so a failed run, an
    | outage, an unban, an expired ban or a hand edit at the provider is
    | put right by the next one. Shieldon owns the list it is given and
    | removes anything it did not put there. Schedule it, once for all your
    | servers (onOneServer() needs a default cache store every server
    | shares, such as redis, memcached or database; docs/3.x/several-servers.md):
    |
    |     Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
    |
    | and, with "sync_on_change", a ban, an unban or a change to the allow
    | list also queues a sync after "delay" seconds (one job for a burst
    | of bans) on "queue". Run a queue worker: on the sync connection the
    | request that bans waits for the provider. Runs take a lock in
    | "lock_store" (null for the default cache store), so the job and the
    | command never run at once; behind a load balancer it must be a store
    | every server shares (redis, memcached or database), not file.
    |
    | Never pushed: private and other special-purpose ranges, the IP allow
    | list, crawlers TrustedBotRule verified ("skip_trusted_bots") and the
    | addresses in "never_block": list your servers, load balancers and
    | office there. At most "max_entries" bans go to each provider, the
    | most recent first; keep it within the provider's limit
    | (docs/3.x/edge-firewalls.md).
    | "dry_run" makes every run only report what it would change, as
    | shieldon:edge-sync --dry-run does.
    |
    | Everything here but "delay", "timeout", "lock_store" and "queue" can
    | also be set on the panel's Edge firewalls page, without a deploy: a
    | value saved there replaces the one here, and "Use config value"
    | brings this one back. Credentials are secrets: keep them in .env, as
    | below, or enter them on that page, which stores them encrypted with
    | APP_KEY (after rotating APP_KEY, list the old key in
    | APP_PREVIOUS_KEYS or enter them again). They are never shown in
    | errors, logs, the panel or the queue. "timeout" is how long
    | each API call may take. php artisan shieldon:doctor --edge checks
    | that each provider answers with the permissions it needs.
    |
    */

    'edge' => [
        'drivers' => env('SHIELDON_EDGE_DRIVERS', ''),
        'dry_run' => env('SHIELDON_EDGE_DRY_RUN', false),
        'max_entries' => env('SHIELDON_EDGE_MAX_ENTRIES', 1000),
        'never_block' => [],
        'skip_trusted_bots' => true,
        'sync_on_change' => true,
        'delay' => 10,
        'timeout' => 10,
        'lock_store' => null,
        'queue' => [
            'connection' => env('SHIELDON_QUEUE_CONNECTION'),
            'name' => env('SHIELDON_QUEUE'),
        ],
        'providers' => [
            'cloudflare' => [
                'api_token' => env('SHIELDON_EDGE_CLOUDFLARE_API_TOKEN'),
                'account_id' => env('SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID'),
                'list_id' => env('SHIELDON_EDGE_CLOUDFLARE_LIST_ID'),
            ],
            'aws' => [
                'access_key_id' => env('SHIELDON_EDGE_AWS_ACCESS_KEY_ID'),
                'secret_access_key' => env('SHIELDON_EDGE_AWS_SECRET_ACCESS_KEY'),
                'session_token' => env('SHIELDON_EDGE_AWS_SESSION_TOKEN'),
                'region' => env('SHIELDON_EDGE_AWS_REGION'),
                // REGIONAL, or CLOUDFRONT (IP sets in us-east-1).
                'scope' => env('SHIELDON_EDGE_AWS_SCOPE', 'REGIONAL'),
                'ipv4_set_name' => env('SHIELDON_EDGE_AWS_IPV4_SET_NAME'),
                'ipv4_set_id' => env('SHIELDON_EDGE_AWS_IPV4_SET_ID'),
                'ipv6_set_name' => env('SHIELDON_EDGE_AWS_IPV6_SET_NAME'),
                'ipv6_set_id' => env('SHIELDON_EDGE_AWS_IPV6_SET_ID'),
            ],
            'google' => [
                // The service account's JSON key, or the path of its file.
                'credentials' => env('SHIELDON_EDGE_GOOGLE_CREDENTIALS'),
                'project_id' => env('SHIELDON_EDGE_GOOGLE_PROJECT_ID'),
                'location' => env('SHIELDON_EDGE_GOOGLE_LOCATION', 'global'),
                'ipv4_group' => env('SHIELDON_EDGE_GOOGLE_IPV4_GROUP'),
                'ipv6_group' => env('SHIELDON_EDGE_GOOGLE_IPV6_GROUP'),
            ],
            'azure' => [
                'tenant_id' => env('SHIELDON_EDGE_AZURE_TENANT_ID'),
                'client_id' => env('SHIELDON_EDGE_AZURE_CLIENT_ID'),
                'client_secret' => env('SHIELDON_EDGE_AZURE_CLIENT_SECRET'),
                'subscription_id' => env('SHIELDON_EDGE_AZURE_SUBSCRIPTION_ID'),
                'resource_group' => env('SHIELDON_EDGE_AZURE_RESOURCE_GROUP'),
                'policy_name' => env('SHIELDON_EDGE_AZURE_POLICY_NAME'),
                // front_door or application_gateway.
                'policy_type' => env('SHIELDON_EDGE_AZURE_POLICY_TYPE', 'front_door'),
                // SocketAddr (Front Door's default; read X-Azure-SocketIP) or RemoteAddr.
                'match_variable' => env('SHIELDON_EDGE_AZURE_MATCH_VARIABLE'),
                'ipv6' => env('SHIELDON_EDGE_AZURE_IPV6', false),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies behind an edge network
    |--------------------------------------------------------------------------
    |
    | Behind Cloudflare, Amazon CloudFront, Google's load balancer or Azure
    | Front Door, the connection comes from the edge, not the client. Name
    | the edge in "preset" (cloudflare, aws, google or azure) and Shieldon
    | reads the client's address from the edge's header (CF-Connecting-IP,
    | X-Forwarded-For, X-Forwarded-For, X-Azure-SocketIP), but only when
    | the connection comes from the edge's published ranges or "proxies".
    | Null leaves it to Laravel's TrustProxies (Request::ip()).
    |
    | Add to "proxies" whatever sits between the edge and PHP: an AWS
    | Application Load Balancer's subnet, a reverse proxy on the server.
    | The edge's ranges ship with Shieldon and change from time to time;
    | "php artisan shieldon:edge-ranges" stores the provider's current list
    | in the "files" table, where every server reads the same copy (cached
    | like the settings). Schedule it weekly, on one server:
    |
    |     Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
    |
    | They are never fetched on a request. This covers Shieldon only: the
    | rest of the app still reads Request::ip(), so configure TrustProxies
    | as well (docs/3.x/edge-firewalls.md).
    |
    */

    'trusted_proxies' => [
        'preset' => env('SHIELDON_TRUSTED_PROXY_PRESET'),
        'proxies' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | Stored rules, logs and settings live in these tables, the admin
    | panel's accounts in "users", its audit log in "audit", its API keys
    | in "api_keys", the agents' requests waiting for approval in
    | "approvals", the components built on its Rule components page in
    | "components", and its custom logo, its two-factor policy and the
    | refreshed edge ranges in "files". Create them with "php artisan
    | migrate" before enabling the middleware, and run it again after
    | upgrading Shieldon: it runs the package's migrations where Composer
    | put them, so there is nothing to publish.
    |
    | "migrations" false leaves them out of "php artisan migrate", for an app
    | that runs its own. Publishing them (vendor:publish
    | --tag=shieldon-migrations) is only for changing them: the package's
    | copy of each one published is skipped, and the published copy runs
    | instead. Publish before the first migrate; copies published after it
    | carry new timestamps and would create the tables again.
    |
    | The default stages read the rules table on every request, so until it
    | exists every request fails with a database error. A database outage
    | fails the same way: the firewall does not let requests through
    | unchecked. "connection" is a connection from config/database.php, null
    | for the default one. Table names may only use letters, digits and
    | underscores. The migration creates the tables under the names set
    | here when it runs: after changing a name, rename the table or roll
    | the migration back and run it again.
    |
    */

    'database' => [
        'connection' => env('SHIELDON_DB_CONNECTION'),
        'migrations' => true,
        'tables' => [
            'rules' => 'shieldon_rules',
            'logs' => 'shieldon_logs',
            'settings' => 'shieldon_settings',
            'files' => 'shieldon_files',
            'users' => 'shieldon_users',
            'audit' => 'shieldon_audit',
            'api_keys' => 'shieldon_api_keys',
            'approvals' => 'shieldon_approvals',
            'components' => 'shieldon_components',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Counters
    |--------------------------------------------------------------------------
    |
    | The filters and the trusted bot lookup budgets count in this Laravel
    | cache store (null for the default store). It must be shared by every
    | worker that serves the site: redis, memcached or database, or file on
    | a single server. Behind a load balancer a file store counts on each
    | server apart, so a client spreading its requests over the servers
    | slips under the limits (docs/3.x/several-servers.md). The array store forgets
    | everything after each request, so under PHP-FPM nothing would ever
    | trip.
    |
    | To keep counters somewhere else, bind your own
    | Shieldon\Core\Contracts\CounterStore in a service provider.
    |
    */

    'counters' => [
        'cache_store' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | DNS
    |--------------------------------------------------------------------------
    |
    | Reverse and forward lookups for the rDNS and trusted bot rules are
    | cached in this cache store (null for the default store), answers for
    | "cache_ttl" seconds and "no record" for "negative_cache_ttl" seconds.
    | A lookup that times out also counts as "no record", so keep the
    | negative TTL short or a real crawler stays locked out that long.
    |
    | Lookups use the system resolver and block for its timeout. The cache
    | is per address; see the trusted_bots and rdns notes above for how a
    | client rotating addresses is kept from tying up workers.
    |
    */

    'dns' => [
        'cache_store' => null,
        'cache_ttl' => 3600,
        'negative_cache_ttl' => 300,
    ],

];
