# Panneau d'administration

[Toute la documentation](README.md)

Le panneau d'administration affiche ce que Shieldon a bloqué et vous permet de modifier les règles, les limites et les pare-feu périphériques sans déploiement. Cette page présente ses différents écrans, puis détaille le journal d'audit, la page Système et l'ajout de votre propre logo. La connexion, les comptes, les rôles et l'authentification à deux facteurs sont décrits dans [Comptes du panneau](panel-accounts.md).

## Emplacement

Le panneau est accessible à l'adresse `/shieldon` (`shieldon.panel.path`, `SHIELDON_PANEL_PATH`), sur le domaine même de l'application, sauf si `shieldon.panel.domain` en désigne un autre. Rien dans le panneau ne s'ouvre sans connexion, quel que soit l'environnement.

- Son API JSON s'exécute sous `shieldon.panel.middleware` (`web`), elle utilise donc votre session et vérifie le jeton CSRF. Ce middleware doit impérativement démarrer une session et vérifier le jeton CSRF, comme le fait `web` : sans cette vérification, un autre site pourrait bannir des adresses en votre nom.
- Chaque réponse du panneau interdit l'affichage dans un cadre (`X-Frame-Options` et directive CSP `frame-ancestors`).
- `shieldon.panel.path` ne doit pas être vide (le panneau prendrait sinon la place de la page d'accueil de l'application) ; définissez `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) sur `false` pour désactiver le panneau. Si les routes sont mises en cache, exécutez de nouveau `php artisan route:cache` après l'avoir activé ou désactivé.
- Les fichiers compilés du panneau sont publiés par `shieldon:install` ; republiez-les après chaque mise à jour (voir [Installation](installation.md)).

Le panneau utilise un thème clair unique ; il reste clair même sur un système configuré en mode sombre.

## Les pages

| Page | Permission | Ce qu'elle affiche |
|---|---|---|
| Tableau de bord | `dashboard:view` | Requêtes refusées, soumises à un défi et mises en file d'attente au cours des `panel.dashboard_days` derniers jours (7 ; de 1 à 90), requêtes bloquées par jour, règles actives, configuration et dernière synchronisation des pare-feu périphériques. |
| Règles | `rules:view` | Autorisations et bannissements enregistrés, avec l'état de chaque bannissement en périphérie ; permet d'en ajouter, modifier et lever. |
| Journaux | `logs:view` | Requêtes interceptées par le pare-feu, filtrées par adresse IP, action, motif et date. |
| [Composants de règles](rule-components.md) | `components:view` | Étapes d'inspection dans l'ordre, leurs options et interrupteurs, les composants créés dans le panneau et une simulation à blanc. |
| [Pare-feu périphériques](edge-firewalls.md) | `edge:view` | Fournisseurs, leurs paramètres et leur dernière synchronisation, les adresses détenues par chacun et les plages des réseaux périphériques. |
| [Paramètres](configuration.md) | `settings:view` | Paramètres d'exécution et votre propre logo. |
| [Système](#page-système) | `system:view` | Comment l'installation est configurée et si elle est saine. |
| [Utilisateurs](panel-accounts.md) | `users:view` | Comptes du panneau, leurs rôles et leurs permissions. |
| [Journal d'audit](#journal-daudit) | `audit:view` | Qui a modifié quoi. |
| [Approbations](mcp.md) | `approvals:view` | Ce que les agents IA ont demandé à modifier. |
| [Clés API](api.md) | `api_keys:view` | Clés pour l'API REST et le serveur MCP. |

![Le tableau de bord du panneau d'administration Shieldon : requêtes refusées, soumises à un défi et mises en file d'attente au cours des 7 derniers jours, requêtes bloquées par jour, règles actives et configuration.](../../images/panel-dashboard.png)

![La page Règles : ajout d'une autorisation ou d'un bannissement pour une adresse IP, et liste des règles enregistrées avec l'état de chaque bannissement en périphérie.](../../images/panel-rules.png)

![La page Journaux : filtres par adresse IP, action, motif et date, et requêtes arrêtées par le pare-feu.](../../images/panel-logs.png)

Le serveur vérifie la permission à chaque appel API ; le panneau se contente de masquer ce qu'un compte n'a pas le droit d'utiliser.

## Le menu du compte

Le compte avec lequel vous êtes connecté se trouve en bas du menu : son bouton ouvre un menu avec votre **Compte** (mot de passe et authentification à deux facteurs), les **Clés API** (avec `api_keys:view`), la langue (English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia, ou العربية avec mise en page de droite à gauche ; la locale de l'application tant que vous n'en choisissez pas une autre, mémorisée par ce navigateur) et **Se déconnecter**. Le lien **Documentation API** en haut à droite (avec `api_keys:view`) ouvre la référence de l'[API REST](api.md) et du [serveur MCP](mcp.md).

En mode gate, le menu affiche l'utilisateur de l'application et ne propose que la langue ; voir [Utiliser plutôt les utilisateurs de votre application](panel-accounts.md).

## Journal d'audit

Chaque modification effectuée dans le panneau est consignée dans un journal d'audit (la table `shieldon_audit`) : règles, paramètres et identifiants périphériques, composants de règles et ordre du pipeline, listes de blocage et plages périphériques, demande de synchronisation, logo, comptes, rôles et permissions, exigence d'authentification à deux facteurs, ainsi que le mot de passe et le second facteur de chaque personne. Sont également consignés :

- chaque connexion et chaque confirmation d'une modification sensible (avec le second facteur utilisé : un code d'application, ou un code de récupération et le nombre qu'il en reste) ;
- chaque mot de passe ou code erroné (avec le nom d'utilisateur tenté, et un code erroné lors de la configuration d'un second facteur) ainsi que chaque déconnexion ;
- ce que modifient `shieldon:admin`, `shieldon:ban`, `shieldon:unban` et `shieldon:pipeline --reset`, sous « artisan » et le nom de la commande ;
- chaque clé API créée ou révoquée, chaque modification effectuée avec une clé et chaque clé refusée (voir [API REST](api.md)), ainsi que chaque demande d'approbation et sa décision (voir [Agents IA et MCP](mcp.md)).

Chaque entrée indique qui (le compte, la clé API et son compte, ou en mode gate l'adresse e-mail, le nom ou l'identifiant de l'utilisateur de l'application), quoi, l'adresse ou le compte concerné, les valeurs avant et après, ainsi que l'adresse et le navigateur d'origine. Les modifications sans intervention humaine (un bannissement issu d'un filtre, la façade appelée depuis le code de votre application, les commandes planifiées) ne sont pas enregistrées.

Aucun secret n'est jamais enregistré : ni mot de passe, ni code, ni secret TOTP, ni code de récupération ; un identifiant périphérique n'apparaît que comme défini, effacé ou rétabli à la configuration, par sa clé. Le nom est copié dans l'entrée afin de rester lisible même après la suppression du compte.

![La page Journal d'audit : filtres par acteur, domaine, événement et date, et entrées pour les connexions et règles ajoutées ou modifiées par les comptes du panneau et shieldon:ban en ligne de commande, avec l'adresse et le navigateur d'origine.](../../images/panel-audit.png)

La page Journal d'audit (comptes dotés de `audit:view` : Propriétaires et Administrateurs par défaut) liste les entrées de la plus récente à la plus ancienne, filtrées par acteur, domaine, événement et date ; chacune s'ouvre sur le détail de ce qui a changé. Le journal mentionne le rôle et les permissions de chaque compte ainsi que les adresses depuis lesquelles les personnes se connectent, y compris des détails de comptes que la page Utilisateurs masquerait ; accordez donc `audit:view` en connaissance de cause. Enregistrer un compte ou l'exigence de double authentification sans modification n'ajoute aucune entrée. `shieldon:prune` supprime les entrées plus anciennes que `shieldon.audit.retention_days` (365 jours ; `null` les conserve toutes), ou `--audit-days`.

## Page Système

La page Système (`system:view` : Propriétaires et Administrateurs par défaut) montre comment l'installation est configurée et si elle est saine, sans avoir besoin d'ouvrir `.env` ni d'exécuter artisan pour le savoir :

![La page Système : la carte Installation avec les versions de Shieldon, PHP et Laravel, l'environnement de production, le mode débogage désactivé, l'état de la clé d'application, le chemin du panneau, le mode de connexion et l'état du cache, indiquant la variable d'environnement et la clé de configuration pour chaque paramètre configurable.](../../images/panel-system.png)

- **Installation :** les versions de Shieldon, PHP et Laravel, `APP_ENV`, le mode débogage, si `APP_KEY` est définie, le chemin, le domaine et le mode de connexion du panneau, ainsi que l'état de mise en cache de la configuration et des routes. Lorsqu'elles sont en cache, une modification de `.env` ne prend effet qu'après `php artisan config:cache` (ou `config:clear`), et l'activation ou la désactivation du panneau, de l'API REST ou du serveur MCP seulement après `php artisan route:cache` (ou `optimize`) ; la page l'indique explicitement.
- **Fonctionnalités :** chaque interrupteur avec sa valeur actuelle et la variable d'environnement qui le définit : le pare-feu, le journal et sa rétention, l'API REST, le serveur MCP (désactivé par `SHIELDON_MCP_ENABLED=false`, `laravel/mcp` installé ou non, absent des routes mises en cache, son URL), le pilote CAPTCHA, le préréglage de proxy de confiance, chaque pare-feu périphérique (non utilisé, prêt ou paramètres incomplets) et sa simulation, chaque route d'alerte, l'exigence d'authentification à deux facteurs, ainsi que les magasins de file d'attente et de cache. Une valeur enregistrée depuis le panneau est signalée comme telle, avec un lien vers la page Paramètres, Pare-feu périphériques ou Utilisateurs où elle se modifie.
- **Stockage des données :** les magasins et tables, et si chaque serveur les partage ; voir [Exécution sur plusieurs serveurs](several-servers.md).
- **Variables d'environnement :** chaque variable lue par `config/shieldon.php`, détectée dans le fichier lui-même (votre copie publiée ou celle du paquet), avec sa clé de configuration et la valeur en vigueur.
- **Vérifications de santé :** les vérifications de `shieldon:doctor`, exécutées à chaque ouverture de la page, avec l'état OK, avertissement, échec ou ignoré et la ligne de détail. Elles n'effectuent aucun appel réseau ; **Exécuter les vérifications réseau** (avec `edge:test` également, trois fois par minute au plus) interroge en plus chaque pare-feu périphérique pour obtenir sa liste, comme le fait `shieldon:doctor --edge`. Le pipeline actif et les étapes modifiées sur la page Composants de règles sont également listés.

Cette page est en lecture seule. Un identifiant, `APP_KEY`, un jeton, une URL de webhook, une adresse d'alerte ou une URL contenant un mot de passe n'apparaît que comme « Défini » ou « Non défini », et le texte cité depuis l'extérieur par une vérification (message d'exception, erreur d'un fournisseur) est expurgé des secrets contenus dans la configuration et des identifiants enregistrés depuis la page Pare-feu périphériques, de sorte qu'une erreur de fournisseur qui en citerait un affiche `[hidden]`. La formulation propre à `doctor` et le message propre à Shieldon pour un paramètre invalide (qui nomme sa clé `shieldon.*` sans jamais citer d'identifiant) ne sont jamais modifiés. L'[API REST](api.md) fournit le même rapport sur `GET /system`, sans les vérifications réseau.

## Votre propre logo

Le logo Shieldon en haut à gauche peut être remplacé depuis l'écran Paramètres (`settings:update`) : choisissez un fichier PNG, JPEG, WebP ou SVG de 256 Ko maximum, vérifiez l'aperçu et enregistrez-le. « Rétablir le logo par défaut » rétablit celui défini dans `config/shieldon.php`, ou à défaut le logo Shieldon.

Le logo est stocké dans la table `shieldon_files`, de sorte que tous les serveurs affichent le même ; il est affiché à une hauteur de 40 pixels dans son propre cadre en haut à gauche, au-dessus du menu et à la hauteur de la barre supérieure, mis à l'échelle sans jamais être étiré ; son texte alternatif est le nom de l'application (`app.name`). Le logo Shieldon, un fichier vectoriel, est affiché dans le même cadre et est livré avec les fichiers compilés du panneau, tout comme le favicon représentant son bouclier et son éléphant.

Pour en définir un lors du déploiement plutôt que dans le panneau, donnez à `shieldon.panel.logo` (ou `SHIELDON_PANEL_LOGO`) une URL ou un chemin sous `public/` ; un logo téléversé dans le panneau prévaut sur cette configuration.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Les fichiers téléversés sont vérifiés d'après leur contenu, jamais d'après leur nom ou le type envoyé par le navigateur, et tout autre format est refusé. Un SVG contenant des scripts, des gestionnaires d'événements, des déclarations ou des documents embarqués est également refusé, et les logos ne sont affichés qu'au moyen de `<img>`, où un SVG ne peut exécuter aucun script. Le logo est servi depuis l'adresse même du panneau (`/shieldon/logo`) avec son `Content-Type`, `X-Content-Type-Options: nosniff` et une politique `Content-Security-Policy` de mise en bac à sable ; votre propre `Content-Security-Policy` n'a donc besoin que de `img-src 'self'` pour l'afficher. L'aperçu avant enregistrement utilise une URL `blob:`.

## Voir aussi

- [Comptes du panneau](panel-accounts.md) : connexion, rôles, authentification à deux facteurs et mode gate.
- [API REST](api.md) et [Agents IA et MCP](mcp.md) : les actions du panneau pour les scripts et les agents.
