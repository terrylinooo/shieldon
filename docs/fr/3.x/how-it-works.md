# Comment ça fonctionne

[Toute la documentation](README.md)

Cette page explique ce que Shieldon fait d'une requête : la terminologie qu'il emploie, les couches dans lesquelles il défend, le pipeline d'inspection que traverse chaque requête, les verdicts qu'il peut rendre, les règles et filtres qui y conduisent, ainsi que les bannissements qui s'ensuivent. Les pages liées depuis celle-ci détaillent chaque élément.

## Terminologie

| Terme | Signification |
|---|---|
| Étape (*Stage*) | Une marche du pipeline d'inspection : une règle ou un filtre. |
| Règle (*Rule*) | Une étape qui décide d'après l'apparence de la requête (son adresse, son agent utilisateur, ses en-têtes, son chemin). |
| Filtre (*Filter*) | Une étape qui décide d'après le comportement du client dans le temps (ses compteurs). |
| Composant (*Component*) | Une étape telle qu'elle apparaît sur la page [Composants de règles](rule-components.md) du panneau ; également une étape construite sur cette page sans écrire de code. |
| Verdict | Ce qu'une étape décide : autoriser (`allow`), refuser (`deny`), soumettre un défi (`challenge`) ou mettre en file d'attente (`queue`). |
| Bloquée (*Blocked*) | Une requête ayant reçu tout verdict autre qu'autoriser (`allow`). Les requêtes bloquées sont journalisées. |
| Robot de confiance (*Trusted crawler*) | Un robot de moteur de recherche (Google, Bing et autres) vérifié par DNS. |
| Bannissement temporaire | Un bannissement qui débute lorsqu'une étape (généralement un filtre) soumet un défi au visiteur ; il prend fin après un certain délai, ou lorsque le visiteur résout le CAPTCHA. |
| Bannissement permanent | Un bannissement qui n'expire jamais de lui-même et qu'un CAPTCHA ne peut pas lever : un bannissement issu d'une escalade, un bannissement manuel sans expiration, ou un bannissement demandé par une étape sans expiration. Ceux-ci, ainsi que les bannissements manuels assortis d'une expiration, sont transmis aux [pare-feux en périphérie](edge-firewalls.md). |
| Bannissement manuel | Un bannissement créé dans le panneau, avec Artisan, la façade, l'API ou un agent IA, avec ou sans date d'expiration. Un CAPTCHA ne peut pas le lever. |
| Bannissement demandé par une étape | Un bannissement qu'une étape demande lorsqu'elle refuse une requête, comme celui du pot de miel : d'une durée d'un jour par défaut, ou sans expiration. |

## Couches

![Les couches de Shieldon : les requêtes traversent d'abord la liste de blocage en périphérie (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) qui rejette les clients bannis, puis une couche serveur optionnelle exécutant fail2ban, puis le middleware pare-feu de votre application PHP et le pipeline d'inspection renvoyant allow, deny 403, challenge CAPTCHA ou queue 503 ; les bannissements temporaires restent dans l'application tandis que les bannissements permanents (par escalade, désactivée par défaut) et les bannissements manuels sont envoyés vers la périphérie et écrits dans un journal pour fail2ban.](../../images/layers.svg)

Shieldon défend par couches successives. De l'extérieur vers l'intérieur, une requête rencontre :

- **Périphérie (*Edge*).** Cloudflare, AWS WAF, Google Cloud Armor ou Azure WAF, devant le serveur. Les bannissements permanents y sont poussés, de sorte qu'un client banni est rejeté avant de coûter quoi que ce soit au serveur. Derrière une périphérie, Shieldon lit la véritable adresse du client dans l'en-tête fourni par celle-ci. Voir [Pare-feux en périphérie](edge-firewalls.md).
- **Serveur** (optionnel). fail2ban, entre la périphérie et l'application. Shieldon ne modifie jamais le pare-feu du serveur lui-même, mais quelques lignes de votre cru peuvent écrire chaque bannissement permanent dans un journal que fail2ban surveille, afin que le pare-feu du serveur bloque le client avant même que PHP ne s'exécute. Cela convient à un serveur unique que les visiteurs atteignent directement ; derrière une périphérie, le serveur ne voit que l'adresse de la périphérie. Voir [fail2ban](fail2ban.md).
- **Application.** Shieldon s'exécute devant votre code. Ses règles décident d'après l'apparence de la requête, ses filtres d'après le comportement du client ; un client suspect reçoit un CAPTCHA et un bannissement temporaire, et celui qui insiste peut être banni définitivement.

## Le pipeline d'inspection

![Comment une requête traverse le pipeline d'inspection : les étapes s'exécutent dans l'ordre, la règle IP et les règles stockées d'abord, puis les robots de confiance, le pot de miel, les sondes de scanners et les autres règles, puis les filtres ; la première étape qui rend un verdict décide ; allow laisse passer la requête vers l'application, deny répond 403, challenge affiche un CAPTCHA et déclenche un bannissement temporaire, queue répond 503 ; une requête qu'aucune étape ne tranche est autorisée.](../../images/pipeline.svg)

Chaque requête devient un `Visitor` (IP, agent utilisateur, en-têtes, session, méthode, chemin). Le `Firewall` lui fait traverser le pipeline d'inspection : les étapes activées, dans l'ordre (`shieldon.stages`, ou l'ordre enregistré sur la page [Composants de règles](rule-components.md) du panneau). La première étape qui rend un verdict tranche ; un visiteur qui franchit toutes les étapes est autorisé.

L'ordre par défaut, dans `config/shieldon.php` :

| Étape | Activée par défaut | Ce sur quoi elle décide |
|---|---|---|
| `IpRule` | Oui | Les listes d'autorisation et de refus IP dans la configuration et les paramètres. |
| `RuleListRule` | Oui | Les autorisations et bannissements stockés en base de données. |
| `TrustedBotRule` | Oui | Robots de confiance : moteurs de recherche vérifiés par DNS. |
| `HoneypotRule` | Oui (ne fait rien tant que le fichier piège n'existe pas) | Une requête vers une [URL leurre](honeypot.md). |
| `ProbeRule` | Oui | Un chemin testé par les [scanners de vulnérabilités](scanner-probes.md). |
| `UserAgentRule` | Oui | L'agent utilisateur. |
| `HeaderRule` | Oui (ses listes sont vides au départ) | Les en-têtes de la requête. |
| `RdnsRule` | Non | Le nom DNS inverse du client. |
| `FrequencyFilter` | Oui | Le nombre de requêtes envoyées par le client. |
| `CookieFilter` | Non | Le fait que le client ait exécuté ou non le script du [cookie JavaScript](javascript-cookie.md). |
| `RefererFilter` | Non | Les requêtes dépourvues d'en-tête `Referer`. |
| `MultiSessionFilter` | Non | Le nombre de sessions par client. |
| `SessionLimitFilter` | Non | Le nombre de visiteurs en ligne simultanément. |

Conservez les règles avant les filtres : une IP autorisée ou un robot de confiance contourne toutes les étapes situées après sa règle. Une étape désactivée n'est jamais instanciée et ne coûte donc rien. Une requête qu'aucune étape ne tranche reçoit `Verdict::undecided()`, qui équivaut à une autorisation ; consultez [Extension](extending.md) avant de comparer des verdicts dans votre propre code.

## Verdicts

| Verdict | Ce que reçoit le visiteur |
|---|---|
| `allow` | Votre application. |
| `deny` | Une page de refus 403. |
| `challenge` | Une page 403 accompagnée d'un [CAPTCHA](captcha.md). Le résoudre lève le bannissement temporaire du visiteur, remet ses compteurs à zéro et le renvoie vers la page demandée. |
| `queue` | Une page 503 indiquant que le site est saturé (la limite de visiteurs simultanés). |

Les clients qui attendent du JSON reçoivent `{"message", "action"}` à la place, avec `retry_after` et un en-tête `Retry-After` lorsque le blocage a une fin, ou une `position` dans la file d'attente. `Retry-After` est également envoyé avec les pages 403, à dessein : un bannissement temporaire prend fin, et c'est l'en-tête que les clients lisent déjà pour « revenir plus tard ». Pour un visiteur qui vient de déclencher un filtre, cette valeur correspond à la durée du bannissement temporaire, et non à la fenêtre du filtre.

Les codes de motif internes (tels que `minutely_limit`) ne sont jamais affichés à moins d'activer `pages.show_reason` : utile pour le support, mais cela indique à un scraper quelle limite il a atteinte. Les pages elles-mêmes sont des vues Blade que vous pouvez publier ; voir [Configuration](configuration.md).

## Règles

Les **règles** décident d'après l'apparence de la requête :

- `IpRule` : adresses IPv4 et IPv6 et plages CIDR. La liste d'autorisation l'emporte ; `deny_all` refuse toute personne non autorisée.
- `RuleListRule` : les autorisations et bannissements stockés en base de données (autorisations et bannissements manuels, bannissements temporaires, bannissements demandés par les étapes).
- `TrustedBotRule` : Google, Bing, Yahoo, Yandex, Facebook et Twitter, ainsi que tout robot que vous ajoutez, vérifiés par DNS inverse puis direct. Un robot de confiance est autorisé ; les usurpateurs qui utilisent son agent utilisateur sont refusés. Chaque résultat est mémorisé par adresse, et les nouvelles adresses sont vérifiées dans la limite d'un budget de requêtes DNS par client et au total (`rules.trusted_bots`), afin qu'une avalanche de faux robots ne puisse pas bloquer tous les workers dans des résolutions DNS.
- `HoneypotRule` : bannit un client qui sollicite une URL leurre ; voir [Pot de miel](honeypot.md).
- `ProbeRule` : refuse les chemins testés par les scanners de vulnérabilités, tels que `/.env` ou `/wp-login.php`, et bannit un client qui insiste ; voir [Sondes de scanners](scanner-probes.md).
- `UserAgentRule` : fragments d'agents utilisateurs à refuser (robots SEO et archiveurs par défaut), et éventuellement un agent utilisateur vide.
- `HeaderRule` : valeurs d'en-têtes à refuser, et en-têtes que tout navigateur envoie et qu'une requête doit posséder.
- `RdnsRule` : refuse les noms d'hôtes relevant des domaines que vous listez, et éventuellement les clients sans nom d'hôte ou dont le nom d'hôte ne se résout pas en sens inverse. Elle effectue une résolution DNS à chaque requête (mise en cache par adresse) sans budget de requêtes ; ne l'activez donc que derrière un mécanisme qui limite ce débit, tel qu'un CDN ou une limitation de débit sur un proxy.

`config/shieldon.php` documente les options de chaque règle sous `rules`.

## Filtres

Les **filtres** comptent ce que fait chaque client et soumettent un défi au client qui dépasse un seuil :

- `FrequencyFilter` : requêtes par seconde, minute, heure et jour (5, 60, 1 000 et 5 000 par défaut ; `null` désactive une limite).
- `CookieFilter` : un cookie défini par JavaScript ; voir [Le cookie JavaScript](javascript-cookie.md).
- `RefererFilter` : requêtes dépourvues d'en-tête `Referer`.
- `MultiSessionFilter` : sessions distinctes par client. Il nécessite que le middleware de session s'exécute avant celui de Shieldon.
- `SessionLimitFilter` : visiteurs en ligne simultanément. Au lieu d'un défi, un visiteur dépassant la limite est mis en file d'attente (une réponse 503). Les visiteurs sont comptés par session, si bien qu'un robot qui ignore son cookie de session occupe une nouvelle place à chaque requête : laissez le filtre de fréquence devant lui.

Un client correspond à une adresse IPv4 ou à un préfixe IPv6 `/64` (`shieldon.ipv6_prefix`). Les compteurs sont conservés dans le cache des compteurs (`shieldon.counters.cache_store`), que chaque worker doit partager.

## Bannissements

- **Bannissements temporaires.** Un visiteur auquel une étape (généralement un filtre) soumet un défi est banni pendant `bans.temporary_seconds` (une heure) et voit le CAPTCHA à chaque requête jusqu'à ce qu'il le résolve ou que le bannissement expire. `null` désactive ceci : le défi ne dure alors que le temps de la fenêtre qui l'a déclenché.
- **Escalade** (désactivée par défaut, comme en 2.x). Un visiteur banni qui continue d'envoyer des requêtes à un rythme rapproché est banni définitivement : `bans.escalation.attempts` (10) requêtes, chacune espacée d'au plus `within` (5) secondes par rapport à la précédente ; une pause supérieure à `reset_after` (1 800) secondes remet le compteur à zéro. Cela coûte une écriture en base de données par requête provenant d'un visiteur banni. Activez cette option avec prudence : un bannissement permanent n'expire jamais, et des humains peuvent aussi le déclencher (une personne qui recharge la page de défi, une application monopage qui émet plusieurs requêtes par vue, de nombreux utilisateurs derrière une même IP partagée, des robots de réseaux sociaux qui récupèrent un lien plusieurs fois).
- **Bannissements manuels** : ils sont créés sur la page Rules du panneau, avec [`shieldon:ban`](artisan.md), la [façade](artisan.md), l'[API REST](api.md) ou un [agent IA](mcp.md). Un CAPTCHA ne peut pas les lever.
- **Bannissements demandés par une étape.** Le [pot de miel](honeypot.md) et les [sondes de scanners](scanner-probes.md) bannissent eux-mêmes le client, pour un jour par défaut ; une [étape personnalisée](extending.md) peut le faire également.

Les bannissements sont lus par l'étape `RuleListRule`. Sans elle, les bannissements temporaires continuent d'être enregistrés mais rien n'agit dessus ; passez donc également `bans.temporary_seconds` à `null`. Les bannissements permanents peuvent être poussés vers les [pare-feux en périphérie](edge-firewalls.md) et vers [fail2ban](fail2ban.md).

## Voir aussi

- [Composants de règles](rule-components.md) : réordonner les étapes, les activer ou désactiver, et créer les vôtres dans le panneau.
- [Configuration](configuration.md) : chaque option des règles, filtres et bannissements.
- [Limitations connues](known-limitations.md).
