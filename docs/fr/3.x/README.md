# Documentation de Shieldon 3.x

Les guides pour installer, configurer et exploiter Shieldon 3.x, un pare-feu applicatif web pour PHP doté d'une intégration de premier ordre avec Laravel. Commencez par [Installation](installation.md) et [Comment ça fonctionne](how-it-works.md) ; les autres guides peuvent être lus dans n'importe quel ordre. La page d'accueil du projet est le [README](../../../README.md).

Les guides ci-dessous s'adressent aux personnes qui installent et administrent Shieldon ; leurs noms de fichiers sont en minuscules. Les documents de conception destinés aux contributeurs sont regroupés à part, dans [design/](#pour-les-contributeurs), avec des noms en majuscules. Un guide de plus de 400 lignes s'ouvre sur la liste de ses sections.

## Premiers pas

| Document | Ce qu'il couvre |
|---|---|
| [Installation](installation.md) | Prérequis, installation du paquet, migrations, middleware, adresse du client derrière un CDN ou un équilibreur de charge, worker de file d'attente, nettoyage planifié, premier compte du panneau, mise à jour de Shieldon (3.x). |
| [Comment ça fonctionne](how-it-works.md) | La terminologie, les couches de défense, le pipeline d'inspection, les verdicts, les règles, les filtres et les bannissements. |
| [Configuration](configuration.md) | Les sections de `config/shieldon.php`, les paramètres modifiables à l'exécution, ainsi que les pages destinées aux visiteurs et leurs traductions. |

## Protection

| Document | Ce qu'il couvre |
|---|---|
| [Composants de règles](rule-components.md) | Ordonnancement et activation des étapes dans le panneau, vérification de l'ordre, composants créés sans code, test d'une requête. |
| [Pot de miel](honeypot.md) | URL leurres dissimulées dans votre JavaScript qui bannissent quiconque en sollicite une. |
| [Sondes de scanners](scanner-probes.md) | Refus des chemins testés par les scanners de vulnérabilités et bannissement de ceux qui insistent. |
| [Bannir les requêtes émises pour d'autres sites](cross-site-bans.md) | Pourquoi une requête émise par un navigateur pour un autre site n'est pas bannie par défaut, et l'option qui active ce bannissement. |
| [Le cookie JavaScript](javascript-cookie.md) | Soumission d'un défi aux clients qui n'exécutent pas JavaScript, tout en maintenant le fonctionnement des clients AJAX et API. |
| [Pilotes CAPTCHA](captcha.md) | Image, preuve de travail, puzzle coulissant, reCAPTCHA et Turnstile : ce que chacun prouve et ce qu'il coûte. |

## Exploitation

| Document | Ce qu'il couvre |
|---|---|
| [Alertes](alerts.md) | Alertes de bannissement par e-mail, Slack, Discord et Telegram, et protection contre l'inondation d'alertes. |
| [Pare-feux en périphérie](edge-firewalls.md) | Envoi des bannissements permanents vers Cloudflare, AWS WAF, Google Cloud Armor ou Azure WAF, et lecture de l'adresse du client derrière un pare-feu en périphérie. |
| [Blocage sur le serveur avec fail2ban](fail2ban.md) | Blocage des adresses bannies sur un serveur unique accessible directement. |
| [Exécution sur plusieurs serveurs](several-servers.md) | Quel état réside où et ce que chaque serveur doit partager. |
| [Limitations connues](known-limitations.md) | Compromis à connaître. |

## Panneau d'administration et automatisation

| Document | Ce qu'il couvre |
|---|---|
| [Panneau d'administration](admin-panel.md) | Les pages du panneau, le journal d'audit, la page System et votre propre logo. |
| [Comptes du panneau](panel-accounts.md) | Comptes, rôles et permissions, authentification à deux facteurs, et connexion via les utilisateurs de votre application. |
| [API REST](api.md) | Clés d'API, points de terminaison, erreurs, limites et document OpenAPI. |
| [openapi.json](../../3.x/openapi.json) | Le document OpenAPI 3.1 de l'API REST, maintenu en cohérence avec le code par un test. |
| [Agents IA et MCP](mcp.md) | Le serveur MCP, ses outils, les approbations et limites strictes, et la connexion d'un client. |
| [Commandes Artisan et la façade](artisan.md) | Chaque commande, la façade `Shieldon` et les événements. |

## Au-delà de Laravel

| Document | Ce qu'il couvre |
|---|---|
| [Extension](extending.md) | Étapes, pilotes CAPTCHA et paramètres personnalisés. |
| [Sans Laravel](without-laravel.md) | PHP brut et WordPress : le contrôleur frontal, le pot de miel, les sondes, les alertes et la synchronisation en périphérie. |

## Mise à niveau

[UPGRADE.md](../../../UPGRADE.md) répertorie ce qui a changé depuis la version 2.x et explique comment migrer une installation 2.x ; [CHANGELOG.md](../../../CHANGELOG.md) liste les modifications par version.

## Pour les contributeurs

Les documents dans `design/` constituent les contrats de conception qui servent de référence au code et aux revues. Les utilisateurs n'en ont pas besoin.

| Document | Ce qu'il couvre |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Objectifs, couches, flux des requêtes, patrons de conception, arborescence des répertoires, bases de sécurité et de performance, tests. |
| [EDGE.md](../../3.x/design/EDGE.md) | Conception de la synchronisation avec les pare-feux en périphérie et communication de chaque pilote avec son fournisseur. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Ce qui a été réalisé à chaque phase et ce qui est prévu pour la suite. |
