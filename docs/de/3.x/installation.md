# Installation

[Gesamte Dokumentation](README.md)

Dieser Leitfaden beschreibt die Installation von Shieldon in einer Laravel-Anwendung: das Paket, seine Datenbanktabellen, die Middleware, die Client-Adresse hinter einem Proxy, den Queue-Worker, die geplante Bereinigung und das erste Admin-Panel-Konto. Am Ende stehen die abschließenden Prüfungen und die Schritte nach einem Update von Shieldon. Für Websites ohne Laravel siehe [Ohne Laravel](without-laravel.md).

## Anforderungen

- PHP 8.2 oder neuer.
- Laravel 12 oder 13 (Laravel 13 erfordert PHP 8.3).
- Eine Datenbank für die gespeicherten Regeln, Protokolle und Einstellungen: MySQL, MariaDB, PostgreSQL oder SQLite.
- Ein Cache-Store, den sich alle Worker teilen (Redis, Memcached, Datenbank; auf einem einzelnen Server auch `file`), für die Zähler. Der `array`-Store vergisst nach jeder Anfrage alles, sodass nie ein Schwellenwert ausgelöst würde.
- Die GD-Erweiterung für das standardmäßige Bild-CAPTCHA und das Slider-Puzzle; das Proof-of-Work-CAPTCHA benötigt keine Erweiterung; Google reCAPTCHA und Cloudflare Turnstile benötigen die jeweiligen API-Schlüssel. Siehe [CAPTCHA-Treiber](captcha.md).

Optional:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) für den [MCP-Server](mcp.md), den KI-Agenten nutzen.
- Die OpenSSL-Erweiterung für die Google-Cloud-Armor-[Edge-Firewall](edge-firewalls.md), die sich mit dem Schlüssel eines Dienstkontos authentifiziert.

## Paket installieren

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` veröffentlicht `config/shieldon.php` und die gebauten Dateien des Admin-Panels. Eine zuvor veröffentlichte Konfigurationsdatei bleibt erhalten, sofern Sie nicht `--force` übergeben; die Dateien des Panels werden immer aktualisiert. Bei Ausführung in einem Terminal bietet der Befehl an, die Migrationen auszuführen und das erste Panel-Konto anzulegen.

## Migrationen

Die Migrationen werden nicht veröffentlicht: `php artisan migrate` führt sie direkt aus dem Paket heraus aus. Nach einem Upgrade von Shieldon genügt daher ein `php artisan migrate`, um neue Tabellen und Spalten anzulegen.

Um eine Migration anzupassen, veröffentlichen Sie die Migrationen vor dem ersten `migrate`:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Jede veröffentlichte Migration läuft anstelle der paketinternen Version. Kopien, die erst nach dem ersten `migrate` veröffentlicht werden, tragen neue Zeitstempel und würden versuchen, die Tabellen erneut anzulegen. Wird `shieldon.database.migrations` auf `false` gesetzt, werden sie bei `migrate` vollständig übersprungen – nützlich für Anwendungen, die eigene Migrationen verwalten.

Die Tabellennamen werden in `shieldon.database.tables` festgelegt, und `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) wählt eine andere Verbindung als die Standardverbindung aus. Die Migration erstellt die Tabellen unter den zum Ausführungszeitpunkt festgelegten Namen: Nach einer Namensänderung müssen Sie die Tabelle umbenennen oder die Migration zurückrollen und erneut ausführen.

> **Führen Sie die Migration aus, bevor Sie die Middleware aktivieren.** Die Standardstufen lesen bei jeder Anfrage die Regeltabelle von Shieldon, und jede Anfrage benötigt dessen Einstellungen. Solange die Tabellen nicht existieren – sowie immer dann, wenn die Datenbank nicht erreichbar ist –, schlagen Anfragen durch die Middleware mit einem Fehler fehl, statt ungeprüft durchgelassen zu werden: Die Firewall arbeitet nach dem Fail-Closed-Prinzip. `php artisan shieldon:doctor` prüft die Tabellen, Einstellungen, Stufen, den Zähler-Speicher, den CAPTCHA-Treiber und das Panel; die [Systemseite](admin-panel.md) des Panels führt dieselben Prüfungen aus.

## Routen schützen

Schützen Sie Ihre Routen mit der `shieldon`-Middleware. Für die gesamte Website hängen Sie sie in `bootstrap/app.php` an die `web`-Gruppe an, nach der Session-Middleware (die Session-Filter benötigen sie):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

oder nur für bestimmte Routen:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Durch das Anhängen an die `web`-Gruppe bleibt `routes/api.php` außen vor, was API-Clients benötigen, wenn Sie den [JavaScript-Cookie](javascript-cookie.md) aktivieren. Zwei Teile von Shieldon laufen eigenständig außerhalb dieser Middleware: die Fallen-Routen des [Honeypots](honeypot.md) sowie die globale `CatchProbes`-Middleware, über die die [Scanner-Probes](scanner-probes.md)-Stufe Pfade sieht, auf die keine Route antwortet.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) schaltet die Firewall ab, ohne die Middleware zu entfernen.

## Hinter einem CDN oder Load Balancer

Hinter einem CDN oder Load Balancer kommt die TCP-Verbindung vom Proxy und nicht direkt vom Besucher. Solange Shieldon dies nicht mitgeteilt wird, trägt jeder Besucher die Adresse des Proxys: Alle teilen sich denselben Satz an Zählern, wenige geschäftige Minuten lösen für alle eine Überprüfung aus, und eine Sperre trifft den Proxy – und damit jeden Besucher. Richten Sie dies ein, bevor Sie die Middleware aktivieren:

- **Hinter einem Edge-Dienst** (Cloudflare, Amazon CloudFront, Google Load Balancer, Azure Front Door) benennen Sie ihn in `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon liest die Client-Adresse dann aus dem Header des jeweiligen Edge-Dienstes – und nur dann, wenn die Verbindung aus den veröffentlichten IP-Bereichen dieses Edge-Dienstes stammt. Das Preset gilt nur für Shieldon selbst: Damit `Request::ip()` auch im Rest Ihrer Anwendung stimmt, konfigurieren Sie zusätzlich Laravels `TrustProxies`. Siehe [Edge-Firewalls](edge-firewalls.md).
- **Hinter einem eigenen Load Balancer oder Reverse Proxy** konfigurieren Sie Laravels `TrustProxies` mit dessen Adressen; Shieldon liest `Request::ip()`. Liegt zusätzlich noch ein Edge-Dienst davor, siehe [Betrieb auf mehreren Servern](several-servers.md).

`php artisan shieldon:doctor` prüft das Preset und wie alt dessen IP-Bereiche sind.

## Queue-Worker starten

Blockierte Anfragen werden über Queue-Jobs protokolliert und Benachrichtigungen darüber versendet, niemals während der Besucher wartet. Starten Sie daher einen Queue-Worker:

```bash
php artisan queue:work
```

Mit der `sync`-Verbindung erfolgt die Verarbeitung dennoch während der Anfrage. `shieldon.logs.queue` und `shieldon.notifications.queue` legen Verbindung und Queue fest (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Während eines Angriffs entsteht ein Job pro blockierter Anfrage: Geben Sie ihr eine eigene Queue, falls andere Jobs Ihrer Anwendung nicht dahinter warten dürfen.

## Bereinigung planen

Planen Sie `shieldon:prune` in `routes/console.php`. Der Befehl löscht abgelaufene Regeln, alte Protokolle, alte Audit-Log-Einträge und alte Freigabeanfragen:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` wird wichtig, sobald mehrere Server laufen; siehe [Betrieb auf mehreren Servern](several-servers.md).

## Erstes Panel-Konto anlegen

Das erste Panel-Konto hat die Rolle Owner und kann nur über Artisan erstellt werden (`shieldon:install` bietet dies direkt an):

```bash
php artisan shieldon:admin create admin
```

Melden Sie sich anschließend unter `/shieldon/login` an. Weitere Informationen zu anderen Konten, Rollen und der Zwei-Faktor-Authentifizierung – oder zur Anmeldung mit den eigenen Benutzern Ihrer Anwendung – finden Sie unter [Panel-Konten](panel-accounts.md).

## Einrichtung prüfen

```bash
php artisan shieldon:doctor
```

Der Doctor prüft die Tabellen, Einstellungen, Stufen, den Zähler-Speicher, den CAPTCHA-Treiber, die Benachrichtigungen, die Edge-Firewalls sowie das Panel und warnt bei allem, was nur auf einem einzelnen Server funktioniert. `--edge` fragt zusätzlich bei jeder Edge-Firewall deren Liste ab. Die [Systemseite](admin-panel.md) des Panels führt dieselben Prüfungen durch.

## Nach einem Update von Shieldon (3.x)

Nach `composer update`:

1. Führen Sie `php artisan migrate` für die neuen Tabellen und Spalten aus.
2. Veröffentlichen Sie die gebauten Panel-Dateien erneut (das Panel weist darauf hin, wenn sie veraltet sind):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` führt denselben Schritt aus.
3. Wenn Routen oder Konfigurationen zwischengespeichert werden, erstellen Sie den Cache neu (`php artisan optimize`).

Für den Umstieg von einer 2.x-Installation siehe [UPGRADE.md](../../../UPGRADE.md).

## Siehe auch

- [Funktionsweise](how-it-works.md): Was die Middleware mit jeder Anfrage tut.
- [Konfiguration](configuration.md): Jeder Abschnitt von `config/shieldon.php`.
- [Admin-Panel](admin-panel.md): Was das Panel anzeigt.
