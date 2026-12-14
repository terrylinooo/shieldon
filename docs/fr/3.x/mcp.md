# Agents IA et MCP

[Toute la documentation](README.md)

Shieldon expose un serveur [MCP](https://modelcontextprotocol.io) (Model Context Protocol) à l'adresse `{panel.path}/mcp` (`/shieldon/mcp`), afin qu'un agent IA tel que Claude Code, ou tout autre client MCP, puisse voir ce que le pare-feu bloque et pourquoi, et, lorsque vous l'autorisez, bannir ou débannir une adresse ou transmettre les bannissements aux pare-feu périphériques. Il s'authentifie avec une clé API — les mêmes clés que l'[API REST](api.md) — et ne peut rien faire au-delà des portées de cette clé. Cette page couvre l'activation du serveur, la création d'une clé pour un agent, les outils, les approbations, les limites strictes et la connexion d'un client.

## Activation

Le serveur repose sur le paquet officiel [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`), que Shieldon suggère sans l'imposer :

```bash
composer require laravel/mcp
```

Une fois le paquet installé, le point de terminaison est disponible ; sans lui, ou avec `SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`), aucune route `/mcp` n'est enregistrée. Exécutez `php artisan migrate` après la mise à jour de Shieldon : les demandes en attente d'approbation sont stockées dans `shieldon_approvals` et la table des clés gagne deux colonnes.

La route est déterminée au moment de l'enregistrement des routes. Si l'application les met en cache (`php artisan route:cache` ou `optimize`, comme dans la plupart des déploiements), exécutez de nouveau cette commande après avoir installé `laravel/mcp` ou modifié `SHIELDON_MCP_ENABLED` ; si la configuration est en cache, exécutez d'abord `php artisan config:clear` (ou `config:cache`) après avoir modifié `.env`. La page Clés API et la page Système du panneau déduisent alors l'état du point de terminaison des routes mises en cache, afin de ne jamais l'indiquer comme prêt s'il n'est pas routé (« Absent des routes mises en cache »).

Comme l'API REST, le point de terminaison est sans état : ni session, ni cookie, ni jeton CSRF ; une clé est requise à chaque requête (`Authorization: Bearer shd_...`), la limite de requêtes par minute de la clé s'applique, et rien n'est exposé en mode gate, où les clés n'existent pas. `shieldon.mcp.middleware` s'exécute avant la vérification de la clé.

## Dans le panneau

La page **Clés API** du panneau comporte une carte **Connecter un agent IA (MCP)** (le bouton en haut de la page y mène directement). Elle affiche :

- l'URL du point de terminaison de cette installation, construite à partir de l'adresse à laquelle le panneau est joint, de `shieldon.panel.path` (et de `shieldon.panel.domain`) ;
- l'état du serveur : prêt, désactivé par `SHIELDON_MCP_ENABLED=false`, en attente de `laravel/mcp` (avec la commande `composer require` à exécuter), ou absent des routes mises en cache ;
- la clé recommandée (ci-dessous), les outils avec les portées nécessaires à chacun, ainsi que la commande Claude Code et un bloc `mcpServers` à copier, avec `shd_YOUR_KEY` à la place de la clé.

Juste après la création d'une clé, la même commande et le même bloc s'affichent avec la nouvelle clé déjà remplie. C'est le seul moment : Shieldon ne conserve que l'empreinte de la clé ; une fois la fenêtre fermée, la clé ne peut plus être réaffichée.

L'onglet **MCP** de la **Documentation API** du panneau (le lien en haut à droite, `api_keys:view`) sert de référence : le point de terminaison et sa disponibilité, le transport (Streamable HTTP) et l'en-tête d'authentification, la configuration des clients, les garde-fous et limites strictes, les instructions transmises aux agents par le serveur, ainsi que chaque outil avec son titre, sa description, ses paramètres (nom, type, caractère requis, description), les portées requises, s'il écrit, `dry_run` et l'approbation. Il est généré depuis les définitions d'outils du serveur lui-même (`Shieldon\Laravel\Enums\McpTool`, la liste enregistrée par le serveur), il affiche donc les outils et leurs paramètres même avant l'installation de `laravel/mcp`, et signale ce qui manque. Les paramètres nécessitent Laravel 12.41 ou ultérieur ; l'onglet l'indique sur une version plus ancienne de Laravel. L'onglet s'affiche dans la langue du panneau ; ce que lit un agent reste en anglais.

## Créer une clé pour un agent

Créez la clé sur la page [Clés API](api.md) du panneau, comme pour un script :

1. Nommez-la d'après l'agent et l'endroit où il s'exécute (« Claude Code sur le portable d'Ada »), afin que le journal d'audit et la page Approbations indiquent qui a fait la demande.
2. Cochez uniquement les portées requises par les outils souhaités (ci-dessous). Voir est coché au départ : une nouvelle clé ne fait donc que lire tant que vous ne lui accordez pas davantage.
3. Laissez **Les écritures nécessitent l'approbation d'une personne** coché (valeur par défaut). Les bannissements, levées de bannissement et synchronisations de l'agent attendent alors sur la page Approbations qu'une personne les approuve.
4. Choisissez une expiration courte, ajoutez les adresses depuis lesquelles la clé est utilisée si elles sont fixes, et réduisez **Bannissements par heure** en dessous de la valeur par défaut si vous le souhaitez.

La configuration recommandée est une clé qui lit, plus `rules:create` (et `rules:delete` ou `edge:sync` si souhaité) avec l'approbation activée : l'agent enquête de lui-même et propose des modifications, et une personne décide. Ne décochez l'approbation que pour un agent auquel vous faites suffisamment confiance pour agir seul, et même dans ce cas, les limites strictes ci-dessous continuent de s'appliquer.

Une clé dont les écritures nécessitent une approbation ne fait que lire sur l'API REST : la file d'approbation appartient au serveur MCP, de sorte que la même clé ne peut pas la contourner avec `curl`. Une écriture tentée là-bas est refusée avec un code 403, `error.approval_required: true` et un message l'expliquant.

## Outils

| Outil | Ce qu'il fait | Portées |
|---|---|---|
| `get_dashboard` | Ce que le pare-feu a bloqué au cours des dernières 24 heures et des derniers jours, les règles qu'il détient, sa configuration | `dashboard:view` |
| `search_logs` | Le journal du pare-feu, du plus récent au plus ancien, filtré par adresse, action, motif et date, paginé | `logs:view` |
| `list_rules` | Les autorisations et bannissements enregistrés, avec expiration et état en périphérie | `rules:view` |
| `check_ip` | Le statut d'une adresse, et si une clé peut la bannir | `rules:view` |
| `explain_ip` | Pourquoi une adresse a été bloquée : sa règle (qui ou quel filtre, depuis quand, jusqu'à quand) et ses dernières entrées de journal, résumés en une phrase | `rules:view`, `logs:view` |
| `get_edge_status` | Les pare-feu périphériques, leurs problèmes de configuration et leurs dernières synchronisations (jamais d'identifiant) | `edge:view` |
| `ban_ip` | Bannir une adresse qui n'a pas encore de règle, pour `seconds` ou définitivement | `rules:create` |
| `unban_ip` | Lever un bannissement et remettre à zéro les compteurs des filtres sauf si `reset_counters` vaut `false` | `rules:delete` |
| `sync_edge` | Mettre immédiatement en file d'attente une synchronisation des bannissements permanents vers les pare-feu périphériques | `edge:sync` |

Le serveur ne liste que les outils que la clé a le droit d'utiliser, et revérifie les portées à chaque appel, de même que lorsque les permissions du compte diminuent. Les outils appellent les propres contrôleurs et Actions du noyau du panneau ; un agent lit donc ce qu'affiche le panneau et toute modification passe par les mêmes contrôles.

### Outils d'écriture

Chaque outil d'écriture accepte :

- `dry_run` : `true` indique ce que ferait l'appel (`would`), s'il attendrait une approbation et, pour un bannissement, combien de bannissements il reste à la clé pour cette heure, sans rien modifier. Rien n'est enregistré lors d'une simulation.
- `note` : le motif, formulé par l'agent (500 caractères au maximum), affiché à la personne qui approuve.

La réponse contient `status: "done"` avec ce qui a été effectué ou, pour une clé dont les écritures nécessitent une approbation, `status: "pending"` avec l'identifiant de la demande et son expiration : rien n'a encore été appliqué, et l'agent ne doit pas redemander.

Un refus (une limite stricte, une adresse ayant déjà une règle, aucun bannissement à lever, aucun pare-feu périphérique activé) renvoie une erreur d'outil accompagnée d'un message exploitable par l'agent.

## Approbations

![La page Approbations : demandes en attente provenant d'une clé API d'un agent IA, chacune avec la modification proposée, le motif de l'agent, la clé, la date et la provenance de la demande, son expiration, et des boutons pour l'approuver ou la rejeter.](../../images/panel-approvals.png)

La page Approbations du panneau (`approvals:view`) liste ce que les agents ont demandé : la modification en clair, le motif de l'agent, la clé, quand et d'où la demande a été envoyée, ainsi que sa date d'expiration. Approuver une demande (`approvals:update` et la permission propre à la modification, afin que personne ne puisse approuver ce qu'il n'a pas le droit de faire lui-même) exécute aussitôt la modification, enregistrée sous le nom de la personne qui a approuvé ; la rejeter ne fait rien. Chaque demande n'est tranchée qu'une seule fois. Les préréglages Opérateur et Administrateur peuvent approuver ; les Lecteurs peuvent consulter la liste.

Personne n'a besoin de surveiller la page : chaque demande est envoyée vers les [routes d'alerte](alerts.md) dès son arrivée, en précisant la clé, la modification, l'adresse et le motif de l'agent, avec un lien vers la page. Il s'agit de l'événement `approval_requested`, activé par défaut ; retirez-le de `notifications.events` (dans la configuration ou sur la page Paramètres) pour l'arrêter. Ces alertes ne sont pas limitées en fréquence, puisque chacune attend une décision. Le lien utilise `app.url` ; incluez-y donc tout sous-répertoire depuis lequel l'application est servie. Chaque demande émet également `Shieldon\Laravel\Events\ApprovalRequested`, pour un éventuel écouteur personnalisé. Sans route configurée, rien n'est envoyé et les demandes expirent sans être vues ; configurez-en donc une avant de distribuer des clés avec approbation activée.

Une clé peut avoir au plus 50 demandes en attente simultanément (une demande tranchée ou expirée libère sa place), comptées sous un verrou afin que des requêtes envoyées en parallèle ne puissent pas dépasser ce seuil. Le verrou réside dans le magasin de cache des paramètres, qui doit être partagé par tous les serveurs : `redis` ou `database` (`file` uniquement sur un serveur unique ; jamais `array`).

Avant qu'une demande approuvée ne s'exécute, elle est revérifiée : la clé doit toujours exister, ne pas avoir expiré et détenir la portée, et la modification doit toujours être possible, limites strictes comprises. Dans le cas contraire, elle est marquée en échec, rien n'est exécuté et la page indique pourquoi. Une demande non tranchée dans le délai `shieldon.mcp.approval_minutes` (1440, soit une journée) expire. `shieldon:prune` supprime les demandes tranchées ou expirées depuis plus de `shieldon.mcp.approval_retention_days` (30) jours ; le journal d'audit conserve les décisions.

## Limites strictes

Aucune clé, portée ni approbation ne peut contourner ces limites, sur le serveur MCP comme sur l'API REST. Une clé ne peut jamais bannir :

- une plage privée ou réservée (RFC 1918, bouclage, lien local, documentation et autres plages à usage spécial, IPv4 et IPv6) ;
- une adresse figurant dans `shieldon.edge.never_block` : les propres adresses du serveur, ses équilibreurs de charge, le bureau ;
- une adresse autorisée, dans la liste d'autorisation des paramètres ou via une règle d'autorisation ;
- un robot de confiance, robot de moteur de recherche ou de réseau social vérifié par DNS (`TrustedBotRule`), quelle que soit la valeur de `edge.skip_trusted_bots`.

Si ces listes ne peuvent pas être lues, tout bannissement demandé avec une clé est refusé tant qu'elles redeviennent lisibles. De plus, chaque clé effectue au plus `shieldon.api.bans_per_hour` (20) bannissements par heure, ou le nombre qui lui a été attribué (de 0 à 1000 ; 0 pour aucun) ; au-delà, tout bannissement est refusé jusqu'à la fin de l'heure (code 429 avec `Retry-After` sur l'API REST). Une simulation (`dry_run`) ne compte pas. Avec l'approbation activée, chaque bannissement est comptabilisé au moment où il est demandé, qu'il soit ensuite approuvé, rejeté ou laissé à expirer : la limite encadre aussi le nombre de bannissements qu'un agent peut proposer. Les personnes qui bannissent directement dans le panneau ne sont pas soumises à ces limites : elles voient ce qu'elles bannissent.

`check_ip` indique à l'avance à un agent si une adresse est protégée (`never_banned_by_keys`), afin qu'il n'ait pas à essayer.

## Journal d'audit

Chaque modification effectuée via le serveur MCP est enregistrée dans le [journal d'audit](admin-panel.md) comme ayant été réalisée avec la clé (son identifiant public, son nom et son compte) : le bannissement, la levée de bannissement ou la synchronisation elle-même, chaque demande d'approbation (`approvals.request`) et chaque bannissement refusé par une limite stricte (`rules.ban_refused`). Les décisions sont enregistrées sous la personne qui les a prises (`approvals.approve`, `approvals.reject`, `approvals.approve_failed`), et la modification exécutée par une approbation mentionne la demande dont elle provient.

## Connecter un client

Le point de terminaison utilise le transport Streamable HTTP de MCP. Utilisez HTTPS hors de votre propre machine : la clé circule dans un en-tête.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Ou dans le fichier `.mcp.json` du projet, en lisant la clé depuis l'environnement afin qu'elle reste hors du dépôt :

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Autres clients.** Tout client MCP qui prend en charge Streamable HTTP et sait envoyer un en-tête fonctionne de la même manière : l'URL ci-dessus et `Authorization: Bearer shd_...`. Un client qui ne prend en charge que `stdio` peut s'y connecter via une passerelle telle que `mcp-remote` (l'en-tête est transmis via une variable d'environnement, sans espace après les deux-points, car certains clients découpent les arguments sur les espaces) :

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Posez ensuite par exemple la question : « Pourquoi 203.0.113.7 a-t-elle été bloquée hier ? » ou « Regarde ce qui a été bloqué au cours de la dernière heure et propose des bannissements pour les pires contrevenants. » Avec l'approbation activée, les bannissements apparaissent sur la page Approbations pour que vous les validiez.

## Protéger une clé

- Traitez la clé comme un mot de passe : conservez-la dans une variable d'environnement ou un gestionnaire de secrets, jamais dans un fichier versionné. Le préfixe `shd_` permet aux détecteurs de secrets de repérer une clé qui aurait fuité ; révoquez-la sur la page Clés API pour l'arrêter immédiatement.
- Une clé par agent et par machine, afin que la révocation d'une clé n'interrompe que celle-ci et que le journal d'audit les distingue.
- Un agent lit du texte non fiable (chemins dans les journaux, agents utilisateurs) ; avec l'approbation activée, une invite injectée dans un journal ne peut au pire que proposer une modification qu'une personne relira ensuite.

## Voir aussi

- [API REST](api.md) : les clés et les mêmes actions via HTTP.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog) : comment le catalogue d'outils et la documentation API sont construits, pour les contributeurs.
