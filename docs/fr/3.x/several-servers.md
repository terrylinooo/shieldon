# Exécution sur plusieurs serveurs

[Toute la documentation](README.md)

Shieldon fonctionne de la même manière sur un seul serveur et sur plusieurs
serveurs applicatifs, VM ou conteneurs derrière un répartiteur de charge, à
condition qu'ils partagent l'état ci-dessous. Cette page répertorie quel état
réside où, ce qui doit être partagé, ce qui casse lorsque ce n'est pas le cas,
et comment exécuter les workers de file d'attente, le planificateur et les
proxys de confiance entre plusieurs serveurs.

Un serveur unique n'a besoin de rien de tout cela : les valeurs par défaut y
fonctionnent, et `php artisan shieldon:doctor` émet seulement un avertissement
(sans jamais échouer) sur ce qui cesserait de fonctionner dès qu'un deuxième
serveur s'ajoute.

## En bref

Derrière un répartiteur de charge, chaque serveur doit partager une même base de
données, un même magasin de cache prenant en charge les verrous atomiques
(`redis`, `memcached`, `database` ou `dynamodb`) pour les compteurs, le cache
des paramètres et le verrou de synchronisation périphérique, ainsi que la même
`APP_KEY`. Sinon, chaque serveur compte de son côté et un client répartissant
ses requêtes sur plusieurs serveurs passe sous les limites. Exécutez les
commandes planifiées avec `->onOneServer()`.

Les paramètres, l'ordre du pipeline et les composants créés dans le panneau
sont mis en cache dans `settings.cache_store` et actualisés lorsqu'ils
changent : avec un magasin partagé par tous les serveurs, la requête suivante
voit immédiatement le changement ; avec un cache par serveur (`file`, `array`),
ou pendant qu'un déploiement progressif (rolling deploy) exécute encore l'ancien
code, un serveur peut avoir jusqu'à un `settings.cache_ttl` de retard.

## Où réside chaque état

| État | Emplacement (Laravel) | Partagé par |
|---|---|---|
| Règles (bannissements, autorisations, bannissements temporaires et leurs tentatives d'escalade) | base de données, `shieldon_rules` | la base de données |
| Journaux | base de données, `shieldon_logs` (écrits par un job en file d'attente) | la base de données |
| Paramètres modifiés dans le panneau, ordre du pipeline et interrupteurs | base de données, `shieldon_settings`, mis en cache dans `shieldon.settings.cache_store` | la base de données ; le magasin de cache pour que les changements atteignent tous les serveurs immédiatement |
| Composants créés dans le panneau | base de données, `shieldon_components`, mis en cache comme les paramètres | la base de données ; le magasin de cache |
| Comptes du panneau, journal d'audit, clés API, requêtes en attente d'approbation | base de données, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | la base de données |
| Logo du panneau, plages périphériques actualisées | base de données, `shieldon_files` (plages mises en cache comme les paramètres) | la base de données |
| État de la synchronisation périphérique (dernière exécution, entrées détenues) | base de données, `shieldon_edge_syncs`, `shieldon_edge_entries` | la base de données |
| Compteurs des filtres (fréquence, cookie, referer, multisession), sondes comptées avant bannissement, bassins de limite de session, jetons CAPTCHA utilisés, limite d'erreurs du puzzle à glissière, budgets de requêtes des robots de confiance, limitation des alertes | magasin de cache `shieldon.counters.cache_store` (`CounterStore`) | le magasin de cache |
| Réponses DNS pour les règles robots de confiance et rDNS | magasin de cache `shieldon.dns.cache_store` | rien de requis : un cache par serveur effectue simplement une nouvelle résolution |
| Verrou de synchronisation périphérique | magasin de cache `shieldon.edge.lock_store` | le magasin de cache |
| Verrous autour des changements de pipeline et des demandes d'approbation | magasin de cache `shieldon.settings.cache_store` | le magasin de cache |
| Identifiant de session (les filtres multisession et de limite de session comptent d'après lui) | le cookie de session du visiteur, chiffré avec `APP_KEY` ; les compteurs sont dans le magasin de compteurs | la même `APP_KEY` sur chaque serveur (quel que soit le pilote de session) |
| Jetons CAPTCHA | le formulaire du visiteur, signé avec `APP_KEY` (ou `SHIELDON_CAPTCHA_SECRET`) | la même clé sur chaque serveur |
| Copies mises à l'échelle des arrière-plans du puzzle à glissière | `shieldon.captcha.drivers.slider.cache_path`, sur le disque propre de chaque serveur | rien de requis : chaque serveur décode une image une fois |
| Fichier piège du pot de miel | `shieldon.honeypot.file`, versionné avec l'application ; ses routes dans le cache des routes | le déploiement : chaque serveur reçoit le même fichier et exécute `route:cache` avec |

La [page Système](admin-panel.md) du panneau affiche les premières lignes de
ce tableau pour l'installation en cours, sous « Où sont conservées les
données » : les magasins de cache des compteurs et des paramètres avec leur
pilote, la connexion à la base de données et les tables des règles, journaux et
paramètres, ou la classe liée à la place du magasin de Shieldon, et si chaque
serveur partage chacun d'eux (`file` est marqué « un seul serveur », `array` « ne
compte rien »). L'[API REST](api.md) expose ces informations sous `storage`
dans `GET /system`.

Les CAPTCHA image, preuve de travail et puzzle à glissière ne conservent rien
en session : leurs jetons sont signés pour l'IP du visiteur et marqués comme
utilisés dans le magasin de compteurs, si bien qu'un jeton émis par un serveur
n'est accepté par un autre que lorsque chaque serveur dispose de la même
`APP_KEY` (ou du `secret` du pilote sous `shieldon.captcha.drivers`) et du même
magasin de compteurs. La limite d'erreurs du puzzle à glissière et ses jetons
résident également dans le magasin de compteurs, ils fonctionnent donc entre
serveurs qui le partagent. reCAPTCHA et Turnstile sont vérifiés auprès du
fournisseur.

Dessiner un CAPTCHA consomme du CPU sur chaque page de défi, mesuré sur le
conteneur de test (PHP 8.4, sans extension de couverture) : environ 1,0 ms pour
le CAPTCHA image, environ 3,6 ms pour le puzzle à glissière (deux images, une
page d'environ 30 Ko), rien pour la preuve de travail, dont le coût est côté
navigateur. Une image d'arrière-plan du puzzle à glissière propre au site est
décodée une fois par serveur (un PNG de 12 MP prend 95 à 145 ms et 83 Mo), puis
une copie mise à l'échelle est lue depuis `slider.cache_path`
(`storage/framework/cache/shieldon`, sur le disque propre de chaque serveur).
Consultez [Pilotes CAPTCHA](captcha.md).

## Ce qui doit être partagé

- **Une seule base de données** pour tous les serveurs (la connexion par
  défaut, ou `SHIELDON_DB_CONNECTION`). Exécutez les migrations une seule fois.
- **Un seul magasin de cache avec verrous atomiques** pour les compteurs, le
  cache des paramètres et le verrou de synchronisation périphérique : `redis`,
  `memcached` ou `database` (et `dynamodb`). Les
  [verrous atomiques](https://laravel.com/docs/12.x/cache#atomic-locks) de
  Laravel et `onOneServer()` exigent que chaque serveur communique avec le
  même serveur de cache central. Faites pointer `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` et `shieldon.edge.lock_store` vers celui-ci,
  ou laissez-les à null et faites-en le magasin par défaut (`CACHE_STORE`).
- **La même `APP_KEY`** (et `SHIELDON_CAPTCHA_SECRET` lorsqu'elle est définie)
  sur chaque serveur. Les filtres de session (`MultiSessionFilter`,
  `SessionLimitFilter`) comptent d'après l'identifiant de session dans le
  cookie du visiteur, jamais d'après ce que contient la session, et Laravel
  conserve un identifiant valide issu du cookie sur n'importe quel serveur qui
  le déchiffre, même lorsque le pilote de session de ce serveur n'a aucune
  donnée pour lui. Ils ont donc besoin du magasin de compteurs partagé et d'une
  unique `APP_KEY`, pas d'un pilote de session partagé ni de sessions persistantes
  (sticky sessions) ; votre application peut toutefois toujours avoir besoin
  d'un pilote de session partagé pour ses propres données. La même clé
  déchiffre également les identifiants périphériques enregistrés dans le
  panneau.

## Ce qui casse lorsque ce n'est pas partagé

- **Compteurs dans le magasin `file` (ou `array`).** Chaque serveur compte de
  son côté. Un attaquant qui répartit ses requêtes sur N serveurs envoie N fois
  la limite avant qu'un filtre ne se déclenche ; un jeton CAPTCHA déjà utilisé
  sur un serveur est accepté à nouveau sur un autre, et chaque serveur dépense
  son propre budget de requêtes pour les robots de confiance. `array` est pire :
  il oublie tout après chaque requête, rien ne se déclenche donc même sur un
  seul serveur.
- **Paramètres mis en cache dans le magasin `file`.** Une modification effectuée
  dans le panneau est écrite dans le cache du serveur qui l'a traitée ; les
  autres conservent les anciens paramètres jusqu'à expiration de leur entrée
  (`shieldon.settings.cache_ttl`, une heure par défaut). Définissez `cache_ttl`
  à 0 pour lire la table à chaque requête à la place, ou partagez le magasin.
  Les verrous autour des modifications du pipeline et autour des demandes
  d'approbation ne tiennent que sur un seul serveur.
- **Le verrou périphérique dans le magasin `file` ou `array`.** Deux serveurs
  (ou, avec `array`, deux processus) peuvent se synchroniser en même temps. La
  synchronisation finit par converger de toute façon, mais certains
  fournisseurs refusent les modifications concurrentes (Cloudflare n'autorise
  qu'une opération en masse à la fois ; AWS WAF et Azure vérifient un jeton de
  verrou).
- **Une `APP_KEY` différente sur chaque serveur.** Un serveur qui ne parvient
  pas à déchiffrer le cookie de session démarre une nouvelle session, que le
  filtre multisession compte comme une session supplémentaire et la limite de
  session comme une place supplémentaire : de vrais visiteurs reçoivent un
  défi ou sont mis en file d'attente. Un jeton CAPTCHA signé sur un serveur est
  refusé sur un autre.

`php artisan shieldon:doctor` avertit pour chacun des magasins ci-dessus ; il ne
peut pas vérifier si chaque serveur possède la même `APP_KEY`.

## Workers de file d'attente

Les journaux, les notifications et la synchronisation périphérique après un
bannissement sont des jobs en file d'attente. Exécutez des workers sur autant de
serveurs que vous le souhaitez, tous sur la même connexion de file (`redis`,
`database`, `sqs`, ...) : chaque job s'exécute une fois, sur le worker qui le
prend en charge. `SendAlertSummaries` et `SyncEdgeFirewall` réclament leur
travail dans les magasins partagés de compteurs et de verrous, afin que deux
workers n'envoient jamais le même résumé ni ne synchronisent en même temps. Sur
la connexion `sync`, le travail s'exécute pendant la requête sur le serveur qui
l'a reçue.

## Planification

Exécutez le planificateur de Laravel (`php artisan schedule:run` chaque minute)
sur tous les serveurs, ou sur un seul. Avec plusieurs serveurs, marquez les
tâches qui agissent sur la base de données partagée ou un fournisseur afin
qu'elles ne s'exécutent qu'une fois par cluster.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
exige que le magasin de cache par défaut soit `database`, `memcached`,
`dynamodb` ou `redis`, partagé par chaque serveur (ou
`Schedule::useCache('redis')`) :

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` prend également lui-même le verrou périphérique, donc
  une deuxième exécution qui démarrerait malgré tout passe son tour (code de
  sortie 0) ; `onOneServer()` évite qu'elle ne démarre tout court.
- `shieldon:edge-ranges` stocke les plages dans la base de données (la table
  `shieldon_files`), où chaque serveur lit la même copie, un seul serveur qui
  les actualise suffit donc. Chaque serveur voit une actualisation immédiatement
  lorsque le magasin de cache des paramètres est partagé, sinon lorsque sa
  copie en cache expire (`cache_ttl`) ; un worker longue durée (Octane) relit
  le cache au plus une fois par minute. Seul `--path`, qui écrit un fichier
  pour PHP pur, est par serveur : exécutez-le sur chaque serveur, ou placez le
  répertoire sur un stockage qu'ils partagent.

## Proxys de confiance derrière un répartiteur de charge et une périphérie

L'adresse du client doit survivre à chaque saut :

- **Un répartiteur de charge uniquement.** Configurez `TrustProxies` de Laravel
  avec les adresses ou le sous-réseau du répartiteur de charge ; Shieldon lit
  `Request::ip()`.
- **Une périphérie (Cloudflare, CloudFront, Google, Azure Front Door) devant un
  répartiteur de charge.** Définissez `SHIELDON_TRUSTED_PROXY_PRESET` sur la
  périphérie et listez le sous-réseau du répartiteur de charge dans
  `shieldon.trusted_proxies.proxies` : Shieldon fait alors confiance aux plages
  de la périphérie et à votre répartiteur de charge, et parcourt
  `X-Forwarded-For` depuis la droite en dépassant les deux. Consultez
  [Pare-feux périphériques](edge-firewalls.md).
- Configurez également `TrustProxies` pour le reste de l'application, et faites
  en sorte que les serveurs ne soient joignables qu'à travers le répartiteur de
  charge, sinon un client peut se connecter directement et indiquer n'importe
  quelle adresse dans les en-têtes.
- Listez les adresses des serveurs, du répartiteur de charge et de la passerelle
  NAT dans `shieldon.edge.never_block` et dans la liste d'autorisation IP, afin
  qu'elles ne soient jamais poussées vers la périphérie ni bannies.

## Sans Laravel

Les mêmes règles s'appliquent à un site en PHP pur :

- Conservez les règles, les journaux, les paramètres et l'état de
  synchronisation périphérique dans une seule base de données via les dépôts
  PDO (`PdoRuleRepository`, `PdoLogRepository`, `PdoSettingsRepository`,
  `PdoEdgeStateRepository`).
- Conservez les compteurs dans un magasin partagé par chaque serveur :
  `PdoCounterStore` sur la même base de données (atomique), ou
  `SimpleCacheCounterStore` sur un cache PSR-16 partagé tel que Redis
  (lecture-puis-écriture, donc des requêtes concurrentes peuvent perdre un
  incrément). Un cache par serveur (APCu, fichiers) compte sur chaque serveur
  séparément, comme ci-dessus.
- Donnez à `ImageCaptcha`, `ProofOfWorkCaptcha` ou `SliderCaptcha` le même
  secret sur chaque serveur.
- Exécutez `EdgeSync` et `PruneExpired` via cron sur un seul serveur, ou posez
  votre propre verrou autour d'eux.
- `EdgeRanges::load($edge, $directory)` lit les fichiers sur le disque local :
  actualisez-les sur chaque serveur (`EdgeRanges::write()`), ou placez le
  répertoire sur un stockage partagé. `EdgeRanges::toArray()` et `fromArray()`
  vous permettent à la place de conserver les plages actualisées dans un
  magasin de votre choix.

## Voir aussi

- [Installation](installation.md).
- [Sans Laravel](without-laravel.md).
