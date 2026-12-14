# Commandes Artisan et façade

[Toute la documentation](README.md)

Tout ce que fait le panneau peut également être réalisé depuis le serveur. Cette page liste les commandes Artisan de Shieldon, la façade `Shieldon` pour votre propre code, ainsi que les événements émis par Shieldon.

## Commandes

| Commande | |
|---|---|
| `shieldon:install [--force]` | Publier la configuration et les fichiers du panneau ; propose d'exécuter les migrations et de créer le premier Propriétaire. `--force` écrase une configuration publiée précédemment. |
| `shieldon:admin {task} [username]` | Gérer les comptes du panneau : `create`, `password`, `delete`, `list`, `reset-2fa`. Voir [Comptes du panneau](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Vérifier l'installation ; `--edge` interroge également chaque fournisseur périphérique pour obtenir sa liste. La page Système du panneau exécute les mêmes vérifications. |
| `shieldon:ban {ip} [--seconds=]` | Bannir une adresse, définitivement ou temporairement. Un CAPTCHA ne peut pas lever ce bannissement. |
| `shieldon:unban {ip} [--keep-counters]` | Lever un bannissement et remettre à zéro les compteurs de l'adresse (`--keep-counters` les conserve, de sorte qu'un client toujours au-dessus d'une limite reste soumis à un défi). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Lister les autorisations et bannissements enregistrés, du plus récent au plus ancien (`--type` : `allow`, `deny` ou `temporary_deny` ; 50 par page). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Supprimer les règles expirées, les anciens journaux, les anciennes entrées du journal d'audit et les anciennes demandes d'approbation ; planifiez son exécution quotidienne. |
| `shieldon:migrate-config {path} [--dry-run]` | Convertir un fichier `config.json` de la version 2.x en paramètres. Voir [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Générer le fichier de pièges du honeypot, lister ses pièges (`--json` : les chemins, pour un build sans Vite) ou vérifier qu'aucune route ne répond à l'un d'eux. Voir [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Afficher l'ordre d'inspection en vigueur et les étapes modifiées sur la page Composants de règles ; `--reset` rétablit `shieldon.stages`, après confirmation (`--force` sans terminal). Voir [Composants de règles](rule-components.md). |
| `shieldon:alert-test` | Envoyer une alerte de test vers chaque route et rendre compte de chacune. Voir [Alertes](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Transmettre les bannissements permanents aux pare-feu périphériques ; planifiez son exécution. Voir [Pare-feu périphériques](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Actualiser les plages publiées du réseau périphérique pour le préréglage de proxy de confiance, dans la base de données lue par tous les serveurs ; planifiez son exécution hebdomadaire. `--file` lit un fichier téléchargé depuis le fournisseur (les service tags d'Azure) ; `--path` écrit plutôt un fichier dans un répertoire, pour PHP sans Laravel. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` et `shieldon:pipeline --reset` sont enregistrées dans le [journal d'audit](admin-panel.md).

## La façade

Les mêmes actions depuis le code :

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

La façade propose également `unban($ip, resetCounters: false)`, `allow($ip, seconds: ...)` pour une autorisation temporaire, `revokeAllow($ip)`, `resetCounters($ip)`, `settings()` (les paramètres en vigueur), `updateSettings($values, forget: [...])` pour ramener des clés à leur valeur de configuration, ainsi que `prune($logDays)`.

`updateSettings()` écrit directement les paramètres, sans [vérification d'ordre](rule-components.md) pour les clés `pipeline.*` ; réservez la gestion de l'ordre au panneau et à `shieldon:pipeline`.

## Événements

Chaque action émet un événement (`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) via le répartiteur d'événements de Laravel ; vous pouvez donc les écouter comme n'importe quel autre événement. [fail2ban](fail2ban.md) présente un écouteur qui journalise chaque bannissement permanent. Une demande d'approbation d'un agent émet `Shieldon\Laravel\Events\ApprovalRequested`.

## Voir aussi

- [Installation](installation.md) : les commandes à exécuter et à planifier.
- [Extension](extending.md).
