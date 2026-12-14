# Configuration

[Toute la documentation](README.md)

Shieldon se configure dans `config/shieldon.php`, et bon nombre de ses options peuvent également être modifiées à l'exécution depuis le panneau d'administration. Cette page met en correspondance les sections du fichier avec les pages qui les expliquent, précise quelles options le panneau peut modifier et comment les valeurs stockées sont mises en cache, et présente les pages destinées aux visiteurs ainsi que leurs traductions.

## config/shieldon.php

Tout se trouve dans `config/shieldon.php`, documenté section par section (publiez-le avec `php artisan shieldon:install`) :

| Section | Ce qu'elle contient |
|---|---|
| `enabled` | Désactiver le pare-feu sans retirer le middleware (`SHIELDON_ENABLED`). |
| `stages` | Les règles et filtres à exécuter, dans l'ordre. Ajoutez vos propres classes. Voir [Comment ça fonctionne](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Listes et limites de chaque étape. |
| `bans` | Durée du bannissement temporaire et escalade. Voir [Comment ça fonctionne](how-it-works.md). |
| `honeypot`, `probes` | Fichier piège et bannissement du pot de miel ; catalogue, groupes, motifs, exceptions et bannissement des sondes de scanners. Voir [Pot de miel](honeypot.md) et [Sondes de scanners](scanner-probes.md). |
| `captcha` | Le pilote CAPTCHA (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), ses clés et la route de défi. Voir [Pilotes CAPTCHA](captcha.md). |
| `pages` | Un lien de contact pour les personnes bloquées par erreur ; l'affichage éventuel du motif sur les pages. Voir [ci-dessous](#pages-et-traductions). |
| `panel` | Chemin du panneau d'administration, domaine, middleware, mode de connexion, délai d'inactivité, nombre de jours du tableau de bord et logo. Voir [Panneau d'administration](admin-panel.md) et [Comptes du panneau](panel-accounts.md). |
| `api`, `mcp` | Clés et limites de l'API REST ; interrupteur et approbations du serveur MCP. Voir [API REST](api.md) et [Agents IA et MCP](mcp.md). |
| `settings` | Comment les paramètres dynamiques sont mis en cache. Voir [ci-dessous](#configuration-dynamique). |
| `logs`, `audit` | Rétention et file d'attente des journaux ; rétention du journal d'audit. |
| `notifications` | Destinataires des alertes (e-mail, Slack, Discord, Telegram, tout canal de notification) et fréquence. Voir [Alertes](alerts.md). |
| `edge`, `trusted_proxies` | Les pare-feux en périphérie et leurs identifiants ; lecture de l'adresse du client derrière une périphérie. Voir [Pare-feux en périphérie](edge-firewalls.md). |
| `database`, `counters`, `dns` | La connexion et les noms de tables, ainsi que les caches pour les compteurs et les réponses DNS. Voir [Exécution sur plusieurs serveurs](several-servers.md). |

La [page System](admin-panel.md) du panneau répertorie chaque variable d'environnement lue par le fichier, avec sa clé de configuration et la valeur en vigueur.

## Configuration dynamique

De nombreuses options peuvent également être modifiées à l'exécution, depuis le panneau d'administration ou avec `Shieldon::updateSettings()` : les listes des règles, les limites et fenêtres des filtres, les bannissements et l'escalade, le pilote CAPTCHA, les options des pages, la rétention des journaux, les événements de notification, les options du pot de miel et des sondes de scanners, l'ordre et les interrupteurs du pipeline, ainsi que les pare-feux en périphérie (`Shieldon\Core\Settings\SettingsSchema` liste les clés). Une valeur enregistrée remplace celle du fichier jusqu'à sa réinitialisation (« Use config value » dans le panneau). La liste des étapes, les connexions et les routes ne sont lues que depuis le fichier, tout comme chaque identifiant à l'exception de ceux des pare-feux en périphérie.

![La page Paramètres : téléversement de votre propre logo et paramètres modifiables à l'exécution pour le pilote CAPTCHA, la rétention des journaux, les événements de notification et les pages visiteurs, chacun affichant sa valeur de configuration.](../../images/panel-settings.png)

Les options d'une étape se trouvent sur sa carte dans la page [Composants de règles](rule-components.md) plutôt que sur la page Paramètres ; celles des pare-feux en périphérie se trouvent sur la page [Pare-feux en périphérie](edge-firewalls.md).

Les paramètres enregistrés sont lus une fois depuis la table des paramètres et mis en cache dans `settings.cache_store` (`null` pour le cache par défaut) pendant `settings.cache_ttl` secondes (une heure ; `0` lit la table à chaque requête). Une modification écrit immédiatement les nouveaux paramètres dans le cache, de sorte que les serveurs qui le partagent les voient dès la requête suivante ; avec un cache non partagé (`file`), les autres serveurs voient la modification à l'expiration de leur cache. Sous Octane, un worker conserve les paramètres avec lesquels il a démarré jusqu'à son redémarrage.

Chaque requête passant par le middleware `shieldon` a besoin de ces paramètres, quelles que soient les étapes : tant que la table des paramètres n'existe pas, ou lorsque le cache a expiré et que la base de données est inaccessible, ces requêtes échouent au lieu de passer sans contrôle, et il en va de même si une valeur enregistrée modifiée manuellement ne respecte plus le format attendu. Définir `enabled` à `false` court-circuite Shieldon sans les lire.

## Pages et traductions

Les pages de défi, de refus et de file d'attente sont des vues Blade accompagnées de traductions en anglais, chinois traditionnel, chinois simplifié et japonais. Publiez-les pour les modifier :

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Un fichier `layout.blade.php` publié doit conserver `@stack('styles')` à l'intérieur de sa balise `<style>` : la page de défi y pousse les styles du pilote (ceux du puzzle coulissant, ou ceux d'un pilote personnalisé qui implémente `HasStyles`). Un layout publié avant l'existence du pilote coulissant n'en dispose pas, et le puzzle s'affiche sans style ; publiez-le de nouveau ou ajoutez la ligne. `php artisan shieldon:doctor` avertit lorsque le puzzle coulissant est sélectionné et qu'un layout publié ne possède pas le stack, ou qu'une vue de défi publiée ne possède pas le bloc `@push('styles')`.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) ajoute un lien pour les personnes bloquées par erreur : une URL `http(s)` ou `mailto`, ou un chemin ; toute autre valeur est ignorée et journalisée. `pages.show_reason` ajoute le code de motif, tel que `minutely_limit`, aux pages et au JSON ; voir [Comment ça fonctionne](how-it-works.md).

## Voir aussi

- [Installation](installation.md).
- [Commandes Artisan et la façade](artisan.md) : `Shieldon::updateSettings()`.
- [Extension](extending.md) : vos propres paramètres.
