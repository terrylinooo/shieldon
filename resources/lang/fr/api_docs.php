<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'API REST Shieldon',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Les règles, les journaux, les pare-feu périphériques et le journal d\'audit du pare-feu, pour les scripts et les agents.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Chaque requête transporte une clé API créée sur l\'écran Clés API du panneau : `Authorization: Bearer shd_...`. Une clé dispose de portées ("resource:action") que son compte possède lui-même, et elle est vérifiée à nouveau à chaque requête : elle cesse de fonctionner lorsqu\'elle est révoquée, expirée, utilisée depuis une adresse hors de sa liste d\'autorisation ou lorsque son compte est supprimé, et perd une portée dès que son compte la perd.

Les erreurs partagent un même format : `{"error": {"code", "message"}}`, avec `fields` sur 422, `permission` sur 403 et `retry_after` sur 429. Chaque clé dispose d\'une limite de requêtes par minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`) ; au-delà, la réponse est 429 avec `Retry-After`.

Un bannissement effectué avec une clé est refusé (422, `refusal` indique pourquoi) pour une adresse privée ou réservée, les propres adresses du serveur (`never_block` en périphérie), une adresse autorisée ou un robot d\'indexation vérifié, ainsi qu\'au-delà du nombre de bannissements par heure de la clé (429, `refusal`: `limit`). Une clé dont les écritures nécessitent l\'approbation d\'une personne ne fait que lire ici ; ses écritures passent par le serveur MCP, qui les met en attente d\'approbation.

Chaque modification effectuée avec une clé est enregistrée dans le journal d\'audit sous le nom de la clé. Les dates et heures sont au format ISO 8601 en UTC. Les exemples utilisent des adresses réservées à la documentation (RFC 5737, RFC 3849) ; un bannissement réel effectué avec une clé les refuse comme réservées.',
    'The key in use.' => 'La clé en cours d\'utilisation.',
    'What the firewall stopped lately.' => 'Ce que le pare-feu a bloqué récemment.',
    'Stored allows and bans.' => 'Autorisations et bannissements enregistrés.',
    'Blocked and challenged requests.' => 'Requêtes bloquées et soumises à un défi.',
    'The edge firewalls: status, sync and blocklists.' => 'Les pare-feu périphériques : état, synchronisation et listes de blocage.',
    'The settings in force (read only; credentials never shown).' => 'Les paramètres en vigueur (lecture seule ; les identifiants ne sont jamais affichés).',
    'Who changed what.' => 'Qui a modifié quoi.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Comment cette installation est configurée et si elle est saine (lecture seule ; les secrets indiquent seulement « défini » ou « non défini »).',
    'The key in use: its name, scopes and limits.' => 'La clé en cours d\'utilisation : son nom, ses portées et ses limites.',
    'OK.' => 'OK.',
    'This document.' => 'Ce document.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Les chiffres du tableau de bord et la configuration du pare-feu.',
    'The stored rules, newest first; ?ip= for one address.' => 'Les règles enregistrées, des plus récentes aux plus anciennes ; ?ip= pour une seule adresse.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Autorise ou bannit une adresse, définitivement ou pour un nombre de secondes donné. 409 si elle possède déjà une règle.',
    'An IPv4 or IPv6 address.' => 'Une adresse IPv4 ou IPv6.',
    'For how long; null or left out for good.' => 'Durée ; null ou omis pour un bannissement définitif.',
    'The rule of one address.' => 'La règle d\'une adresse.',
    'Store a rule for the address, replacing any it has.' => 'Enregistre une règle pour l\'adresse, en remplaçant toute règle existante.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Lève un bannissement ou retire une autorisation. Lever un bannissement réinitialise les compteurs de filtres de l\'adresse, sauf si reset_counters vaut 0.',
    'Removed.' => 'Supprimé.',
    'The log of blocked and challenged requests, newest first.' => 'Le journal des requêtes bloquées et soumises à un défi, des plus récentes aux plus anciennes.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'La configuration des pare-feu périphériques et le résultat de la dernière synchronisation de chacun. Aucun identifiant n\'est exposé.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Met immédiatement en file d\'attente une synchronisation des pare-feu périphériques. 422 lorsqu\'aucun n\'est activé.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Lit la liste du fournisseur avec les paramètres enregistrés sans rien modifier. Un échec renvoie "ok": false avec un message sûr.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Ce que le fournisseur détient après sa dernière synchronisation, ou les bannissements en attente ou écartés.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Bannit une adresse définitivement ; la prochaine synchronisation la transmet à chaque fournisseur. 409 si elle possède déjà une règle.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Retire des adresses des pare-feu périphériques : lève leurs bannissements, ou conserve les bannissements et ajoute les adresses à never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Les paramètres en vigueur, chacun avec sa valeur, sa valeur par défaut et s\'il est enregistré en base.',
    'The audit log, newest first.' => 'Le journal d\'audit, du plus récent au plus ancien.',
    'Part of the name an entry was recorded under, in any case.' => 'Partie du nom sous lequel une entrée a été enregistrée, sans tenir compte de la casse.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'La configuration de l\'installation (versions, environnement, options de config/shieldon.php avec la variable d\'environnement correspondante, cache de configuration et de routes) et les vérifications de shieldon:doctor sans appels réseau. Les identifiants, APP_KEY, jetons et URL de webhook valent uniquement true (défini) ou false (non défini).',
    'An API key: "shd_" followed by its id and secret.' => 'Une clé API : "shd_" suivi de son identifiant et de son secret.',
    'ISO 8601, inclusive.' => 'ISO 8601, inclus.',
    'ISO 8601, exclusive.' => 'ISO 8601, exclu.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Aucune clé, ou clé inconnue, révoquée, expirée, utilisée depuis une adresse non autorisée ou dont le compte a été supprimé.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'La clé ou son compte ne dispose pas de la permission (error.permission). Une clé dont les écritures nécessitent l\'approbation d\'une personne ne fait que lire ici : une écriture qu\'elle possède répond avec error.approval_required à true ; effectuez-la via le serveur MCP ou avec une clé sans approbation.',
    'Not found.' => 'Introuvable.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'L\'adresse possède déjà une règle. Sur /edge/blocklist, le message se termine plutôt par « ; modifiez-la sur la page Règles. ».',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Les données sont refusées ; error.fields contient les messages par champ et error.refusal indique pourquoi un bannissement ne peut pas être effectué avec une clé.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Limite de requêtes ou de bannissements par heure de la clé dépassée (error.refusal "limit"), ou trop de clés refusées depuis cette adresse ; voir Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'La clé possède la permission, mais ses écritures nécessitent l\'approbation d\'une personne : sur l\'API REST, elle ne fait que lire.',
    'Why a hard limit refused a ban.' => 'Raison pour laquelle une limite stricte a refusé un bannissement.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Ce que représente la ligne (mcp, rest_api, debug…), ou le nom de la variable d\'environnement dans "variables".',
    'For kind "secret", only whether it is set.' => 'Pour le type "secret", indique uniquement s\'il est défini.',
    'The config key, such as shieldon.mcp.enabled.' => 'La clé de configuration, telle que shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'La variable d\'environnement dans laquelle config/shieldon.php la lit.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'La page du panneau où elle peut être modifiée : les options d\'une étape se modifient sur sa carte de la page Composants de règles.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'L\'étape d\'inspection à laquelle cette option appartient (ip, frequency…), affichée sur sa carte de la page Composants de règles ; null pour les autres.',
    'A value stored from the panel is in force over the configuration.' => 'Une valeur enregistrée depuis le panneau prévaut sur la configuration.',
    'The command that changes it.' => 'La commande qui la modifie.',
    'Empty: it continues the check before it.' => 'Vide : prolonge la vérification précédente.',
    'The configuration file the variables were read from.' => 'Le fichier de configuration dans lequel les variables ont été lues.',
    'The public id, after "shd_".' => 'L\'identifiant public, après "shd_".',
    'What the key was given.' => 'Ce qui a été accordé à la clé.',
    'What it may do now: its scopes its account still holds.' => 'Ce qu\'elle peut faire actuellement : ses portées que son compte détient encore.',
    'Requests a minute.' => 'Requêtes par minute.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Ses écritures nécessitent l\'approbation d\'une personne : elle ne fait que lire sur cette API.',
    'The most bans it may make in an hour.' => 'Le nombre maximal de bannissements qu\'elle peut effectuer en une heure.',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon est le pare-feu applicatif web de ce site. Utilisez ces outils pour voir ce qu\'il
bloque et pourquoi, et, lorsque la clé le permet, pour bannir ou débannir une adresse ou
transmettre les bannissements aux pare-feu périphériques.

- Commencez par lire : get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Chaque outil d\'écriture (ban_ip, unban_ip, sync_edge) accepte "dry_run": true pour indiquer
  ce qu\'il ferait sans l\'exécuter. Utilisez-le avant un appel réel, et fournissez un champ "note" expliquant pourquoi.
- Certaines clés nécessitent l\'approbation d\'une personne pour chaque écriture : la réponse est alors "pending",
  et rien ne se passe tant que quelqu\'un ne l\'approuve pas dans le panneau. Ne redemandez pas.
- Certaines adresses ne peuvent jamais être bannies avec une clé : les plages privées et réservées,
  les propres adresses du serveur, les adresses autorisées et les robots d\'indexation vérifiés. Chaque clé
  a aussi une limite de bannissements par heure. Un refus précise laquelle ; n\'essayez pas de le contourner.',
    'Get the dashboard' => 'Obtenir le tableau de bord',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Volume bloqué par le pare-feu au cours des dernières 24 heures et des derniers jours, règles enregistrées et configuration (activation, étapes, CAPTCHA, durée de bannissement). Nécessite dashboard:view.',
    'Search the firewall log' => 'Rechercher dans le journal du pare-feu',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Ce que le pare-feu a fait aux visiteurs, du plus récent au plus ancien : adresse, action (deny, challenge, queue), motif, requête et horodatage, avec filtres et pagination. Nécessite logs:view.',
    'Only this IP address.' => 'Uniquement cette adresse IP.',
    'Only this action.' => 'Uniquement cette action.',
    'Only this reason.' => 'Uniquement ce motif.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'À partir de cette date ISO 8601, par exemple 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Avant cette date ISO 8601.',
    'The page, from 1.' => 'La page, à partir de 1.',
    'Entries a page, 25 by default.' => 'Entrées par page, 25 par défaut.',
    'List the rules' => 'Lister les règles',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Les règles enregistrées, des plus récentes aux plus anciennes : autorisations, bannissements et bannissements temporaires du pare-feu, chacun avec son motif, son expiration et son état sur les pare-feu périphériques. Nécessite rules:view.',
    'Only the rule of this IP address.' => 'Uniquement la règle de cette adresse IP.',
    'Only rules of this type.' => 'Uniquement les règles de ce type.',
    'Rules a page, 25 by default.' => 'Règles par page, 25 par défaut.',
    'Check an IP address' => 'Vérifier une adresse IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'Statut d\'une adresse IP : autorisée, bannie, bannie temporairement par le pare-feu ou sans règle ; indique aussi si une clé peut la bannir (les plages privées et réservées, les propres adresses du serveur, les adresses autorisées et les robots vérifiés ne le sont jamais). Nécessite rules:view.',
    'The IPv4 or IPv6 address.' => 'L\'adresse IPv4 ou IPv6.',
    'Explain why an IP address is blocked' => 'Expliquer pourquoi une adresse IP est bloquée',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Pourquoi une adresse IP a été bloquée : sa règle (bannissement manuel, ou bannissement temporaire du pare-feu et filtre déclencheur), depuis quand et jusqu\'à quand, ainsi que ses entrées de journal les plus récentes, résumés en une phrase. Nécessite rules:view et logs:view.',
    'Get the edge firewalls\' status' => 'Obtenir l\'état des pare-feu périphériques',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Les pare-feu périphériques (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) auxquels les bannissements permanents sont transmis : lesquels sont activés, s\'ils fonctionnent en simulation (dry run), les problèmes de configuration et ce que la dernière synchronisation de chacun a ajouté, retiré et écarté. Aucun identifiant n\'est exposé. Nécessite edge:view.',
    'Ban an IP address' => 'Bannir une adresse IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Bannit une adresse IP : toutes ses requêtes sont refusées, pendant "seconds" secondes ou définitivement, et le bannissement est transmis aux pare-feu périphériques. Uniquement pour une adresse sans règle existante. Jamais pour une plage privée ou réservée, les propres adresses du serveur, une adresse autorisée ou un robot vérifié, et dans la limite horaire de la clé. Essayez d\'abord avec dry_run. Avec une clé nécessitant une approbation, la demande attend la validation d\'une personne. Nécessite rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Durée du bannissement ; omettez ce champ pour un bannissement définitif.',
    'Why: shown to the person who approves it.' => 'Motif : affiché à la personne qui l\'approuve.',
    'Only say what would happen.' => 'Indique uniquement ce qui se passerait.',
    'Lift the ban of an IP address' => 'Lever le bannissement d\'une adresse IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Lève le bannissement d\'une adresse IP (manuel ou du pare-feu) et réinitialise ses compteurs de filtres sauf si reset_counters vaut false. Essayez d\'abord avec dry_run. Avec une clé nécessitant une approbation, la demande attend la validation d\'une personne. Nécessite rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Réinitialise les compteurs des filtres pour cette adresse (par défaut), afin qu\'elle ne soit pas immédiatement soumise à un nouveau défi.',
    'Sync the edge firewalls' => 'Synchroniser les pare-feu périphériques',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Met immédiatement en file d\'attente une synchronisation des bannissements permanents vers les pare-feu périphériques, comme le bouton Synchroniser du panneau, sauf si une synchronisation est déjà en file. Essayez d\'abord avec dry_run. Avec une clé nécessitant une approbation, la demande attend la validation d\'une personne. Nécessite edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Emplacement de chaque type de données (compteurs, règles, journaux, paramètres) : magasin ou connexion, pilote et table, ou classe liée par l\'application à la place, et si tous les serveurs voient les mêmes données.',
    'The firewall is switched on (shieldon.enabled).' => 'Le pare-feu est activé (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Les étapes d\'inspection activées, dans leur ordre d\'exécution : une étape par son nom de classe, un composant créé dans le panneau sous la forme component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Durée pendant laquelle un visiteur soumis à un défi reste banni ; null lorsque le défi ne dure que le temps de la fenêtre déclenchée.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Les tentatives répétées pendant un bannissement transforment un bannissement temporaire en bannissement permanent.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Les requêtes bloquées et soumises à un défi sont journalisées (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Les fournisseurs activés (edge.drivers).',
    'A sync only logs what it would change.' => 'Une synchronisation journalise uniquement ce qu\'elle modifierait.',
    'The most bans pushed, the most recent first.' => 'Nombre maximal de bannissements transmis, des plus récents aux plus anciens.',
    'Why a provider cannot be used, by its name.' => 'Raison pour laquelle un fournisseur ne peut pas être utilisé, indexée par son nom.',
    'The last sync of each provider; null when they cannot be read.' => 'Dernière synchronisation de chaque fournisseur ; null lorsqu\'elle est illisible.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Le préréglage de proxy de confiance (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Entrées retenues, bannissements en attente et écartés, et entrées retenues que la prochaine synchronisation retirera.',
    'Bans past max_entries, which are not pushed.' => 'Bannissements au-delà de max_entries, qui ne sont pas transmis.',
    'A sync is queued and has not started.' => 'Une synchronisation est en file d\'attente et n\'a pas encore commencé.',
    'Bans left out, by why.' => 'Bannissements écartés, groupés par motif.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Entrées détenues par le fournisseur après la synchronisation ; null si sa liste n\'a pas pu être lue.',
    'Why the sync failed; null when it succeeded.' => 'Raison de l\'échec de la synchronisation ; null en cas de succès.',
    'The provider\'s last sync; null before the first.' => 'Dernière synchronisation du fournisseur ; null avant la première.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Avec keep_ban à false : les adresses dont le bannissement a été levé.',
    'With keep_ban false: the addresses that had no ban.' => 'Avec keep_ban à false : les adresses qui n\'avaient aucun bannissement.',
    'With keep_ban true: the addresses added to never_block.' => 'Avec keep_ban à true : les adresses ajoutées à never_block.',
    'With keep_ban true: never_block as it is now.' => 'Avec keep_ban à true : le contenu actuel de never_block.',
    'Active rules by type.' => 'Règles actives par type.',
    'Logged requests of the last 24 hours by action.' => 'Requêtes journalisées des dernières 24 heures par action.',
    'Logged requests of the last "days" days by action.' => 'Requêtes journalisées des "days" derniers jours par action.',
    'Until it expires; null when it never does.' => 'Date d\'expiration ; null si elle n\'expire jamais.',
    'Requests the address kept sending while banned.' => 'Requêtes que l\'adresse a continué d\'envoyer pendant son bannissement.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'État de la règle sur les pare-feu périphériques ; null pour une règle jamais transmise. Présent uniquement dans la liste.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Retenue par tous les fournisseurs, par certains, écartée de tous ou pas encore transmise.',
    'Why it is kept off a provider.' => 'Raison pour laquelle elle est écartée d\'un fournisseur.',
    'Where it stands with each provider, by its name.' => 'Son état auprès de chaque fournisseur, indexé par son nom.',
    'The entry as the provider holds it.' => 'L\'entrée telle que le fournisseur la détient.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Retenue et conservée lors de la prochaine synchronisation, retenue puis retirée, ajoutée ou écartée.',
    'Why it is kept off or taken off.' => 'Raison pour laquelle elle est écartée ou retirée.',
    'The ban it stands for; null when there is none.' => 'Le bannissement correspondant ; null lorsqu\'il n\'y en a aucun.',
    'The values it takes, when it takes only some.' => 'Les valeurs acceptées, lorsqu\'elles sont limitées.',
    'Values it is likely to take; others are accepted.' => 'Valeurs couramment utilisées ; d\'autres sont acceptées.',
    'The value in force.' => 'La valeur en vigueur.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'La valeur définie dans config/shieldon.php, restaurée lorsqu\'on oublie la valeur enregistrée.',
    'The provider\'s list was read.' => 'La liste du fournisseur a été lue.',
    'It could not be read.' => 'Elle n\'a pas pu être lue.',
    'With keep_ban false: the bans lifted.' => 'Avec keep_ban à false : les bannissements levés.',
    'With keep_ban true: the addresses kept off the edge.' => 'Avec keep_ban à true : les adresses écartées de la périphérie.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Pour un identifiant, dont la valeur et la valeur par défaut sont toujours null : indique si un identifiant est en vigueur.',
    'For a credential: whether config/shieldon.php gives one.' => 'Pour un identifiant : indique si config/shieldon.php en fournit un.',
];
