# Composants de règles

[Toute la documentation](README.md)

La page **Composants de règles** (*Rule components*) du panneau ordonne les étapes d'inspection, les active et les désactive, regroupe leurs options et permet de créer de nouveaux composants sans écrire de code. Cette page explique d'où provient l'ordre, comment la vérification de l'ordre juge chaque modification, comment les modifications effectuées par plusieurs personnes sont isolées, comment fonctionnent les composants créés dans le panneau, ainsi que le test à blanc (*dry run*) qui évalue une requête sur le pipeline. Pour le détail des étapes elles-mêmes, consultez [Comment ça fonctionne](how-it-works.md).

## La page

![La page Composants de règles : chaque étape d'inspection sous forme de carte dans son ordre d'exécution, avec ce qu'elle décide, son coût par requête, ses options, un interrupteur ainsi que des boutons haut et bas.](../../images/panel-components.png)

La page (`components:view`) présente chaque étape du pipeline sous forme de carte, dans son ordre d'exécution : ce qu'elle décide et son coût sur une requête (vérification en mémoire, une requête en base de données, écritures de compteurs ou résolutions DNS), ses options (les paramètres qui se trouvaient auparavant sur la page Paramètres, enregistrés depuis la carte avec `settings:update`), un interrupteur et des boutons pour monter ou descendre. Un lecteur d'écran annonce chaque déplacement (« Fréquence des requêtes déplacée à la position 3 sur 12 »). Chaque modification s'applique dès la requête suivante et est consignée dans le [journal d'audit](admin-panel.md).

Quatre permissions couvrent la page :

| Permission | Ce qu'elle autorise |
|---|---|
| `components:view` | Consulter la page, vérifier un ordre et tester une requête. |
| `components:create` | Créer un composant. |
| `components:update` | Modifier un composant, enregistrer l'ordre et les interrupteurs, et rétablir le pipeline d'après la configuration. |
| `components:delete` | Supprimer un composant. |

![L'onglet À propos de la page Composants de règles : fonctionnement du pipeline d'inspection et vérification de l'ordre côté serveur n'indiquant rien à corriger.](../../images/panel-components-about.png)

L'onglet **À propos** (*About*) de la page explique le fonctionnement de l'ordre et répertorie ce que la vérification de l'ordre détecte dans l'ordre en cours d'édition ; l'onglet affiche un point lorsqu'il comporte des erreurs ou des avertissements.

## D'où vient l'ordre

`shieldon.stages` demeure la configuration par défaut, et la page n'enregistre que ce que vous modifiez par rapport à celle-ci, dans trois paramètres que seule cette page modifie (le point de terminaison des paramètres les refuse) :

- `pipeline.order` : l'ordre, enregistré uniquement lorsqu'il diffère de celui par défaut.
- `pipeline.enabled` et `pipeline.disabled` : les étapes activées ou désactivées par rapport à leur état par défaut. Une étape que vous n'avez jamais basculée continue de suivre la configuration.

Ils sont fusionnés avec la configuration à chaque requête :

- Sans rien d'enregistré, les étapes configurées s'exécutent dans leur ordre. Les étapes propres à Shieldon omises par `shieldon.stages` sont également listées, désactivées, après l'étape intégrée qui les précède dans l'ordre par défaut ; les composants créés dans le panneau sont placés avant le premier filtre, désactivés.
- Un ordre enregistré est conservé. Une étape ajoutée depuis (une classe ajoutée à `shieldon.stages`, un nouveau composant) est insérée après l'étape qui la précède dans l'ordre par défaut ; une étape disparue est omise et signalée par `shieldon:doctor` et par la page jusqu'à ce que l'ordre soit de nouveau enregistré.
- Une étape présente dans `pipeline.disabled` est désactivée, une présente dans `pipeline.enabled` est activée, et toute autre est activée lorsque `shieldon.stages` la mentionne. Ainsi, ajouter une classe à `shieldon.stages` ou en retirer une continue de fonctionner après que la page a enregistré un ordre, sauf si cette étape y a été basculée manuellement.

Une étape désactivée n'est jamais instanciée, de sorte que son constructeur ne coûte rien et que des options invalides ne peuvent pas faire échouer une requête.

### Retour à la configuration

La page marque chaque interrupteur modifié ici (« Set here »). **Back to the configuration** (*Retour à la configuration*, permission `components:update`, audité ; la route API est `DELETE /shieldon/api/components/pipeline`) efface ces trois paramètres. Sa boîte de confirmation indique combien de composants créés sur cette page seront désactivés (un composant est désactivé sauf s'il est activé ici), et l'action est jugée comme un ordre : une réinitialisation qui laisserait les règles stockées désactivées alors que les bannissements sont actifs redemande le mot de passe.

`php artisan shieldon:pipeline --reset` fait de même depuis le serveur : la commande liste les étapes qu'elle désactive et ce que relève alors la vérification de l'ordre, puis demande confirmation ; sans terminal (dans un script de déploiement), elle exige `--force`. Elle est également consignée dans le journal d'audit. `shieldon:pipeline` seule affiche l'ordre en vigueur et les étapes basculées par la page ; il en va de même pour `shieldon:doctor` et la [page System](admin-panel.md).

## Vérification de l'ordre

Chaque ordre est évalué sur le serveur avant d'être enregistré (ainsi que chaque modification apportée à un composant activé), et la page affiche ses constatations pendant l'édition. Un ordre comportant une erreur est refusé (422, accompagné des constats). Seules les étapes qui déclarent ce qu'elles font ([`DescribedStage`](extending.md)) sont évaluées.

Certaines règles s'appliquent à n'importe quelle étape, d'après ce qu'elle déclare faire :

| Constat | Gravité | Raison |
|---|---|---|
| Une étape pouvant autoriser s'exécute après un filtre | erreur pour les étapes de Shieldon, avertissement pour un composant ou une étape de l'application | Le visiteur qu'elle laisse passer est d'abord compté, et peut être soumis à un défi. Un composant peut le vouloir intentionnellement (compter tout le monde, puis laisser une API passer le contrôle du cookie). |
| Une étape qui refuse ou soumet un défi (qui n'est pas un filtre et ne peut pas autoriser) s'exécute après un filtre | avertissement | La requête est d'abord comptée, et le filtre peut lui soumettre un défi ou la bannir à la place. |
| Une résolution DNS qui ne peut pas autoriser s'exécute avant une étape moins coûteuse qui refuse | avertissement | La requête que l'étape peu coûteuse aurait refusée entraîne une résolution DNS. |
| Toutes les étapes sont désactivées | avertissement | Toutes les requêtes sont laissées passer. |

D'autres protègent ce qu'un administrateur attend des étapes propres à Shieldon, d'après leur identifiant :

| Constat | Gravité | Raison |
|---|---|---|
| Les règles stockées (`rule_list`) s'exécutent après une étape qui bloque (autre qu'un filtre), à l'exception de la règle IP et d'une étape pouvant autoriser (ligne suivante) | erreur | Une adresse autorisée sur la page Rules peut tout de même être bloquée. |
| Une étape pouvant autoriser, autre que la règle IP, s'exécute avant les règles stockées | erreur pour les robots de confiance, avertissement pour un composant ou une étape de l'application | Ceux qu'elle laisse entrer contournent les bannissements manuels et temporaires. |
| La règle IP (`ip`) s'exécute après une étape qui bloque, autre que les règles stockées | erreur | Sa liste d'autorisation ne l'emporte plus. |
| Les règles stockées s'exécutent avant la règle IP | avertissement | Un bannissement l'emporte sur la liste d'autorisation IP. |
| Un composant ou une étape de l'application pouvant autoriser s'exécute avant la règle IP | avertissement | Ceux qu'il laisse entrer contournent la liste de refus IP. |
| Une étape qui bloque (autre qu'un filtre) et ne peut pas autoriser, autre que la règle IP, les règles stockées et une étape demandant des bannissements, s'exécute avant les robots de confiance | avertissement | Un véritable moteur de recherche qu'elle cible est bloqué avant d'être vérifié. |
| Une étape qui demande des bannissements (le pot de miel, les sondes de scanners) s'exécute avant une étape pouvant autoriser, autre que la règle IP et les règles stockées | avertissement | Quiconque cette étape laisserait entrer, comme un robot de confiance, est banni à la place. |
| La limite de visiteurs simultanés s'exécute sans le filtre de fréquence au-dessus d'elle | avertissement | Un robot qui jette son cookie occupe une nouvelle place à chaque requête. |
| Les règles stockées sont désactivées alors que les bannissements temporaires sont actifs | avertissement | Les bannissements sont enregistrés mais rien n'agit dessus. |

Conservez donc le [pot de miel](honeypot.md) et les [sondes de scanners](scanner-probes.md) en dessous de la règle IP, des règles stockées et des robots de confiance, comme dans la configuration par défaut.

### Modifications qui assouplissent le pare-feu

Une modification qui introduit un constat assouplissant le pare-feu redemande le mot de passe comme les autres modifications sensibles (code 423 tant qu'il n'est pas fourni) : toutes les étapes désactivées, les règles stockées désactivées alors que les bannissements temporaires sont actifs, ou un composant ou une étape de l'application pouvant autoriser placé au-dessus des règles stockées ou de la règle IP (quiconque il laisse entrer, via un en-tête ou un agent utilisateur que n'importe qui peut envoyer, contourne les bannissements ou la liste de refus IP). Cela vaut pour l'enregistrement d'un ordre, la modification d'un composant activé (un refus transformé en autorisation) et la réinitialisation. Il s'agit de la [fenêtre de confirmation](panel-accounts.md) habituelle : dans les 15 minutes suivant la saisie du mot de passe, aucune nouvelle invite n'apparaît, et la carte des constats continue d'indiquer ce que la modification assouplit.

## Enregistrements simultanés

Les modifications de l'ordre et des composants s'effectuent une à une sous un verrou de cache (`settings.cache_store`), et chacune est évaluée par rapport à l'état à l'intérieur du verrou, de sorte que deux personnes enregistrant en même temps ne puissent pas enregistrer ensemble ce qu'aucune des deux vérifications n'aurait autorisé ; celle qui attend trop longtemps reçoit une erreur 409 et réessaie. Le verrou ne vaut que ce que vaut le cache : un cache sans verrous, ou le pilote `null` ou `array`, ne verrouille rien entre deux requêtes, et `file` ou `apc` ne verrouillent que sur un seul serveur (`shieldon:doctor` le signale dès que des composants sont utilisés).

La page renvoie également la version du pipeline qu'elle a chargée (`version` dans `GET /shieldon/api/components`, un hachage des trois paramètres et des composants enregistrés) lors d'un enregistrement, d'une réinitialisation ou d'une modification d'un composant : si quelqu'un d'autre a modifié le pipeline entre-temps, le serveur répond 409, la page recharge le pipeline, conserve votre modification adaptée à celui-ci, et vous enregistrez de nouveau. Un script appelant l'API du panneau peut omettre `version` et avoir le dernier mot.

`Shieldon::updateSettings()` et `shieldon:migrate-config` écrivent les paramètres directement, sans vérification de l'ordre et sans verrou. `updateSettings()` accepte aussi les clés `pipeline.*`, donc un ordre écrit de cette façon n'est pas vérifié ; `migrate-config` ne les écrit jamais (elle indique quelles classes ajouter à `shieldon.stages`). Réservez la gestion de l'ordre à la page et à `shieldon:pipeline`.

## Composants créés dans le panneau

Avec `components:create`, créez un composant sans code : un nom, son rôle, de 1 à 20 conditions, et s'il faut qu'une requête remplisse toutes les conditions ou au moins une, puis autoriser, refuser ou soumettre un défi. Une condition lit le chemin, la méthode, un en-tête (est présent, est égal à, contient), l'agent utilisateur (contient, est égal à) ou l'adresse (dans une plage IPv4 ou IPv6), et peut être inversée.

### Comment un chemin est comparé

- Le chemin d'une requête est lu de deux façons, toutes deux décodées une fois : tel que le routeur de Laravel le fait correspondre (le `/` final retiré, puis décodé, de sorte qu'un `//` initial, `.`, `..` et un `/` encodé restent présents), et résolu, en les normalisant. Ainsi `/%61dmin` et `/admin/` deviennent `/admin` dans les deux cas, tandis que `/x/../admin`, `//admin` et `/admin%2F` représentent d'autres routes pour le routeur (une route fourre-tout y répond) et `/admin` une fois résolus. D'autres routeurs peuvent interpréter un chemin différemment ; puisqu'une autorisation exige les deux lectures, cela penche du côté de la sécurité. « Starts with » (*commence par*) ne compte jamais un segment vide comme étant situé sous le chemin, donc `/webhooks//x` n'est pas sous `/webhooks`.
- Un composant qui refuse ou soumet un défi correspond lorsque ses conditions sont remplies selon l'une ou l'autre lecture, si bien que `/x/../admin` reste bloqué par un refus sur `/admin` ; un composant qui autorise ne correspond que lorsqu'elles sont remplies selon les deux lectures, si bien que `/x/../webhooks` ou `/webhooks/../admin` ne peuvent pas emprunter une autorisation écrite pour `/webhooks`. Une condition de chemin inversée suit la même règle : un refus sur « POST et pas `/api` » bloque `POST /login/../api`.
- Le chemin d'une condition s'écrit sous forme résolue (le formulaire refuse les séquences d'échappement `%`, `//`, `.`, `..` et un `/` final).
- « Is » (*est égal à*) compare le chemin entier ; « starts with » (*commence par*) s'arrête à une limite de segment, donc `/webhooks` correspond à `/webhooks` et `/webhooks/github` mais pas à `/webhooksevil` ; dans un motif, `*` représente n'importe quelle suite de caractères, `/` compris.
- Une méthode `GET` correspond également à `HEAD`, que Laravel route à l'identique.

Il n'y a aucune expression régulière, si bien qu'une condition ne peut pas être ralentie ; un motif comporte au plus 8 `*` et est évalué dans le pire des cas en temps O(n·m) (longueur du chemin multipliée par longueur du motif, toutes deux bornées).

### Utiliser un composant

Une requête bloquée par un composant est journalisée avec le motif `custom_rule` et le nom du composant. Un nouveau composant est créé désactivé : testez d'abord une requête, puis activez-le et enregistrez l'ordre.

Les composants sont conservés dans la table `shieldon_components` (100 au maximum) et mis en cache avec les paramètres (`settings.cache_store`, `settings.cache_ttl`) ; chaque serveur construit un composant une fois par version de la table, et seuls les composants activés sont lus, si bien qu'un site qui n'en utilise aucun ne paie rien pour eux.

Une ligne qui ne correspond plus au schéma attendu (modifiée manuellement en base de données) est listée sur la page avec l'anomalie et peut y être supprimée. Tant qu'elle est désactivée, rien ne la lit ; lorsqu'elle est activée, chaque requête passant par le middleware échoue avec une erreur 500, car le pare-feu échoue en mode fermé plutôt que d'ignorer une règle, jusqu'à ce qu'elle soit supprimée sur la page ; `shieldon:doctor` échoue dessus jusque-là.

Les composants ne peuvent lire ni la chaîne de requête (*query string*) ni le corps de la requête (un `Visitor` ne contient ni l'un ni l'autre). Pour tout ce qu'une condition ne peut pas exprimer, écrivez une [étape personnalisée](extending.md).

## Tester une requête

La page exécute une requête d'exemple (adresse, méthode, chemin, agent utilisateur, en-têtes) à travers l'ordre enregistré ou celui en cours d'édition, et indique quelle étape la trancherait et pourquoi. Seules les étapes évaluées en mémoire s'exécutent : les règles stockées, les robots de confiance, la règle DNS inverse et les filtres sont ignorés, de sorte qu'un essai ne compte rien, n'enregistre rien et n'effectue aucune résolution.

## Voir aussi

- [Comment ça fonctionne](how-it-works.md) : les étapes et leurs verdicts.
- [Extension](extending.md) : vos propres étapes, qui s'affichent sur cette page.
- [Limitations connues](known-limitations.md) : l'API REST et le serveur MCP ne lisent ni ne modifient encore le pipeline.
