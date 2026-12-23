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
  <strong>Français</strong> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Un pare-feu d'application web pour PHP, doté d'une intégration Laravel de premier plan.

Shieldon examine chaque requête avant qu'elle n'atteigne votre application. Il
refuse les adresses et les robots d'indexation indésirables, vérifie les moteurs
de recherche par DNS, mesure la vitesse et les anomalies de navigation de chaque
client, et présente un CAPTCHA à ceux qui se comportent comme des scripts. Un
visiteur qui le résout poursuit sa navigation ; un script qui continue à
marteler le serveur peut être banni définitivement. Un panneau d'administration
affiche ce qui a été bloqué et vous permet de modifier les règles et les limites
sans redéploiement.

La logique de décision repose sur du PHP pur (`Shieldon\Core`) sans aucune
dépendance de framework, ce qui lui permet également de fonctionner dans
WordPress ou toute autre application PHP. Laravel bénéficie en plus du
middleware, de la configuration, des migrations, des commandes Artisan, des
événements, des notifications, de la journalisation en file d'attente et du
panneau d'administration (`Shieldon\Laravel`).

![Tableau de bord du panneau d'administration Shieldon : requêtes refusées, soumises à un défi et mises en file d'attente au cours des 7 derniers jours, requêtes bloquées par jour, règles actives et configuration.](../docs/images/panel-dashboard.png)

## Comment il protège

![Couches de Shieldon : les requêtes traversent d'abord la liste de blocage en périphérie (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) qui rejette les clients bannis, puis une couche serveur optionnelle exécutant fail2ban, et enfin le middleware de pare-feu et le pipeline d'inspection de votre application PHP qui renvoient autorisation, refus 403, défi CAPTCHA ou mise en file 503 ; les bannissements temporaires restent dans l'application tandis que les bannissements permanents (par escalade, désactivés par défaut) et manuels sont poussés vers la périphérie et écrits dans un journal pour fail2ban.](../docs/images/layers.svg)

Chaque requête traverse un pipeline d'étapes au sein de votre application. Les
règles décident en fonction de l'apparence de la requête, et les filtres selon le
comportement du client. Un client suspect reçoit un CAPTCHA et un bannissement
temporaire ; s'il insiste, il est banni définitivement et les bannissements
permanents sont propagés vers votre pare-feu en périphérie afin que le client
soit bloqué avant même d'atteindre le serveur. Sur un serveur unique sans couche
périphérique en frontal, [fail2ban](https://terrylinooo.github.io/shieldon/fr/3.x/fail2ban.html) peut les bloquer
directement au niveau du pare-feu du serveur. Consultez
[Fonctionnement](https://terrylinooo.github.io/shieldon/fr/3.x/how-it-works.html).

## Fonctionnalités

- **[Règles](https://terrylinooo.github.io/shieldon/fr/3.x/how-it-works.html)** : listes d'autorisation et de
  refus d'adresses IP, bannissements enregistrés, agents utilisateurs, en-têtes
  et DNS inverse.
- **[Robots d'indexation de confiance](https://terrylinooo.github.io/shieldon/fr/3.x/how-it-works.html)** :
  Google, Bing et d'autres moteurs vérifiés par DNS ; les usurpateurs sont
  refusés.
- **[Filtres comportementaux](https://terrylinooo.github.io/shieldon/fr/3.x/how-it-works.html)** : fréquence des
  requêtes, cookie JavaScript, référent, nombre de sessions par client et
  visiteurs en ligne.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/fr/3.x/captcha.html)** : image, preuve de travail ou puzzle
  à glissière sans service tiers, ou reCAPTCHA et Turnstile.
- **[Pot de miel (Honeypot)](https://terrylinooo.github.io/shieldon/fr/3.x/honeypot.html)** : des URL leurres
  dissimulées dans votre JavaScript bannissent les scanners qui les sollicitent.
- **[Sondes de scanners](https://terrylinooo.github.io/shieldon/fr/3.x/scanner-probes.html)** : `/.env`,
  `/wp-login.php` et les autres chemins ciblés par les scanners sont refusés,
  et tout scanner qui insiste est banni.
- **[Composants de règles](https://terrylinooo.github.io/shieldon/fr/3.x/rule-components.html)** : réordonnez
  et activez/désactivez les étapes, et créez vos propres règles depuis le
  panneau.
- **[Pare-feu en périphérie](https://terrylinooo.github.io/shieldon/fr/3.x/edge-firewalls.html)** : propagation
  des bannissements permanents vers Cloudflare, AWS WAF, Google Cloud Armor ou
  Azure WAF.
- **[Alertes](https://terrylinooo.github.io/shieldon/fr/3.x/alerts.html)** : e-mail, Slack, Discord et Telegram,
  avec protection contre la saturation.
- **[Panneau d'administration](https://terrylinooo.github.io/shieldon/fr/3.x/admin-panel.html)** : tableau de
  bord, règles, journaux, paramètres, journal d'audit et bilan de santé, avec
  [comptes, rôles et authentification à deux facteurs](https://terrylinooo.github.io/shieldon/fr/3.x/panel-accounts.html).
- **[API REST](https://terrylinooo.github.io/shieldon/fr/3.x/api.html)** et **[serveur MCP](https://terrylinooo.github.io/shieldon/fr/3.x/mcp.html)** :
  les scripts et les agents IA opèrent via des clés API, avec validations et
  plafonds stricts pour les agents.
- **[Déploiement sur plusieurs serveurs](https://terrylinooo.github.io/shieldon/fr/3.x/several-servers.html)** :
  stockages partagés, une seule synchronisation planifiée, aucun état par
  serveur.
- **[Sans Laravel](https://terrylinooo.github.io/shieldon/fr/3.x/without-laravel.html)** : le même pare-feu dans
  une application PHP pure ou WordPress.

## Prérequis

- PHP 8.2 ou supérieur.
- Laravel 12 ou 13 pour l'intégration Laravel (Laravel 13 requiert PHP 8.3).
- Une base de données (MySQL, MariaDB, PostgreSQL ou SQLite) et un dépôt de
  cache partagé par tous les workers pour les compteurs (Redis, Memcached ou la
  base de données ; le pilote fichier convient sur un serveur unique).
- L'extension GD pour le CAPTCHA image par défaut.

La section [Installation](https://terrylinooo.github.io/shieldon/fr/3.x/installation.html) présente les détails.

## Démarrage rapide

Installez le paquet, publiez ses fichiers et créez ses tables :

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Exécutez la migration avant d'activer le middleware : le pare-feu lit ses tables
à chaque requête et échoue en mode fermé sans elles. Protégez ensuite
l'ensemble du site en ajoutant le middleware au groupe `web` dans
`bootstrap/app.php` :

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Derrière un CDN ou un répartiteur de charge, informez d'abord Shieldon
(`SHIELDON_TRUSTED_PROXY_PRESET` pour un réseau périphérique tel que
Cloudflare, `TrustProxies` de Laravel pour un répartiteur de charge), sans quoi
chaque visiteur apparaîtra avec l'adresse du proxy et le proxy lui-même finira
banni ; consultez [Installation](https://terrylinooo.github.io/shieldon/fr/3.x/installation.html).

Lancez un worker de file d'attente, car les requêtes bloquées sont journalisées
par des tâches en file :

```bash
php artisan queue:work
```

et planifiez le nettoyage dans `routes/console.php` :

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Créez le premier compte du panneau d'administration, vérifiez l'installation et
connectez-vous sur `/shieldon/login` :

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

Le guide d'[Installation](https://terrylinooo.github.io/shieldon/fr/3.x/installation.html) détaille chaque étape.

## Documentation

L'[index de la documentation](https://terrylinooo.github.io/shieldon/fr/3.x/) présente chaque
document et répertorie les documents de conception destinés aux contributeurs.

- **Démarrage :** [Installation](https://terrylinooo.github.io/shieldon/fr/3.x/installation.html),
  [Fonctionnement](https://terrylinooo.github.io/shieldon/fr/3.x/how-it-works.html),
  [Configuration](https://terrylinooo.github.io/shieldon/fr/3.x/configuration.html).
- **Protection :** [Composants de règles](https://terrylinooo.github.io/shieldon/fr/3.x/rule-components.html),
  [Pot de miel](https://terrylinooo.github.io/shieldon/fr/3.x/honeypot.html),
  [Sondes de scanners](https://terrylinooo.github.io/shieldon/fr/3.x/scanner-probes.html),
  [Bannir les requêtes destinées à d'autres sites](https://terrylinooo.github.io/shieldon/fr/3.x/cross-site-bans.html),
  [Le cookie JavaScript](https://terrylinooo.github.io/shieldon/fr/3.x/javascript-cookie.html),
  [Pilotes CAPTCHA](https://terrylinooo.github.io/shieldon/fr/3.x/captcha.html).
- **Opérations :** [Alertes](https://terrylinooo.github.io/shieldon/fr/3.x/alerts.html),
  [Pare-feu en périphérie](https://terrylinooo.github.io/shieldon/fr/3.x/edge-firewalls.html),
  [Blocage sur le serveur avec fail2ban](https://terrylinooo.github.io/shieldon/fr/3.x/fail2ban.html),
  [Fonctionnement sur plusieurs serveurs](https://terrylinooo.github.io/shieldon/fr/3.x/several-servers.html),
  [Limitations connues](https://terrylinooo.github.io/shieldon/fr/3.x/known-limitations.html).
- **Panneau d'administration et automatisation :**
  [Panneau d'administration](https://terrylinooo.github.io/shieldon/fr/3.x/admin-panel.html),
  [Comptes du panneau](https://terrylinooo.github.io/shieldon/fr/3.x/panel-accounts.html),
  [API REST](https://terrylinooo.github.io/shieldon/fr/3.x/api.html),
  [Agents IA et MCP](https://terrylinooo.github.io/shieldon/fr/3.x/mcp.html),
  [Commandes Artisan et façade](https://terrylinooo.github.io/shieldon/fr/3.x/artisan.html).
- **Au-delà de Laravel :** [Extension](https://terrylinooo.github.io/shieldon/fr/3.x/extending.html),
  [Sans Laravel](https://terrylinooo.github.io/shieldon/fr/3.x/without-laravel.html).

## Mise à niveau depuis la version 2.x

La version 3.0 est une réécriture complète. [UPGRADE.md](../UPGRADE.md)
énumère les changements et explique comment migrer une installation 2.x, en
commençant par `php artisan shieldon:migrate-config`.
[CHANGELOG.md](../CHANGELOG.md) répertorie les modifications par version.

## Également disponible pour

Le cœur de Shieldon est aussi porté dans trois autres langages, chacun avec son propre paquet, un middleware générique et sa documentation :

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [documentation](https://terrylinooo.github.io/shieldon.py/fr/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [documentation](https://terrylinooo.github.io/shieldon.js/fr/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [documentation](https://terrylinooo.github.io/shieldon.go/fr/) (net/http)

## Auteur

Créé par **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Français)](https://terryl.in/fr/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## Licence

MIT
