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
  <strong>Deutsch</strong> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Eine Web Application Firewall für PHP mit erstklassiger Laravel-Integration.

Shieldon prüft jede Anfrage, noch bevor sie Ihre Anwendung erreicht. Sie blockiert
unerwünschte Adressen und Crawler, verifiziert Suchmaschinen per DNS, zählt, wie
schnell und wie ungewöhnlich sich jeder Client bewegt, und zeigt verdächtigen
Skripten ein CAPTCHA an. Wer das Rätsel löst, kann normal weitersurfen; ein
Skript, das weiter angreift, kann dauerhaft gesperrt werden. Ein Admin-Panel
zeigt, was blockiert wurde, und ermöglicht es Ihnen, Regeln und Limits ohne
Deployment anzupassen.

Die Entscheidungslogik besteht aus reinem PHP (`Shieldon\Core`) ohne
Framework-Abhängigkeit, sodass sie auch in WordPress oder jeder anderen
PHP-Anwendung läuft. Für Laravel stehen Middleware, Konfiguration, Migrationen,
Artisan-Befehle, Events, Benachrichtigungen, Queue-basiertes Logging und das
Admin-Panel (`Shieldon\Laravel`) bereit.

![Das Dashboard des Shieldon-Admin-Panels: abgelehnte, mit Challenge versehene und in die Warteschlange gestellte Anfragen der letzten 7 Tage, blockierte Anfragen pro Tag, aktive Regeln und die Einrichtung.](../docs/images/panel-dashboard.png)

## So funktioniert der Schutz

![Die Schichten von Shieldon: Anfragen passieren zunächst die Edge-Blockliste (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), die gesperrte Clients verwirft, danach optional eine Server-Schicht mit fail2ban, anschließend die Firewall-Middleware und Prüfpipeline Ihrer PHP-App, die Zulassen, Ablehnen 403, CAPTCHA-Challenge oder Warteschlange 503 zurückgibt; ablaufende Sperren bleiben in der App, während dauerhafte Sperren (durch Eskalation, standardmäßig deaktiviert) und manuelle Sperren an das Edge übertragen und für fail2ban in ein Log geschrieben werden.](../docs/images/layers.svg)

Jede Anfrage durchläuft eine Pipeline aus Phasen in Ihrer Anwendung. Regeln
entscheiden anhand der Merkmale der Anfrage, Filter anhand des Verhaltens des
Clients. Ein verdächtiger Client erhält ein CAPTCHA und eine temporäre Sperre;
wer weitermacht, wird dauerhaft gesperrt, und dauerhafte Sperren werden an Ihre
Edge-Firewall übertragen, sodass der Client verworfen wird, noch bevor er den
Server erreicht. Auf einem einzelnen Server ohne vorgeschaltetes Edge kann
stattdessen [fail2ban](../docs/de/3.x/fail2ban.md) den Client direkt an der
servereigenen Firewall blockieren. Siehe
[Funktionsweise](../docs/de/3.x/how-it-works.md).

## Funktionen

- **[Regeln](../docs/de/3.x/how-it-works.md)**: IP-Positiv- und Negativlisten,
  gespeicherte Sperren, User-Agents, Header und Reverse-DNS.
- **[Vertrauenswürdige Crawler](../docs/de/3.x/how-it-works.md)**: Google, Bing
  und weitere per DNS verifiziert; Nachahmer werden abgelehnt.
- **[Verhaltensfilter](../docs/de/3.x/how-it-works.md)**: Anfrageraten, ein
  JavaScript-Cookie, der Referer, Sitzungen pro Client und gleichzeitige
  Besucher online.
- **[CAPTCHA](../docs/de/3.x/captcha.md)**: Bild-, Proof-of-Work- oder
  Slider-Puzzle ohne Drittanbieter – oder reCAPTCHA und Turnstile.
- **[Honeypot](../docs/de/3.x/honeypot.md)**: In Ihrem JavaScript versteckte
  Köder-URLs sperren Scanner, die diese aufrufen.
- **[Scanner-Probes](../docs/de/3.x/scanner-probes.md)**: `/.env`,
  `/wp-login.php` und weitere typische Scanner-Pfade werden abgelehnt; ein
  Scanner, der es weiter versucht, wird gesperrt.
- **[Regelkomponenten](../docs/de/3.x/rule-components.md)**: Phasen im Panel
  neu anordnen, umschalten und eigene Regeln erstellen.
- **[Edge-Firewalls](../docs/de/3.x/edge-firewalls.md)**: Dauerhafte Sperren an
  Cloudflare, AWS WAF, Google Cloud Armor oder Azure WAF übertragen.
- **[Benachrichtigungen](../docs/de/3.x/alerts.md)**: E-Mail, Slack, Discord
  und Telegram mit Flood-Schutz.
- **[Admin-Panel](../docs/de/3.x/admin-panel.md)**: Dashboard, Protokolle,
  Regeln, Einstellungen, ein Audit-Log und ein Health-Check – mit
  [Konten, Rollen und Zwei-Faktor-Authentifizierung](../docs/de/3.x/panel-accounts.md).
- **[REST-API](../docs/de/3.x/api.md)** und **[MCP-Server](../docs/de/3.x/mcp.md)**:
  Skripte und KI-Agenten arbeiten mit API-Schlüsseln, Freigaben und festen
  Limits für Agenten.
- **[Mehrere Server](../docs/de/3.x/several-servers.md)**: Gemeinsame Speicher,
  eine geplante Synchronisation, kein Zustand pro Server.
- **[Ohne Laravel](../docs/de/3.x/without-laravel.md)**: Dieselbe Firewall in
  reinem PHP oder WordPress.

## Anforderungen

- PHP 8.2 oder neuer.
- Laravel 12 oder 13 für die Laravel-Integration (Laravel 13 erfordert PHP 8.3).
- Eine Datenbank (MySQL, MariaDB, PostgreSQL oder SQLite) sowie ein
  Cache-Store, den sich alle Worker für die Zähler teilen (Redis, Memcached oder
  die Datenbank; auf einem Einzelserver auch der File-Store).
- Die GD-Erweiterung für das Standard-Bild-CAPTCHA.

Weitere Details finden Sie unter [Installation](../docs/de/3.x/installation.md).

## Schnellstart

Installieren Sie das Paket, veröffentlichen Sie die Dateien und legen Sie die
Tabellen an:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Führen Sie die Migration aus, bevor Sie die Middleware aktivieren: Die Firewall
liest ihre Tabellen bei jeder Anfrage und blockiert aus Sicherheitsgründen (Fail
Closed), wenn sie fehlen. Schützen Sie anschließend die gesamte Website, indem
Sie die Middleware in `bootstrap/app.php` an die Gruppe `web` anhängen:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Hinter einem CDN oder Load Balancer müssen Sie dies Shieldon zuerst mitteilen
(`SHIELDON_TRUSTED_PROXY_PRESET` für ein Edge wie Cloudflare, Laravels
`TrustProxies` für einen Load Balancer), da sonst jeder Besucher wie die
Adresse des Proxys aussieht und der Proxy selbst gesperrt wird; siehe
[Installation](../docs/de/3.x/installation.md).

Starten Sie einen Queue-Worker, da blockierte Anfragen über Queued Jobs
protokolliert werden:

```bash
php artisan queue:work
```

und planen Sie die Bereinigung in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Erstellen Sie das erste Admin-Panel-Konto, prüfen Sie die Einrichtung und melden
Sie sich unter `/shieldon/login` an:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

Die vollständige Anleitung für jeden Schritt finden Sie unter
[Installation](../docs/de/3.x/installation.md).

## Dokumentation

Der [Dokumentationsindex](../docs/de/3.x/README.md) beschreibt jedes Dokument und
listet die Design-Dokumente für Mitwirkende auf.

- **Erste Schritte:** [Installation](../docs/de/3.x/installation.md),
  [Funktionsweise](../docs/de/3.x/how-it-works.md),
  [Konfiguration](../docs/de/3.x/configuration.md).
- **Schutz:** [Regelkomponenten](../docs/de/3.x/rule-components.md),
  [Honeypot](../docs/de/3.x/honeypot.md),
  [Scanner-Probes](../docs/de/3.x/scanner-probes.md),
  [Anfragen für fremde Websites sperren](../docs/de/3.x/cross-site-bans.md),
  [Das JavaScript-Cookie](../docs/de/3.x/javascript-cookie.md),
  [CAPTCHA-Treiber](../docs/de/3.x/captcha.md).
- **Betrieb:** [Benachrichtigungen](../docs/de/3.x/alerts.md),
  [Edge-Firewalls](../docs/de/3.x/edge-firewalls.md),
  [Blockieren auf dem Server mit fail2ban](../docs/de/3.x/fail2ban.md),
  [Betrieb auf mehreren Servern](../docs/de/3.x/several-servers.md),
  [Bekannte Einschränkungen](../docs/de/3.x/known-limitations.md).
- **Admin-Panel und Automatisierung:** [Admin-Panel](../docs/de/3.x/admin-panel.md),
  [Panel-Konten](../docs/de/3.x/panel-accounts.md),
  [REST-API](../docs/de/3.x/api.md), [KI-Agenten und MCP](../docs/de/3.x/mcp.md),
  [Artisan-Befehle und die Fassade](../docs/de/3.x/artisan.md).
- **Über Laravel hinaus:** [Erweiterung](../docs/de/3.x/extending.md),
  [Ohne Laravel](../docs/de/3.x/without-laravel.md).

## Upgrade von 2.x

3.0 ist eine vollständige Neuentwicklung. [UPGRADE.md](../UPGRADE.md) beschreibt,
was sich geändert hat und wie Sie eine 2.x-Installation migrieren – beginnend mit
`php artisan shieldon:migrate-config`.
[CHANGELOG.md](../CHANGELOG.md) führt die Änderungen pro Version auf.

## Autor

Erstellt von **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Deutsch)](https://terryl.in/de/blog) · [X (@terrylinooo)](https://x.com/terrylinooo)

## Lizenz

MIT. Siehe [LICENSE](../LICENSE).
