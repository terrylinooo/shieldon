# Installation

[Toute la documentation](README.md)

Ce guide explique comment installer Shieldon dans une application Laravel : le paquet, ses tables, le middleware, l'adresse du client derrière un proxy, le worker de file d'attente, le nettoyage planifié et le premier compte du panneau d'administration. Il se termine par les vérifications à exécuter et les étapes à suivre après une mise à jour de Shieldon. Pour un site sans Laravel, consultez [Sans Laravel](without-laravel.md).

## Prérequis

- PHP 8.2 ou version ultérieure.
- Laravel 12 ou 13 (Laravel 13 nécessite PHP 8.3).
- Une base de données pour les règles, journaux et paramètres stockés : MySQL, MariaDB, PostgreSQL ou SQLite.
- Un cache partagé par tous les workers (Redis, Memcached, base de données ; fichier sur un serveur unique) pour les compteurs. Le pilote `array` oublie tout après chaque requête, si bien qu'aucun seuil ne se déclencherait jamais.
- L'extension GD pour le CAPTCHA image par défaut et le puzzle coulissant ; le CAPTCHA par preuve de travail ne nécessite rien ; Google reCAPTCHA et Cloudflare Turnstile nécessitent leurs clés respectives. Voir [Pilotes CAPTCHA](captcha.md).

Optionnel :

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) pour le [serveur MCP](mcp.md) utilisé par les agents IA.
- L'extension openssl pour le [pare-feu en périphérie](edge-firewalls.md) Google Cloud Armor, qui s'authentifie avec la clé d'un compte de service.

## Installer le paquet

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` publie `config/shieldon.php` ainsi que les fichiers compilés du panneau d'administration. Il conserve un fichier de configuration déjà publié sauf si vous passez `--force` ; les fichiers du panneau sont toujours mis à jour. Exécutée dans un terminal, la commande propose de lancer les migrations et de créer le premier compte du panneau.

## Migrations

Les migrations ne sont pas publiées : `php artisan migrate` les exécute directement depuis le paquet, de sorte qu'après une mise à niveau de Shieldon, `php artisan migrate` suffit pour ajouter les nouvelles tables et colonnes.

Pour modifier une migration, publiez-les avant le premier `migrate` :

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Chaque migration publiée s'exécute à la place de celle du paquet. Les copies publiées après le premier `migrate` portent de nouveaux horodatages et tenteraient de recréer les tables. Définir `shieldon.database.migrations` à `false` les exclut complètement de `migrate`, pour une application qui gère les siennes.

Les noms des tables figurent dans `shieldon.database.tables`, et `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) sélectionne une connexion autre que celle par défaut. La migration crée les tables sous les noms définis au moment où elle s'exécute : après modification d'un nom, renommez la table ou annulez la migration puis relancez-la.

> **Exécutez la migration avant d'activer le middleware.** Les étapes par défaut lisent la table des règles de Shieldon à chaque requête, et chaque requête a besoin de ses paramètres. Tant que les tables n'existent pas, et à chaque fois que la base de données est inaccessible, les requêtes traversant le middleware échouent avec une erreur au lieu de passer sans contrôle : le pare-feu échoue en mode fermé (*fail closed*). `php artisan shieldon:doctor` vérifie les tables, les paramètres, les étapes, le stockage des compteurs, le pilote CAPTCHA et le panneau ; la [page System](admin-panel.md) du panneau effectue les mêmes vérifications.

## Protéger vos routes

Protégez vos routes avec le middleware `shieldon`. Pour l'ensemble du site, ajoutez-le à la fin du groupe `web` dans `bootstrap/app.php`, après le middleware de session (les filtres de session en ont besoin) :

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

ou sur certaines routes uniquement :

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

L'ajout au groupe `web` laisse `routes/api.php` à l'écart, ce dont les clients API ont besoin si vous activez le [cookie JavaScript](javascript-cookie.md). Deux éléments de Shieldon fonctionnent indépendamment en dehors de ce middleware : les routes pièges du [pot de miel](honeypot.md) et le middleware global `CatchProbes` qui permet à l'étape des [sondes de scanners](scanner-probes.md) de voir les chemins auxquels aucune route ne répond.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) désactive le pare-feu sans retirer le middleware.

## Derrière un CDN ou un équilibreur de charge

Derrière un CDN ou un équilibreur de charge, la connexion provient du proxy et non du visiteur. Tant que Shieldon n'en est pas informé, chaque visiteur porte l'adresse du proxy : tous partagent un seul jeu de compteurs, quelques minutes d'activité soumettent tout le monde au défi, et un bannissement frappe le proxy, et avec lui l'ensemble des visiteurs. Configurez ceci avant d'activer le middleware :

- **Derrière une périphérie** (Cloudflare, Amazon CloudFront, équilibreur de charge Google, Azure Front Door), indiquez-la dans `.env` :

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon lit alors l'adresse du client depuis l'en-tête de la périphérie, et uniquement lorsque la connexion provient des plages d'adresses publiées par celle-ci. Ce préréglage est propre à Shieldon : pour `Request::ip()` ailleurs dans votre application, configurez également `TrustProxies` de Laravel. Voir [L'adresse IP réelle du client derrière une périphérie](edge-firewalls.md).
- **Derrière un équilibreur de charge ou un reverse proxy personnel**, configurez `TrustProxies` de Laravel avec ses adresses ; Shieldon lit `Request::ip()`. Si une périphérie se trouve également devant lui, consultez [Exécution sur plusieurs serveurs](several-servers.md).

`php artisan shieldon:doctor` vérifie le préréglage et l'ancienneté de ses plages d'adresses.

## Exécuter un worker de file d'attente

La journalisation des requêtes bloquées et l'envoi des notifications sont effectués par des tâches en file d'attente, jamais pendant que le visiteur attend ; exécutez donc un worker de file d'attente :

```bash
php artisan queue:work
```

Avec la connexion `sync`, ce traitement s'exécute malgré tout pendant la requête. `shieldon.logs.queue` et `shieldon.notifications.queue` définissent la connexion et la file d'attente (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Lors d'une attaque, cela représente une tâche par requête bloquée : dédiez-lui une file d'attente spécifique si vos autres tâches ne doivent pas attendre derrière elle.

## Planifier le nettoyage

Planifiez `shieldon:prune` dans `routes/console.php`. Cette commande supprime les règles expirées, les anciens journaux, les anciennes entrées du journal d'audit et les anciennes demandes d'approbation :

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` devient important dès que plusieurs serveurs sont déployés ; voir [Exécution sur plusieurs serveurs](several-servers.md).

## Créer le premier compte du panneau

Le premier compte du panneau a le rôle Owner (*Propriétaire*), et seul Artisan peut le créer (`shieldon:install` le propose) :

```bash
php artisan shieldon:admin create admin
```

Connectez-vous ensuite sur `/shieldon/login`. Consultez [Comptes du panneau](panel-accounts.md) pour les autres comptes, les rôles et l'authentification à deux facteurs, ou pour permettre aux utilisateurs de votre propre application de se connecter à la place.

## Vérifier l'installation

```bash
php artisan shieldon:doctor
```

Le diagnostic vérifie les tables, les paramètres, les étapes, le stockage des compteurs, le pilote CAPTCHA, les alertes, les pare-feux en périphérie et le panneau, et signale tout ce qui ne fonctionne que sur un seul serveur. `--edge` interroge également chaque pare-feu en périphérie pour récupérer sa liste. La [page System](admin-panel.md) du panneau effectue les mêmes vérifications.

## Après une mise à jour de Shieldon (3.x)

Après `composer update` :

1. Exécutez `php artisan migrate` pour les nouvelles tables et colonnes.
2. Republiez les fichiers compilés du panneau (le panneau indique lorsqu'ils ne sont plus à jour) :

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` effectue la même opération.
3. Si les routes ou la configuration sont mises en cache, régénérez ce cache (`php artisan optimize`).

Pour migrer un site 2.x, consultez [UPGRADE.md](../../../UPGRADE.md).

## Voir aussi

- [Comment ça fonctionne](how-it-works.md) : ce que le middleware fait de chaque requête.
- [Configuration](configuration.md) : chaque section de `config/shieldon.php`.
- [Panneau d'administration](admin-panel.md) : ce qu'affiche le panneau.
