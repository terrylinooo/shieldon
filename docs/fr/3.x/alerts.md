# Alertes

[Toute la documentation](README.md)

Shieldon vous prévient lorsqu'il bannit une adresse : par e-mail, sur Slack, sur
Discord ou sur Telegram, sans aucun paquet supplémentaire. Cette page couvre la
configuration des routes, leur test, le choix des événements, la protection
contre l'inondation et l'envoi d'alertes via d'autres canaux. Hors Laravel,
consultez [Sans Laravel](without-laravel.md).

## Configurer les routes

Définissez les routes souhaitées dans `.env` et omettez les autres :

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` associe chaque canal à sa route : `mail` accepte
une adresse ou une liste d'adresses. Rien n'est envoyé tant qu'aucune route
n'est définie.

Envoyez ensuite une alerte de test à chaque route :

```bash
php artisan shieldon:alert-test
```

La commande envoie immédiatement, sans passer par la file d'attente, et indique
pour chaque route si l'alerte est partie ou pourquoi elle a échoué : ce que le
service a répondu (« Telegram answered with HTTP 400: Bad Request: chat not
found ») ou quel paramètre est mal formé. `shieldon:doctor` vérifie également
les routes, sans rien envoyer.

## Événements

`notifications.events` répertorie les événements qui déclenchent une alerte :

| Événement | Quand |
|---|---|
| `ban_escalated` | Un bannissement temporaire est devenu permanent ([escalade](how-it-works.md)). |
| `temporary_ban` | Un visiteur soumis à un défi a été banni temporairement ; fréquent sur un site très fréquenté. |
| `manual_ban` | Un administrateur a banni une adresse. |
| `honeypot_ban` | Un client a demandé une [URL leurre](honeypot.md) et a été banni. |
| `probe_ban` | Un client a continué à sonder des [chemins testés par des scanners](scanner-probes.md) et a été banni ; fréquent sur tout site public. |
| `stage_ban` | Une de [vos propres étapes](extending.md) a refusé un visiteur et demandé un bannissement. |
| `approval_requested` | Une écriture effectuée via une clé API attend l'approbation d'une personne ; consultez [Agents IA et MCP](mcp.md). |

Les valeurs par défaut sont `ban_escalated` et `approval_requested`. La page
Paramètres du panneau d'administration permet de modifier cette liste.
`approval_requested` est propre à l'intégration Laravel (Core ne gère pas les
approbations) : le fournisseur de services l'ajoute aux choix du paramètre quel
que soit le `SettingsSchema` lié, de sorte que la page Paramètres et
`GET {panel}/api/settings` l'affichent avec les autres.

## Comment les alertes sont envoyées

- **En file d'attente.** Les alertes sont des notifications mises en file
  d'attente, de sorte que la requête bannie n'attend jamais un serveur mail ou
  un webhook. Un worker de file d'attente les envoie, et un échec de livraison
  fait échouer son job, que l'option `--tries` du worker réessaie.
  `notifications.queue` choisit la connexion et la file, et les webhooks
  attendent une réponse pendant `notifications.timeout` (5) secondes.
- **Protection contre l'inondation.** Une alerte de chaque type par fenêtre, de
  10 minutes par défaut (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, en secondes ; `null`
  ou `0` envoie chaque alerte). Les bannissements qui suivent sont comptés et,
  une fois la fenêtre écoulée, un seul résumé indique combien il y en a eu
  (« Shop: 37 more temporary bans during this period »). Un job différé l'envoie,
  ou le prochain bannissement de ce type, selon ce qui arrive en premier. Sur
  une connexion de file `sync`, il n'y a pas de job différé : le résumé attend le
  prochain bannissement de ce type, et est abandonné s'il n'en survient aucun
  dans le délai `lookback` (six fenêtres, soit une heure par défaut). Le
  compteur réside dans le magasin de cache des compteurs (`shieldon.counters`),
  donc chaque worker et chaque serveur qui le partage partage aussi cette
  limite. Les fenêtres suivent l'horloge (10:00, 10:10, ...), et non le premier
  bannissement ; modifier la durée de la fenêtre abandonne les résumés encore
  en attente. Sur SQS, qui retarde un job de 15 minutes au maximum, gardez une
  fenêtre inférieure ou égale à cette durée. `approval_requested` n'est pas
  limité, car chaque demande attend une décision.
- **Secrets.** Les URL de webhook et le jeton du bot restent dans `.env`. La
  notification en file d'attente ne transporte qu'un pointeur vers la
  configuration, afin qu'ils n'atteignent jamais les tables `jobs` ou
  `failed_jobs`, ni n'apparaissent dans les erreurs, les journaux ou la sortie
  des commandes.
- **Formulation.** Les messages utilisent `shieldon.notifications.locale`, ou la
  locale courante de l'application (l'anglais, le chinois traditionnel, le
  chinois simplifié et le japonais sont fournis ; publiez-les avec
  `--tag=shieldon-lang` pour les modifier). Définissez `locale` si un
  middleware change la locale selon le visiteur. Ils sont en texte brut partout.

## Telegram

Créez un bot avec @BotFather, ajoutez-le au groupe ou au canal (ou démarrez une
discussion avec lui), et utilisez l'identifiant numérique de la discussion
(`-100...` pour les groupes et canaux) ou le `@name` d'un canal public.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` pointe vers votre propre serveur Bot API.
Telegram ne permet pas d'empêcher une notification dans un message : un
`@username` dans le nom de votre application notifiera ce membre ; Discord ne
notifie personne.

## Autres canaux

Définissez `notifications.notification` sur une sous-classe de
`Shieldon\Laravel\Notifications\FirewallAlert` dotée de la méthode
`to<Channel>()` de votre canal et ajoutez sa route dans `notifications.routes`.
Pour modifier ce que reçoivent Slack, Discord et Telegram, surchargez sa
méthode `toAlert()`.

Pour tout autre besoin, chaque bannissement déclenche un événement que vous
pouvez écouter ; consultez [Commandes Artisan et façade](artisan.md) et
l'exemple [fail2ban](fail2ban.md).

## Voir aussi

- [Configuration](configuration.md).
- [Exécution sur plusieurs serveurs](several-servers.md) : workers de file
  d'attente et magasin de compteurs partagé.
