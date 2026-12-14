<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <strong>Italiano</strong> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Un firewall per applicazioni web in PHP, con integrazione di prima classe per Laravel.

Shieldon esamina ogni richiesta prima che raggiunga la tua applicazione. Nega gli
indirizzi e i crawler indesiderati, verifica i motori di ricerca tramite DNS,
conta la velocità e le anomalie di navigazione di ciascun client e mostra un
CAPTCHA a quelli che sembrano script automatizzati. Un visitatore che lo risolve
continua a navigare; uno script che insiste può essere bannato in modo
permanente. Un pannello di amministrazione mostra ciò che è stato bloccato e ti
permette di modificare regole e limiti senza effettuare un deploy.

La logica decisionale è puro PHP (`Shieldon\Core`) senza dipendenze da
framework, quindi funziona anche in WordPress o in qualsiasi applicazione PHP.
Laravel dispone di middleware, configurazione, migrazioni, comandi Artisan,
eventi, notifiche, logging in coda e del pannello di amministrazione
(`Shieldon\Laravel`).

![La dashboard del pannello di amministrazione di Shieldon: richieste negate, sottoposte a sfida e accodate negli ultimi 7 giorni, richieste bloccate al giorno, regole attive e configurazione.](../docs/images/panel-dashboard.png)

## Come difende

![I livelli di Shieldon: le richieste attraversano la blocklist edge (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) che scarta i client bannati, poi un livello server opzionale con fail2ban, quindi il middleware firewall della tua app PHP e la pipeline di ispezione che restituisce consenti, nega 403, sfida CAPTCHA o coda 503; i ban temporanei restano nell'app mentre i ban permanenti (per escalation, disattivata per impostazione predefinita) e i ban manuali vengono inviati all'edge e scritti in un log per fail2ban.](../docs/images/layers.svg)

Ogni richiesta attraversa una pipeline di fasi nella tua applicazione. Le regole
decidono in base all'aspetto della richiesta, i filtri in base al comportamento
del client. Un client sospetto riceve un CAPTCHA e un ban temporaneo; uno che
continua viene bannato definitivamente, e i ban permanenti vengono inviati al tuo
firewall edge in modo che il client venga scartato prima ancora di raggiungere il
server. Su un singolo server senza un edge davanti, [fail2ban](../docs/it/3.x/fail2ban.md)
può invece bloccarli direttamente sul firewall del server stesso. Consulta
[Come funziona](../docs/it/3.x/how-it-works.md).

## Funzionalità

- **[Regole](../docs/it/3.x/how-it-works.md)**: liste di indirizzi IP consentiti
  e negati, ban salvati, user agent, header e DNS inverso.
- **[Crawler attendibili](../docs/it/3.x/how-it-works.md)**: Google, Bing e
  altri verificati tramite DNS; gli impostori vengono bloccati.
- **[Filtri comportamentali](../docs/it/3.x/how-it-works.md)**: frequenza delle
  richieste, un cookie JavaScript, referer, sessioni per client e visitatori
  online.
- **[CAPTCHA](../docs/it/3.x/captcha.md)**: immagine, proof of work o puzzle a
  scorrimento senza terze parti, oppure reCAPTCHA e Turnstile.
- **[Honeypot](../docs/it/3.x/honeypot.md)**: URL esca nascosti nel tuo
  JavaScript bannano gli scanner che li richiedono.
- **[Sonde degli scanner](../docs/it/3.x/scanner-probes.md)**: `/.env`,
  `/wp-login.php` e gli altri percorsi cercati dagli scanner vengono negati, e
  uno scanner che insiste viene bannato.
- **[Componenti delle regole](../docs/it/3.x/rule-components.md)**: riordina e
  attiva o disattiva le fasi, e crea le tue regole direttamente nel pannello.
- **[Firewall edge](../docs/it/3.x/edge-firewalls.md)**: ban permanenti inviati
  a Cloudflare, AWS WAF, Google Cloud Armor o Azure WAF.
- **[Avvisi](../docs/it/3.x/alerts.md)**: email, Slack, Discord e Telegram, con
  protezione dai flood.
- **[Pannello di amministrazione](../docs/it/3.x/admin-panel.md)**: dashboard,
  regole, log, impostazioni, registro di audit e controllo di integrità, con
  [account, ruoli e autenticazione a due fattori](../docs/it/3.x/panel-accounts.md).
- **[API REST](../docs/it/3.x/api.md)** e **[server MCP](../docs/it/3.x/mcp.md)**:
  script e agenti IA operano tramite chiavi API, con approvazioni e limiti
  rigidi per gli agenti.
- **[Più server](../docs/it/3.x/several-servers.md)**: archivi condivisi, una
  sola sincronizzazione pianificata, nessuno stato per singolo server.
- **[Senza Laravel](../docs/it/3.x/without-laravel.md)**: lo stesso firewall in
  PHP puro o WordPress.

## Requisiti

- PHP 8.2 o successivo.
- Laravel 12 o 13 per l'integrazione con Laravel (Laravel 13 richiede PHP 8.3).
- Un database (MySQL, MariaDB, PostgreSQL o SQLite) e uno store di cache
  condiviso tra tutti i worker per i contatori (Redis, Memcached o il database;
  lo store su file su un singolo server).
- L'estensione GD per il CAPTCHA a immagine predefinito.

[Installazione](../docs/it/3.x/installation.md) contiene tutti i dettagli.

## Avvio rapido

Installa il pacchetto, pubblica i file e crea le tabelle:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Esegui la migrazione prima di abilitare il middleware: il firewall legge le sue
tabelle a ogni richiesta e blocca per sicurezza in loro assenza (fail-closed).
Poi proteggi l'intero sito aggiungendo il middleware al gruppo `web` in
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Dietro una CDN o un load balancer, informa prima Shieldon
(`SHIELDON_TRUSTED_PROXY_PRESET` per un edge come Cloudflare, `TrustProxies` di
Laravel per un load balancer), altrimenti ogni visitatore apparirà con
l'indirizzo del proxy e il proxy stesso verrà bannato; consulta
[Installazione](../docs/it/3.x/installation.md).

Avvia un queue worker, poiché le richieste bloccate vengono registrate tramite
job in coda:

```bash
php artisan queue:work
```

e pianifica la pulizia in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Crea il primo account del pannello di amministrazione, verifica la
configurazione e accedi su `/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[Installazione](../docs/it/3.x/installation.md) illustra ogni passaggio nel
dettaglio.

## Documentazione

L'[indice della documentazione](../docs/it/3.x/README.md) descrive ogni
documento ed elenca i documenti di progettazione per i collaboratori.

- **Per iniziare:** [Installazione](../docs/it/3.x/installation.md),
  [Come funziona](../docs/it/3.x/how-it-works.md),
  [Configurazione](../docs/it/3.x/configuration.md).
- **Protezione:** [Componenti delle regole](../docs/it/3.x/rule-components.md),
  [Honeypot](../docs/it/3.x/honeypot.md),
  [Sonde degli scanner](../docs/it/3.x/scanner-probes.md),
  [Bannare richieste dirette ad altri siti](../docs/it/3.x/cross-site-bans.md),
  [Il cookie JavaScript](../docs/it/3.x/javascript-cookie.md),
  [Driver CAPTCHA](../docs/it/3.x/captcha.md).
- **Operazioni:** [Avvisi](../docs/it/3.x/alerts.md),
  [Firewall edge](../docs/it/3.x/edge-firewalls.md),
  [Blocco sul server con fail2ban](../docs/it/3.x/fail2ban.md),
  [Esecuzione su più server](../docs/it/3.x/several-servers.md),
  [Limitazioni note](../docs/it/3.x/known-limitations.md).
- **Pannello di amministrazione e automazione:** [Pannello di amministrazione](../docs/it/3.x/admin-panel.md),
  [Account del pannello](../docs/it/3.x/panel-accounts.md),
  [API REST](../docs/it/3.x/api.md), [Agenti IA e MCP](../docs/it/3.x/mcp.md),
  [Comandi Artisan e facade](../docs/it/3.x/artisan.md).
- **Oltre Laravel:** [Estensione](../docs/it/3.x/extending.md),
  [Senza Laravel](../docs/it/3.x/without-laravel.md).

## Aggiornamento dalla 2.x

La versione 3.0 è una riscrittura completa. [UPGRADE.md](../UPGRADE.md) elenca
cosa è cambiato e come migrare un'installazione 2.x, a partire da
`php artisan shieldon:migrate-config`.
[CHANGELOG.md](../CHANGELOG.md) elenca le modifiche per ciascuna release.

## Autore

Creato da **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Italiano)](https://terryl.in/it/blog) · [X (@terrylinooo)](https://x.com/terrylinooo)

## Licenza

MIT. Consulta [LICENSE](../LICENSE).
