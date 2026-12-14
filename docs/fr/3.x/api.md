# API REST

[Toute la documentation](README.md)

Une API REST exposée sous `{panel.path}/api/v1` (`/shieldon/api/v1`) permet aux scripts et aux agents de consulter et modifier ce que gère le panneau. Cette page couvre la création des clés, les appels à l'API, la pagination et les erreurs, les limites, le document OpenAPI et la documentation API intégrée au panneau. Les agents IA peuvent également utiliser les mêmes clés via le [serveur MCP](mcp.md).

## Périmètre couvert

L'API permet de consulter et de modifier le tableau de bord, les règles, les journaux, les pare-feu périphériques (état, synchronisation, test de connexion, listes de blocage), les paramètres en vigueur (en lecture seule), le journal d'audit et le rapport de la [page Système](admin-panel.md) (`GET /system`, en lecture seule, sans les vérifications réseau). Elle utilise une clé API, jamais une session : ni cookie, ni jeton CSRF.

Les comptes, les clés API, les paramètres et les identifiants périphériques ne se modifient que dans le panneau. Dans celui-ci, modifier un paramètre nécessite `settings:update` ; gérer les comptes, créer une clé, modifier un identifiant périphérique ou effectuer une modification du pipeline qui assouplit la protection demande en outre de confirmer le mot de passe (ou un code) ([mode sudo](panel-accounts.md)). Le pipeline et les composants de règles ne sont pas encore dans l'API.

Définissez `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) pour désactiver l'API ; si les routes sont mises en cache, exécutez de nouveau `php artisan route:cache`. `shieldon.api.middleware` s'exécute avant la vérification de la clé. Les clés appartiennent aux comptes propres à Shieldon ; en mode gate, l'API et la page Clés API ne sont donc pas disponibles.

## Clés

![La page Clés API : boutons pour connecter un agent IA ou créer une clé, tableau des clés avec leur compte, portées et limites, expiration et dernière utilisation, et carte du point de terminaison du serveur MCP.](../../images/panel-api-keys.png)

Créez-en une sur la page Clés API du panneau (`api_keys:create` ; votre mot de passe est redemandé après 15 minutes). Donnez-lui un nom, une date d'expiration (90 jours par défaut sauf choix contraire, `shieldon.api.key_days`, au plus `shieldon.api.max_key_days`, 365 ; seuls les Propriétaires peuvent créer une clé qui n'expire jamais), éventuellement les adresses ou plages CIDR depuis lesquelles elle peut être utilisée et sa propre limite de requêtes par minute (au plus `shieldon.api.max_rate_limit`, 1 000), puis cochez ses portées. Seules les permissions que vous détenez vous-même peuvent être cochées, et seule la lecture est cochée au départ : une clé ne fait donc que lire tant que vous ne lui accordez pas davantage. Une clé créée pour un agent peut aussi exiger l'approbation d'une personne pour ses écritures ; voir [Agents IA et MCP](mcp.md).

La clé n'est affichée qu'une seule fois, avec un bouton de copie : `shd_` suivi de l'identifiant de la clé, puis de son secret. Shieldon ne conserve qu'une empreinte SHA-256 du secret ; une clé perdue ne peut donc pas être récupérée : créez-en une autre et révoquez l'ancienne. Le préfixe `shd_` permet aux détecteurs de secrets de repérer une clé qui aurait fuité (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Une clé ne peut jamais faire plus que son compte : les permissions du compte sont relues à chaque requête, de sorte qu'une clé perd une portée dès que son compte la perd. Une clé qui n'expire jamais cesse de fonctionner dès que son compte n'est plus Propriétaire. Supprimer un compte révoque ses clés en même temps. La page liste chaque clé avec son compte, ses portées (et ce qu'il en reste lorsque le compte en a perdu), son expiration et sa dernière utilisation (date et adresse) ; révoquer une clé (`api_keys:delete`) l'arrête immédiatement.

La création, la révocation et chaque modification effectuée avec une clé sont consignées dans le [journal d'audit](admin-panel.md), sous le nom de la clé et celui de son compte ; il en va de même pour toute clé refusée (secret incorrect, expirée, utilisée depuis une adresse non autorisée, ou sans expiration avec un compte qui n'est plus Propriétaire).

## Appeler l'API

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Pagination et erreurs

Les listes acceptent `page` et `per_page` (100 au maximum) et répondent `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`. Chaque erreur suit le même format, quelle qu'en soit la cause :

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Statut | Cas |
|---|---|---|
| `unauthenticated` | 401 | Aucune clé, ou clé refusée. |
| `forbidden` | 403 | La clé ne dispose pas de la `permission` indiquée dans la réponse. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Avec un en-tête `Allow` listant les méthodes acceptées par le chemin. |
| `conflict` | 409 | L'adresse possède déjà une règle. |
| `invalid` | 422 | Avec `fields`. |
| `throttled` | 429 | Avec `retry_after`. |
| `server_error` | 500 | L'exception n'est jamais exposée. |

## Limites

- Chaque clé peut envoyer `shieldon.api.rate_limit` (60) requêtes par minute, sauf limite propre ; les réponses incluent `X-RateLimit-Limit` et `X-RateLimit-Remaining`.
- Une adresse qui envoie 20 clés refusées en une minute est rejetée pour le reste de la minute.
- Un bannissement effectué avec une clé est soumis aux [limites strictes](mcp.md) du serveur MCP : refusé avec `invalid` et un champ `refusal` expliquant pourquoi (`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`), ou `throttled` avec `refusal: "limit"` au-delà du nombre de bannissements par heure de la clé (`shieldon.api.bans_per_hour`, 20, sauf limite propre).
- Une clé dont les écritures nécessitent l'approbation d'une personne ne fait que lire ici : une écriture qu'elle tente renvoie `forbidden` avec `approval_required: true` (passez par le serveur MCP ou utilisez une clé sans approbation).

## Le document OpenAPI

Le document OpenAPI 3.1 est servi à l'adresse `/shieldon/api/v1/openapi.json` (avec une clé) et conservé dans [openapi.json](../../3.x/openapi.json) ; chaque opération indique sa permission dans `x-shieldon-permission`.

## Dans le panneau

![La page Documentation API : l'onglet API REST avec l'URL de base de cette installation, le bouton de téléchargement OpenAPI, l'en-tête d'authentification et les paramètres de pagination.](../../images/panel-api-docs.png)

Le lien **Documentation API** en haut à droite du panneau (pour les comptes dotés de `api_keys:view`) ouvre ce même document, directement lisible dans le panneau : son onglet **API REST** affiche l'URL de base de cette installation et indique si l'API est activée, comment s'authentifier, le format des erreurs et la pagination, puis chaque point de terminaison par étiquette avec la portée requise, ses paramètres, son corps et ses réponses, ainsi qu'un exemple `curl` utilisant `shd_YOUR_KEY` à la place d'une clé et un bouton **Télécharger openapi.json**. Rien sur cette page n'envoie de requête. La page s'affiche dans la langue du panneau ; le document téléchargé reste en anglais. Le panneau le lit depuis `GET {panel.path}/api/docs/openapi.json` avec sa session, généré par le même `OpenApi::document()` que la copie de l'API et le fichier versionné, avec l'URL de cette installation comme serveur. L'onglet **MCP** est décrit dans [Agents IA et MCP](mcp.md).

## Voir aussi

- [Agents IA et MCP](mcp.md) : les mêmes clés, pour les agents IA.
- [Comptes du panneau](panel-accounts.md) : les permissions dont proviennent les portées d'une clé.
