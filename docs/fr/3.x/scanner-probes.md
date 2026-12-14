# Sondes de scanners

[Toute la documentation](README.md)

Les scanners de vulnérabilités testent les mêmes chemins sur tous les sites : `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, ou encore le nom d'un web shell. L'étape `ProbeRule` refuse ces requêtes et bannit un client qui insiste. Cette page couvre le bannissement, le catalogue de chemins, la manière de choisir les groupes et d'écrire des motifs, la raison pour laquelle vos propres routes l'emportent toujours, et la façon dont l'étape intercepte les requêtes auxquelles aucune route ne répond. En dehors de Laravel, consultez [Sans Laravel](without-laravel.md).

## Ce qu'elle fait

`ProbeRule` refuse une requête vers un chemin de sonde, quelle que soit la méthode, la journalise avec le motif `scan_probe`, et bannit le client dès qu'il a effectué `probes.ban_after` requêtes de ce type dans un intervalle de `probes.ban_window` secondes (3 en 10 minutes par défaut) pendant `probes.ban_seconds` (un jour ; `0` ou `null` pour un bannissement définitif, ce qui le pousse également vers les [pare-feux en périphérie](edge-firewalls.md)). Chaque sonde est refusée dans tous les cas : le seuil épargne seulement une personne qui aurait suivi un lien périmé, là où un scanner en essaie des dizaines.

- Le compteur est conservé dans le cache des compteurs, il est donc partagé entre vos serveurs lorsque le cache l'est (un pilote `array` l'oublie après chaque requête, de sorte que rien n'est banni tant que `ban_after` est supérieur à 1 ; le diagnostic le signale).
- Il additionne la fenêtre en cours et la précédente, afin qu'un scanner qui espace ses sondes à la limite de la fenêtre soit tout de même comptabilisé.
- Il compte un client IPv6 par son réseau (`ipv6_prefix`, `/64` par défaut), comme le fait le filtre de fréquence ; chaque adresse interceptée par le compteur est bannie.
- Les requêtes arrivant simultanément n'enregistrent qu'un seul bannissement.
- Le bannissement fait l'objet d'une [alerte](alerts.md) `probe_ban`, qui est désactivée par défaut dans `notifications.events`, car les sondes font partie du bruit de fond de tout site public.

## Le catalogue

Les chemins sont organisés par groupes, maintenus dans `Shieldon\Core\Probes\DefaultCatalogue` et mis à jour avec le paquet :

| Groupe | Exemples |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, à n'importe quelle profondeur |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (pas `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` à n'importe quelle profondeur ; `/pma/`, `/adminer/` depuis la racine |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | Chemins Drupal, Joomla, Magento, TYPO3 et autres CMS |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/` ; `/actuator/` depuis la racine |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` et ses archives, `backup.zip`, `site.tar.gz`, `*.php.bak` et autres copies d'éditeurs ; `/backup/`, `/backups/` depuis la racine |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | Chemins de routeurs, passerelles VPN, Exchange, Tomcat, WebLogic et Solr |
| `php_files` | Toute URL en `.php`, `.asp`, `.aspx` ou `.jsp` ; désactivé par défaut, pour une application qui n'en sert aucun |

Un motif constitué d'un mot ordinaire (`backups`, `adminer`, `actuator`) ne correspond que depuis la racine, de sorte que `/settings/backups` reste le vôtre.

## Choisir les groupes et les motifs

Dans `config/shieldon.php` :

| Clé | Ce qu'elle contient |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Conservez-la afin que les mises à jour apportent les chemins adoptés par les scanners depuis ; remplacez-la pour maintenir votre propre liste. |
| `probes.extra` | Vos propres groupes, ou des motifs ajoutés à un groupe du même nom. |
| `probes.disabled_groups` | Groupes désactivés. |
| `probes.enabled_groups` | Groupes de `DefaultCatalogue::OFF` activés. |
| `probes.patterns` | Vos propres motifs. |
| `probes.exceptions` | Chemins qui ne sont jamais des sondes : ceux que votre site sert sans route, ou servait autrefois (un site qui a quitté WordPress conserve d'anciens liens vers `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | Le bannissement. |
| `probes.ban_cross_site` | Indique si une requête émise pour un autre site bannit également ; voir [Cas sans bannissement](#cas-sans-bannissement). |
| `probes.catch_unrouted` | Indique si le middleware global `CatchProbes` s'exécute ; voir [ci-dessous](#intercepter-les-sondes-sans-route). |

`DefaultCatalogue::OFF` énumère les groupes désactivés sauf si vous les activez (`php_files`), et les deux paramètres de groupes ne conservent que vos écarts par rapport à cette liste. Un groupe ajouté par une version ultérieure est activé, à moins que cette version ne le livre dans `OFF` parce qu'il risque d'englober des chemins servis par une application ordinaire ; dans les deux cas, les choix que vous avez enregistrés demeurent tels quels.

Sur la page [Composants de règles](rule-components.md) du panneau, la carte de l'étape active et désactive les groupes, accepte vos propres motifs et exceptions, règle le bannissement, liste les motifs de chaque groupe et teste un chemin par rapport aux options enregistrées, en indiquant la route qui y répond s'il y en a une (et si cette route se contente de rechercher le chemin, voir ci-dessous) ; elle signale également lorsque l'étape est désactivée, auquel cas elle ne refuse rien. Les paramètres du panneau supplantent la configuration, comme partout ailleurs.

## Écrire un motif

Un motif s'écrit de la même manière que ceux du catalogue, sans expression régulière :

| Motif | Correspond à |
|---|---|
| `/wp-login.php` | Ce chemin exact, depuis la racine. |
| `/wp-admin/` | Un `/` final : ce chemin et tout ce qui se trouve dessous. |
| `/*.sql` | `*` représente n'importe quels caractères à l'intérieur d'un seul segment. |
| `**/.env` | Un premier segment `**` correspond à n'importe quelle profondeur : `/.env`, `/api/.env` et `/laravel/core/.env` tout autant. |

La casse n'est pas prise en compte. Un motif nécessite au moins 3 caractères en dehors de `*` et `/`, et au maximum 8 astérisques, afin qu'aucun motif ne puisse capturer tous les chemins. Un motif ne peut pas terminer un segment par un point, qu'aucun chemin comparé ne conserve.

Les chemins sont comparés après décodage et résolution, avec `\` lu comme `/`, chaque segment tronqué à un octet NUL et sans points ni espaces finaux, de sorte que `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` et `/.env.` correspondent tous à `/.env`.

## Une route de votre application l'emporte toujours

Un chemin auquel une route répond n'est jamais une sonde, quoi que disent les motifs : une application qui sert `/info.php` le conserve.

- Les routes qui répondent à n'importe quoi ne comptent pas : la route `fallback`, une route fourre-tout (uniquement des paramètres, dont l'un accepte `/`, comme `/{any}` avec `->where('any', '.*')` ou `->where('page', '.+\.html')`) ainsi que les pièges du pot de miel.
- Une route qui recherche le chemin compte tant qu'elle sert le chemin, et cesse de compter lorsqu'elle répond 404 : une route composée uniquement de paramètres (`/{user}/{repo}`, `/{slug}`), ou un préfixe suivi d'un paramètre qui accepte `/` (`storage/{path}`, qui sert le disque local, `/docs/{path}`). Ainsi `/{slug}` conserve `/backup` s'il dispose d'une telle page et le refuse sinon, et `/storage/exports/data.sql` se télécharge tant que le fichier est présent. Cela vaut aussi lorsque le middleware `shieldon` se trouve sur cette route, ou est global : le pare-feu a laissé passer la requête, la route a répondu 404, et l'étape des sondes seule examine de nouveau la requête (aucune autre étape ne compte la requête deux fois), à moins qu'une étape n'ait autorisé la requête d'emblée (la liste d'autorisation, un robot de confiance).
- Le fait qu'un paramètre accepte `/` est déterminé en testant son motif sur des chemins d'exemple, si bien qu'un motif inhabituel peut être manqué ; donnez un segment fixe à une telle route, ou listez ses chemins dans les exceptions.
- La recherche utilise le schéma et l'hôte vus par l'application (routes de domaine, routes `https`, hôte transmis par un proxy de confiance) et ne lie jamais de modèle de route, afin que la requête en cours conserve ses modèles.
- Un chemin auquel une route répond uniquement pour d'autres méthodes (une erreur 405) n'est pas intercepté non plus.

`shieldon:doctor` liste les chemins du catalogue auxquels répondent vos routes fixes, afin que vous puissiez vérifier si la route est voulue (ajoutez le chemin à `probes.exceptions` pour l'indiquer) ou si elle sert quelque chose qu'elle ne devrait pas exposer.

### Applications monopages et routes fourre-tout

Une application monopage, ou une route fourre-tout, envoie chaque chemin vers un seul gestionnaire, de sorte qu'aucun chemin de sonde n'est jamais considéré comme « vôtre » par l'étape, et elle refuse chacun d'eux avant que le gestionnaire ne s'exécute. Chaque requête traitée par cette route lit les paramètres et compare son chemin au catalogue (tous deux construits une fois par conteneur) avant l'exécution du gestionnaire. Si votre front-end route un chemin figurant dans un motif (une page `/backups`, un écran `/adminer`), ajoutez-le à `probes.exceptions`, ou désactivez son groupe ; le testeur du panneau vous indique quel motif intercepte un chemin.

## Intercepter les sondes sans route

![Comment une sonde de scanner atteint le pare-feu : les 404 sans route sont interceptées par le middleware global CatchProbes, les routes fourre-tout telles que fallback ou /{any} avec where('any', '.*') sont arrêtées sur RouteMatched avant l'exécution de leur gestionnaire, les routes de recherche ne sont vérifiées que lorsqu'elles répondent 404 (en ne réexécutant que l'étape des sondes si le pare-feu a déjà tourné), et les routes fixes de l'application l'emportent toujours.](../../images/probes.svg)

La plupart des sondes ne correspondent à aucune route, de sorte que le middleware `shieldon`, qui s'exécute sur les routes, ne les voit jamais. Le fournisseur de services ajoute `CatchProbes` à la fin du middleware global (`probes.catch_unrouted`, activé par défaut) et écoute l'événement `RouteMatched` du routeur :

- Lorsque le routeur choisit la route `fallback` ou une route fourre-tout pour une sonde, le pare-feu répond avant l'exécution du gestionnaire de la route, afin que celui-ci ne la voie jamais.
- Dans le cas contraire, le middleware laisse passer la requête et n'agit que sur une 404. Il compile alors le catalogue (une fois par conteneur : par requête sous Octane également, comme le pipeline) et, s'il s'agit d'une sonde, exécute le pare-feu sur la requête.

Une requête à laquelle répond l'une de vos routes fixes, page d'accueil comprise, ne coûte qu'une lecture de statut et rien d'autre ; le pare-feu ne s'exécute qu'une fois par requête quel que soit l'emplacement de l'un et de l'autre. Une requête dont l'en-tête `Host` est refusé par Symfony (pas un nom d'hôte, ou pas l'un de vos hôtes de confiance) est tout de même inspectée et journalisée ; aucune de vos routes n'est considérée comme la servant.

Le diagnostic avertit lorsque rien ne permet à l'étape de voir ces requêtes : `CatchProbes` retiré du middleware global, ou `catch_unrouted` désactivé sans que le middleware `shieldon` ne s'y trouve. Une page mise en cache devant l'application (un CDN, un fichier statique servi par le serveur web) n'atteint jamais PHP ; il en va de même pour une sonde à laquelle le serveur web répond lui-même, comme `/.git/config` sous une règle qui refuse les fichiers commençant par un point.

## Cas sans bannissement

Le reste fonctionne comme pour le [pot de miel](honeypot.md) :

- Une adresse interne est refusée mais jamais bannie.
- Un bannissement manuel reste tel quel.
- Un client qui revendique l'agent utilisateur d'un robot de confiance sans être vérifié est banni pendant 10 minutes au maximum.
- Une requête de navigateur émise pour un autre site (une balise `<img>` sur une page tierce pointant vers `/.env`) est refusée mais non bannie à moins d'activer `probes.ban_cross_site` ; consultez [Bannir les requêtes émises pour d'autres sites](cross-site-bans.md) pour savoir ce que cette option intercepte et ce qu'elle n'intercepte pas.

Conservez l'étape en dessous de la règle IP, des règles stockées et des robots de confiance, comme par défaut ; autorisez vos propres scanners de sécurité avant de les pointer vers le site.

## Voir aussi

- [Pot de miel](honeypot.md).
- [Bannir les requêtes émises pour d'autres sites](cross-site-bans.md).
- [Composants de règles](rule-components.md) : la carte de l'étape et son testeur de chemin.
