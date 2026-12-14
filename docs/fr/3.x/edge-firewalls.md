# Pare-feux périphériques

[Toute la documentation](README.md)

Shieldon décide qui est banni ; un pare-feu périphérique (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) peut bloquer ces clients avant qu'ils
n'atteignent le serveur. Cette page explique ce qui est poussé et ce qui ne
l'est jamais, la configuration dans Laravel et sur la page Pare-feux
périphériques du panneau, la configuration et les limites de chaque fournisseur,
ainsi que la lecture de l'adresse réelle du client derrière une périphérie. Hors
Laravel, consultez [Sans Laravel](without-laravel.md) ; pour l'architecture de
la synchronisation, consultez [EDGE.md](../../3.x/design/EDGE.md).

- [Ce qui est poussé](#ce-qui-est-poussé)
- [Ce qui n'est jamais poussé](#ce-qui-nest-jamais-poussé)
- [Fonctionnement de la synchronisation](#fonctionnement-de-la-synchronisation)
- [Configuration](#configuration)
- [La page Pare-feux périphériques](#la-page-pare-feux-périphériques)
- [Fournisseurs](#fournisseurs)
- [L'adresse IP réelle du client derrière un pare-feu périphérique](#ladresse-ip-réelle-du-client-derrière-un-pare-feu-périphérique)

## Ce qui est poussé

- **Bannissements permanents et bannissements manuels** : tout bannissement
  manuel (avec ou sans expiration), les bannissements temporaires escaladés en
  bannissements permanents, et les bannissements définitifs demandés par une
  étape (ceux du [pot de miel](honeypot.md) ou des
  [sondes de scanners](scanner-probes.md)). Un bannissement demandé par une
  étape avec une durée d'expiration n'est pas poussé : il provoquerait un
  va-et-vient dans la liste périphérique et risquerait de pousser les
  bannissements manuels au-delà du plafond.
- **Les bannissements temporaires restent dans l'application.** Le pare-feu
  soumet ces visiteurs à un défi, et la résolution du CAPTCHA lève le
  bannissement, ce qu'un client bloqué à la périphérie ne pourrait jamais faire.
- **Les bannissements manuels d'abord, puis les plus récents, jusqu'à un
  plafond** (`SHIELDON_EDGE_MAX_ENTRIES`, 1 000), afin que les bannissements
  automatiques ne prennent jamais la place d'un bannissement manuel. Les
  bannissements plus anciens au-delà du plafond restent dans le pare-feu, qui
  continue de les refuser. Gardez ce plafond dans les limites du fournisseur
  (voir chaque [fournisseur](#fournisseurs)).

## Ce qui n'est jamais poussé

Une entrée n'est jamais poussée lorsqu'elle partage une adresse quelconque avec :

- une plage à usage spécial : espace privé, boucle locale (loopback), lien
  local, CGNAT, documentation, benchmarking, multicast et réservé ;
- `shieldon.edge.never_block` : les adresses et plages que vous listez, comme
  les adresses du serveur lui-même, ses répartiteurs de charge et le bureau ;
- la liste d'autorisation IP en vigueur (paramètres et configuration) ;
- un robot d'indexation vérifié par `TrustedBotRule` (`edge.skip_trusted_bots`,
  activé par défaut).

## Fonctionnement de la synchronisation

Chaque exécution lit la liste du fournisseur, la compare aux bannissements qui
devraient s'y trouver et applique la différence, de sorte que les bannissements
levés et expirés quittent la liste, et qu'une exécution échouée, une panne chez
le fournisseur ou une modification manuelle soient corrigées à l'exécution
suivante. Shieldon supprime tout ce qu'il n'y a pas placé lui-même, donc
**donnez à Shieldon une liste dédiée**, bloquée par une règle WAF. Un
fournisseur indisponible ne ralentit jamais une requête : rien ici ne s'exécute
sur le chemin des requêtes. Aucun SDK cloud n'est nécessaire.

## Configuration

Configurez les fournisseurs sur la page
[Pare-feux périphériques](#la-page-pare-feux-périphériques) du panneau (activez
un fournisseur, remplissez ses champs, « Tester la connexion », « Synchroniser
maintenant »), ou indiquez les fournisseurs et leurs identifiants dans `.env` :

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Les clés des autres fournisseurs suivent le même modèle (`SHIELDON_EDGE_AWS_*`,
`SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`) et correspondent un à un aux
champs sous [Fournisseurs](#fournisseurs) : `shieldon.edge.providers.aws.region`
est `SHIELDON_EDGE_AWS_REGION`. `config/shieldon.php` répertorie chaque clé. Un
fournisseur qui ne peut pas être instancié est signalé avec la clé de
configuration fautive (`shieldon.edge.providers.cloudflare.list_id`), et les
autres continuent de se synchroniser. `never_block` accepte des adresses et des
plages CIDR.

Vérifiez la configuration, puis voyez ce qu'une synchronisation modifierait :

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` vérifie les identifiants et les permissions sans rien modifier ; doctor
vérifie également que chaque fournisseur listé peut être instancié, les
exclusions, le plafond, le mode simulation (dry run), la file d'attente et la
dernière exécution.

Planifiez ensuite la synchronisation, une seule fois pour l'ensemble de vos
serveurs :

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` nécessite un magasin de cache par défaut partagé par tous les
serveurs ; consultez [Exécution sur plusieurs serveurs](several-servers.md).

### La commande de synchronisation et la synchronisation en file d'attente

- `php artisan shieldon:edge-sync [--dry-run]` réconcilie chaque fournisseur
  listé, affiche une ligne par fournisseur (`+added -removed`, conservés,
  écartés, au-delà du plafond ; `-v` détaille les changements) et se termine
  avec le code 1 si l'un d'eux a échoué.
- Avec `edge.sync_on_change` (activé par défaut), un bannissement permanent,
  la levée d'un bannissement permanent, une autorisation, une modification de
  la liste d'autorisation dans les paramètres (`rules.ip.allow`), une escalade ou
  une purge ayant supprimé des règles place une synchronisation en file
  d'attente après `edge.delay` secondes (10) ; une rafale de bannissements ne
  met qu'un seul job en file. Le job n'est jamais réessayé : la planification
  fait converger l'état. Une file d'attente hors service est signalée au
  gestionnaire d'exceptions et ne fait jamais échouer la requête qui a banni.
  Exécutez un worker de file d'attente : sur la connexion `sync`, la requête qui
  bannit attend le fournisseur.
- La commande et le job prennent un même verrou de cache (`edge.lock_store`, 30
  minutes), afin de ne jamais s'exécuter en même temps (sur plusieurs serveurs,
  uniquement lorsque `lock_store` est un magasin partagé : redis, memcached,
  database ou dynamodb ; `shieldon:doctor` avertit pour file et array). Un
  verrou occupé fait que la commande ignore l'exécution (code de sortie 0) et
  le job en planifie un nouveau 30 secondes plus tard (sauf si un bannissement en
  a déjà mis un en file entre-temps).
- `edge.dry_run` fait en sorte que chaque exécution signale seulement ce
  qu'elle modifierait, comme `--dry-run`.
- Les appels aux fournisseurs passent par le client HTTP de Laravel (afin que
  `Http::fake()` fonctionne dans les tests), sans suivre les redirections, dans
  un délai maximal de `edge.timeout` secondes (10).
- Chaque exécution est enregistrée (`shieldon_edge_syncs`,
  `shieldon_edge_entries` ; une simulation ne l'est pas). Le tableau de bord du
  panneau affiche la dernière exécution de chaque fournisseur, et chaque
  bannissement permanent sur la page Règles indique s'il est à la périphérie,
  partiellement, en attente de la prochaine synchronisation ou tenu à l'écart et
  pourquoi (une exclusion, ou un fournisseur incapable de le stocker, comme un
  bannissement IPv6 sans ensemble IPv6 AWS). `GET {panel.path}/api/edge`
  renvoie la même chose.

## La page Pare-feux périphériques

![La page Pare-feux périphériques : onglets pour Vue d'ensemble et chaque fournisseur, tableau État de la synchronisation montrant Cloudflare et AWS synchronisés avec des liens vers leurs adresses retenues, et tableau Plages réseau périphériques.](../../images/panel-edge.png)

La page **Pare-feux périphériques** du panneau (`edge:view` pour la consulter,
`settings:update` pour l'enregistrer) configure les mêmes clés sans
déploiement : l'interrupteur de chaque fournisseur (`edge.drivers`), `dry_run`,
`sync_on_change`, `skip_trusted_bots`, `max_entries`, `never_block`, ainsi que
chaque champ de chaque fournisseur (`edge.providers.<provider>.<field>`).
`delay`, `timeout`, `lock_store` et `queue` sont lus uniquement depuis la
configuration. Les mêmes règles que sur la page Paramètres s'appliquent :

- Une valeur enregistrée ici remplace celle de `config/shieldon.php` et `.env`
  dès la synchronisation suivante, sans déploiement ; « Utiliser la valeur de
  configuration » l'oublie et rétablit celle du fichier. Chaque champ indique
  d'où vient sa valeur. Avec `sync_on_change`, la modification elle-même met
  une synchronisation en file d'attente.
- L'activation d'un fournisseur est refusée s'il ne peut pas être instancié
  (champ manquant ou mal formé), avec le message affiché à côté du champ.
- Les identifiants (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) sont en
  écriture seule : stockés uniquement chiffrés avec `APP_KEY`, jamais renvoyés
  au navigateur, jamais journalisés et jamais inclus dans un message. Voir si
  l'un d'eux est défini et d'où il provient nécessite `edge_credentials:view` ;
  en modifier un nécessite `edge_credentials:update` et une
  [confirmation récente du mot de passe](panel-accounts.md). La page propose
  Saisir ou Remplacer, Effacer (aucun identifiant, même si `.env` en contient
  un) et Utiliser la valeur de configuration. La clé Google doit être le JSON
  lui-même (collé ou chargé depuis son fichier) ; un chemin vers le fichier de
  clé est lu uniquement depuis `config/shieldon.php`, afin que le panneau ne
  puisse pas faire lire des fichiers au serveur.
- Après une rotation de `APP_KEY`, les identifiants stockés ne peuvent plus être
  déchiffrés à moins que l'ancienne clé figure dans `APP_PREVIOUS_KEYS` : ces
  fournisseurs signalent qu'ils sont chiffrés avec une autre clé, et
  `shieldon:doctor` nomme les paramètres à saisir de nouveau.
- **Tester la connexion** (`edge:test`, 10 par minute) instancie le fournisseur
  à partir des paramètres enregistrés, qu'il soit activé ou non, et lit sa
  liste : le nombre d'entrées détenues, ou le message sûr du fournisseur.
  **Synchroniser maintenant** (`edge:sync`, 6 par minute) met immédiatement une
  synchronisation en file d'attente, comme le fait un bannissement, donc
  `dry_run` et le verrou s'appliquent ; sur la connexion `sync`, elle s'exécute
  avant que la page ne reçoive la réponse.
- Le préréglage de proxy de confiance (`shieldon.trusted_proxies.preset`) est
  affiché en lecture seule : il est lu une fois par processus, et une mauvaise
  périphérie attribuerait à chaque visiteur l'adresse de la périphérie elle-même.

Chaque modification effectuée sur la page est enregistrée dans le
[journal d'audit](admin-panel.md).

### Ce que détient chaque fournisseur

![Les adresses bloquées par Cloudflare : l'heure de la synchronisation reflétée par la liste, un formulaire pour bannir et pousser une adresse, et les entrées détenues marquées comme supprimées à la prochaine synchronisation avec des liens vers la page Règles, ainsi que des onglets pour les bannissements en attente et tenus à l'écart.](../../images/panel-edge-blocklist.png)

« Voir les adresses » dans l'état de la synchronisation liste, pour chaque
fournisseur activé, ce qu'il détenait après sa dernière synchronisation. Ces
données sont lues depuis la synchronisation enregistrée, recherchées et
paginées côté serveur, jamais depuis le fournisseur, afin qu'un fournisseur
détenant des dizaines de milliers d'entrées ne soit jamais envoyé d'un bloc.
Les entrées sont listées dans l'ordre textuel de leur adresse (ordre fixe, donc
les pages sont stables, mais IPv4 et IPv6 s'entremêlent) ; la recherche
correspond à une partie d'adresse, et une adresse complète est d'abord écrite
sous sa forme canonique (`2001:0DB8::1` trouve `2001:db8::1/128`). Trois
onglets :

- **Détenues** : les entrées que le fournisseur détenait après la
  synchronisation dont l'heure est affichée sur la page, chacune avec le
  bannissement permanent qu'elle représente (motif, depuis quand, lien vers la
  page Règles) et ce que la prochaine synchronisation en fera : conservée, ou
  « Supprimée à la prochaine synchronisation » avec la raison (plus de
  bannissement permanent, une exclusion telle que `never_block`, ou au-delà du
  plafond).
- **En attente** : les bannissements permanents que le fournisseur ne détient
  pas encore.
- **Tenues à l'écart** : les bannissements permanents que la prochaine
  synchronisation omet, avec l'exclusion correspondante.

Vos bannissements permanents demeurent la source unique de ce qui est poussé ;
les modifications effectuées ici les modifient donc directement :

- **Ajouter une adresse** (`edge:create`) bannit définitivement une adresse,
  comme le fait la page Règles. Les règles contiennent des adresses uniques,
  donc une plage est refusée (gardez une plage hors de la périphérie avec
  `never_block`) ; une adresse qui possède déjà une règle répond 409, à
  modifier sur la page Règles.
- **Supprimer** (`edge:delete`), pour une entrée ou une sélection allant
  jusqu'à 100, demande d'abord comment procéder : lever le bannissement (et les
  compteurs des filtres repartent à zéro, comme sur la page Règles), ou
  conserver le bannissement sur le site et ajouter les adresses à
  `never_block`. Le paramètre d'exécution contient alors la liste en vigueur,
  celle de la configuration incluse, de sorte qu'une modification ultérieure de
  `never_block` dans `config/shieldon.php` ne s'applique qu'après « Utiliser la
  valeur de configuration » ; la boîte de dialogue le précise.

Les deux actions sont stockées en base de données, annoncées par les événements
habituels (`IpBanned`, `IpUnbanned`, `SettingsUpdated`), enregistrées dans le
journal d'audit, et mettent une synchronisation en file d'attente lorsque
`sync_on_change` est activé ; jusqu'à son exécution, l'entrée apparaît comme
en attente ou « Supprimée à la prochaine synchronisation ». Ces modifications
sont limitées à 30 par minute.

### Plages réseau périphériques

La carte **Plages réseau périphériques** affiche les plages auxquelles chaque
[préréglage de proxy de confiance](#ladresse-ip-réelle-du-client-derrière-un-pare-feu-périphérique)
fait confiance, telles que chaque serveur les lit (la copie en base de données,
ou les plages fournies avec Shieldon) : s'il s'agit du préréglage utilisé,
d'où elles proviennent (fournies, actualisées à une date, ou modifiées par un
administrateur à une date, avec l'URL source), le nombre de plages IPv4 et
IPv6, et pourquoi une copie stockée ne peut pas être utilisée le cas échéant.
La liste de chaque périphérie peut être recherchée et paginée, vérifie si une
adresse en fait partie, et modifie cette copie en base de données :

- **Ajouter des plages** (`edge:create`) : outre l'étendue maximale imposée à
  la liste d'un fournisseur (pas de `0.0.0.0/0`, rien de plus large que ce que
  la périphérie autorise), toute plage privée, de boucle locale, de
  documentation ou autre plage à usage spécial est refusée, car aucune
  périphérie ne se connecte depuis l'une d'elles et lui faire confiance
  permettrait à n'importe qui de choisir sa propre IP client. Un répartiteur de
  charge qui vous appartient a sa place dans `shieldon.trusted_proxies.proxies`.
- **Supprimer** (`edge:delete`) demande confirmation, et au moins une plage
  doit subsister.
- **Actualiser** (`edge:update`, 6 par minute) récupère la liste publiée de
  Cloudflare ou d'AWS (le fichier d'Azure change chaque semaine : utilisez
  `shieldon:edge-ranges azure --file` ; Google n'en publie aucune).
- **Réinitialiser** (`edge:update`) supprime la copie, afin que les plages
  fournies s'appliquent à nouveau ; l'option est proposée dès qu'une copie est
  stockée, y compris une copie illisible, afin qu'une copie corrompue puisse
  être nettoyée depuis le panneau.

Une modification s'applique aux plages en vigueur et est stockée dans son
intégralité, datée. Une actualisation remplace la liste par celle du
fournisseur, modifications incluses, et la page le précise. Chaque changement
est écrit dans la base de données et dans le magasin de cache des paramètres,
afin que chaque serveur l'utilise dans la minute, sans déploiement. L'ajout, la
suppression et la réinitialisation sont limités à 30 par minute.

## Fournisseurs

Les noms des fournisseurs sont `cloudflare`, `aws`, `google` (ou `gcp`) et
`azure`. Chaque section indique la configuration avec le moindre privilège, les
champs et les limites dans lesquelles maintenir `max_entries`. La façon dont
chaque pilote communique avec l'API de son fournisseur est décrite dans
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Une **liste IP** au niveau du compte, utilisée par une **règle personnalisée
WAF** sur chaque zone devant bloquer les clients.

1. Créez une liste personnalisée de type IP dans le compte (Manage Account >
   Configurations > Lists), par exemple `shieldon_bans`. Ne l'utilisez pour
   rien d'autre : la synchronisation supprime tout ce qu'elle n'y a pas mis.
2. Ajoutez une règle personnalisée WAF à la zone, expression
   `ip.src in $shieldon_bans`, action Block
   ([utiliser les listes dans les expressions](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Créez un jeton d'API avec l'unique permission **Account Filter Lists Edit**
   pour ce compte
   ([permissions des points de terminaison d'éléments](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Configurez `cloudflare_api_token`, `cloudflare_account_id` et
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*` ; 32 caractères
   hexadécimaux chacun pour les identifiants ; l'identifiant de la liste figure
   dans l'URL de la liste dans le tableau de bord, ou via
   `GET /accounts/{account_id}/rules/lists`).

Limites ([listes personnalisées](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[disponibilité](https://developers.cloudflare.com/waf/tools/lists/#availability),
[API Lists](https://developers.cloudflare.com/waf/tools/lists/lists-api/)) :

- Une liste IP accepte des adresses et plages IPv4 de `/8` à `/32` et IPv6 de
  `/12` à `/128` ; les plages plus larges sont refusées.
- Éléments sur l'ensemble des listes personnalisées : 10 000 en Free, Pro et
  Business, 500 000 en Enterprise ; une seule liste personnalisée en Free.
  Définissez `max_entries` en dessous de la limite de votre offre diminuée de
  ce que contiennent vos autres listes.
- Au plus 1 000 000 modifications d'éléments, et au plus 30 000 requêtes API
  modifiant des éléments, par période de 12 heures. Chaque lot correspond à une
  requête, gardez donc une taille de lot élevée : avec la valeur par défaut de
  1000 et une exécution toutes les cinq minutes, aucune limite n'est
  approchée, mais une taille de lot de 1 pourrait atteindre la limite de
  requêtes.
- Cloudflare ne documente aucun maximum d'éléments par requête ; la taille de
  lot (1000 par défaut, au plus 10 000) est un choix propre au pilote.

### AWS WAF

Deux **IP sets**, un `IPV4` et un `IPV6` (un IP set ne contient qu'une seule
version d'adresse), chacun référencé par une instruction de référence d'IP set
dans une règle Block de l'ACL web. Un seul pilote maintient les deux, afin
qu'aucun bannissement ne soit signalé comme non pris en charge ; ne lui donnez
qu'un seul ensemble et les bannissements de l'autre version seront écartés
comme `unsupported`.

1. Créez les IP sets dans la Région de l'ACL web (pour CloudFront, portée
   `CLOUDFRONT` dans `us-east-1`), par exemple `shieldon-v4` (IPv4) et
   `shieldon-v6` (IPv6), vides. Ne les utilisez pour rien d'autre.
2. Ajoutez une règle à l'ACL web : correspondance « IP set » sur chaque
   ensemble, action Block (ou une seule règle avec une instruction OR sur les
   deux).
3. Créez une identité IAM pour la synchronisation avec uniquement cette
   politique (les deux ARN figurent sur la page de chaque IP set) :

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Avec `aws_scope` défini sur `CLOUDFRONT`, les ensembles sont globaux, leurs
   ARN s'écrivent donc
   `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([actions, ressources et clés de condition pour AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Configurez `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` avec `aws_ipv4_set_id`, `aws_ipv6_set_name` avec
   `aws_ipv6_set_id`, et `aws_scope` (`REGIONAL`, par défaut, ou `CLOUDFRONT`)
   (`SHIELDON_EDGE_AWS_*`). Avec des identifiants temporaires, ajoutez aussi
   `aws_session_token` ; ils expirent, donc ce qui exécute la synchronisation
   doit les renouveler.

Les Régions commerciales et GovCloud (`us-gov-*`) sont prises en charge
([points de terminaison AWS WAF](https://docs.aws.amazon.com/general/latest/gr/waf.html)) ;
les Régions Chine (`cn-*`) et isolées (`*-iso*-*`) sont refusées en tant
qu'erreur de configuration `aws_region`. Les adresses sortent en notation CIDR
(`192.0.2.44/32`) ; toutes les plages sauf `/0` sont acceptées.

Limites ([quotas AWS WAF](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)) :
10 000 adresses en notation CIDR par IP set (fixe ; le pilote refuse d'en
écrire davantage, gardez donc `max_entries` dans la limite de 10 000 par
version) ; 100 IP sets par compte et Région par défaut ; un appel par seconde
vers une action Update et cinq par seconde vers une action Get, par compte et
Région, ce que la taille de lot de 10 000 (par défaut et maximum) respecte
largement à chaque exécution.

### Google Cloud Armor

Une règle de politique de sécurité Cloud Armor ne contient que dix plages
([quotas](https://docs.cloud.google.com/armor/quotas)), les bannissements vont
donc dans des **groupes d'adresses** Network Security référencés par une règle
deny. Un groupe est IPv4 ou IPv6, fixé à la création, tout comme sa capacité
([aperçu](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
le pilote en gère donc deux, un par version (l'un ou l'autre peut être omis).
Les groupes d'adresses nécessitent **Cloud Armor Enterprise** et fonctionnent
uniquement avec des politiques de sécurité backend globales. Le pilote
s'authentifie avec la clé du compte de service, ce qui nécessite l'extension
openssl de PHP.

Configuration ([configurer les groupes d'adresses](https://docs.cloud.google.com/armor/docs/address-groups-using)) :

1. Activez l'API Network Security (`networksecurity.googleapis.com`).
2. Créez les groupes, par exemple :

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Ajoutez une règle deny à la politique de sécurité backend, expression
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Créez un compte de service et une clé JSON pour celui-ci, puis accordez-lui,
   sur le projet, un rôle personnalisé disposant uniquement de
   `networksecurity.addressGroups.get`, `networksecurity.addressGroups.update`
   et `networksecurity.operations.get` (les permissions mentionnées par les
   références
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   et [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems),
   ainsi que la lecture des opérations lancées). Le rôle prédéfini Compute
   Network Admin fonctionne aussi, mais accorde bien plus de droits.
5. Configurez `google_credentials` (la clé JSON elle-même, ou le chemin du
   fichier la contenant, lisible uniquement par la synchronisation),
   `google_ipv4_group` et/ou `google_ipv6_group`, et éventuellement
   `google_project_id` (le `project_id` de la clé par défaut) et
   `google_location` (`global`) (`SHIELDON_EDGE_GOOGLE_*`).

Limites ([quotas](https://docs.cloud.google.com/armor/quotas)) : un groupe
contient jusqu'à la capacité définie à sa création, au plus 150 000 plages IPv4
ou 50 000 plages IPv6 ; un appel modifie au plus 50 000 plages IPv4 ou 20 000
plages IPv6, la taille de lot (1000 par défaut) est donc d'au plus 20 000. La
capacité de tous les groupes au niveau du projet est également décomptée d'un
quota par projet et par organisation, une plage IPv6 comptant triple. Maintenez
`max_entries` dans la capacité des groupes ; au-delà, Google refuse la
modification et le résultat l'indique.

### Azure WAF

Des règles personnalisées avec une condition `IPMatch` dans une politique WAF
**Front Door** ou **Application Gateway**. Le pilote possède les règles nommées
`{prefix}1`, `{prefix}2`, ... (`ShieldonBans1`, ... par défaut) avec les
priorités à partir de `azure_first_priority` (90 à 99 par défaut), et laisse
intacts toutes les autres règles et tous les autres paramètres de la politique
tels qu'il les lit. Une règle contient au plus 600 plages, les bannissements
sont donc répartis sur autant de règles que nécessaire, jusqu'à
`azure_max_rules` (10 par défaut).

1. Créez (ou choisissez) la politique WAF associée au point de terminaison Front
   Door ou à l'Application Gateway. Laissez les priorités
   `azure_first_priority` à `azure_first_priority + azure_max_rules - 1` libres
   : la synchronisation refuse de s'exécuter si une autre règle occupe l'une
   d'elles.
2. Enregistrez une application dans Entra ID, créez un secret client pour
   elle, et attribuez à son principal de service, sur la politique uniquement, un
   rôle personnalisé avec :
   - Front Door : `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     et `/write` ;
   - Application Gateway :
     `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     et `/write`
   ([permissions réseau](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Configurez `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, par défaut, ou `application_gateway`), et
   éventuellement `azure_rule_prefix`, `azure_first_priority`,
   `azure_max_rules`, `azure_values_per_rule`, `azure_match_variable` et
   `azure_ipv6` (ci-dessous) (`SHIELDON_EDGE_AZURE_*` ; `config/shieldon.php`
   liste ceux qu'il lit depuis `.env`).

L'adresse comparée par une règle :

- Front Door dispose de `SocketAddr`, l'adresse qui s'est connectée à Front
  Door, et de `RemoteAddr`, l'adresse client d'origine, provenant généralement de
  `X-Forwarded-For`, que le client peut falsifier
  ([règles de restriction IP](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` est le pair TCP, que Front Door transmet via
  `X-Azure-SocketIP` et ajoute en dernière position à droite dans
  `X-Forwarded-For` ; `RemoteAddr` correspond à `X-Azure-ClientIP`, dont
  Microsoft indique qu'il peut être écrasé arbitrairement par un utilisateur
  ([en-têtes HTTP Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  Le pilote utilise `SocketAddr` par défaut, qu'un client banni ne peut pas
  modifier. `azure_match_variable` doit correspondre à l'en-tête dans lequel
  Shieldon lit l'IP du client : avec `SocketAddr`, lisez `X-Azure-SocketIP`
  (ou l'entrée la plus à droite de `X-Forwarded-For`), jamais
  `X-Azure-ClientIP`, sinon Shieldon bannirait une adresse écrite par le client
  tandis que la règle périphérique en comparerait une autre (un
  `X-Forwarded-For` falsifié pourrait même faire bloquer l'adresse de quelqu'un
  d'autre). Le préréglage de proxy de confiance `azure` lit
  `X-Azure-SocketIP`. Définissez `RemoteAddr` uniquement lorsqu'un proxy de
  confiance se trouve devant Front Door et que Shieldon lit l'adresse qu'il
  transmet.
- Les règles Application Gateway comparent `RemoteAddr`, l'adresse de la
  connexion, et leur `IPMatch` n'accepte que l'IPv4
  ([règles personnalisées](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview)) ;
  les bannissements IPv6 sont écartés comme `unsupported`.
- La documentation Front Door ne précise pas si `IPMatch` accepte l'IPv6, les
  bannissements IPv6 sont donc également écartés à moins que `azure_ipv6` ne
  soit activé ; testez-le sur votre politique avant de l'activer, car une
  écriture refusée bloque également les bannissements IPv4.

Limites ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)) :
100 règles personnalisées par politique pour les deux, partagées avec vos
propres règles ; 600 plages IP par règle personnalisée (Front Door classique)
ou par condition de correspondance (Front Door Standard et Premium) ; 540 plages
IP par condition de correspondance sur Application Gateway, 600 avec CRS 3.2 ou
DRS. `azure_values_per_rule` vaut 600 sur Front Door et 540 sur Application
Gateway par défaut (au plus 600), et les priorités Application Gateway vont de
1 à 100. Le pilote refuse d'écrire plus de
`azure_max_rules × azure_values_per_rule` entrées (6 000 ou 5 400 par défaut) ;
maintenez `max_entries` dans cette limite.

## L'adresse IP réelle du client derrière un pare-feu périphérique

Derrière un pare-feu périphérique, la connexion provient de cette périphérie :
chaque bannissement tomberait sur son adresse. Définissez
`SHIELDON_TRUSTED_PROXY_PRESET` (`shieldon.trusted_proxies.preset`) sur la
périphérie concernée, et Shieldon lira l'adresse client depuis l'en-tête de la
périphérie, uniquement lorsque la connexion provient des plages publiées de
cette périphérie (ou des proxys listés dans `shieldon.trusted_proxies.proxies`),
en parcourant `X-Forwarded-For` depuis la droite. Un seul préréglage à la fois :
les périphéries envoient des en-têtes différents.

| Préréglage | En-tête | Plages de confiance | Sources |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Plages IP de Cloudflare | [En-têtes HTTP](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [API liste IP](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | Serveurs orientés origine de CloudFront (`CLOUDFRONT_ORIGIN_FACING`) | [Comportement d'origine personnalisée](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [syntaxe ip-ranges.json](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (ou `gcp`) | `X-Forwarded-For`, moins l'adresse du répartiteur de charge lui-même | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | le service tag `AzureFrontDoor.Backend` | [En-têtes Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [sécurité d'origine](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [téléchargement des service tags](https://www.microsoft.com/download/details.aspx?id=56519) |

- Le répartiteur de charge de Google ajoute `client, load-balancer` à
  `X-Forwarded-For`, le préréglage saute donc une entrée après chaque saut
  provenant des plages Google, et uniquement dans ce cas ; un reverse proxy qui
  vous appartient devant PHP ne décale pas l'adresse du client.
- `X-Azure-SocketIP` est l'adresse que comparent les règles `SocketAddr` de
  Front Door ; `X-Azure-ClientIP`, modifiable par le client, n'est jamais lu.
- Un AWS Application Load Balancer n'a pas de plages publiées : ajoutez ses
  sous-réseaux dans `proxies`. Derrière CloudFront et un ALB, le préréglage
  fait confiance aux deux.
- Les plages sont livrées avec Shieldon, accompagnées de leur date de
  publication. `php artisan shieldon:edge-ranges [preset]` récupère les listes de
  Cloudflare et d'AWS (ou lit le fichier de service tags d'Azure avec `--file`,
  puisque Microsoft le publie derrière une page de téléchargement) et les stocke
  en base de données (une ligne de la table `shieldon_files`), qui prime alors
  sur les données livrées. Chaque serveur lit cette unique copie, exécutez donc
  la commande sur un seul serveur, chaque semaine. Une requête lit la copie
  depuis le magasin de cache des paramètres (la table en cas de défaut de
  cache, puis une fois par `cache_ttl`), et une actualisation l'écrit
  immédiatement dans le cache ; un worker longue durée la conserve en mémoire
  pendant une minute. Rien n'est récupéré pendant une requête. Google ne
  documente ses plages qu'en prose, elles changent donc avec une nouvelle
  version de Shieldon.
- `shieldon:doctor` avertit lorsque les plages utilisées datent de plus de 90
  jours ou lorsque la copie stockée ne peut pas être lue ou utilisée. Le
  panneau affiche la même copie et permet de la modifier
  ([Plages réseau périphériques](#plages-réseau-périphériques)) ; une
  actualisation ultérieure remplace ces modifications.

Cela ne couvre que la classe `Visitor` propre à Shieldon. Le `TrustProxies`
et `Request::ip()` de Laravel ne sont pas modifiés ; configurez-les donc
également pour le reste de l'application (pour Cloudflare, faites confiance à
ses plages et lisez `CF-Connecting-IP`, ou utilisez un paquet qui le fait).
Avec un répartiteur de charge entre la périphérie et PHP, consultez
[Exécution sur plusieurs serveurs](several-servers.md).

## Voir aussi

- [fail2ban](fail2ban.md) : blocage sur un serveur unique atteint directement,
  sans pare-feu périphérique.
- [EDGE.md](../../3.x/design/EDGE.md) : l'architecture de la synchronisation,
  pour les contributeurs.
- [Commandes Artisan](artisan.md) : `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
