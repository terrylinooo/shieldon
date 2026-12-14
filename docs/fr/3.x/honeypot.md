# Pot de miel

[Toute la documentation](README.md)

Les scanners extraient les points de terminaison API des scripts d'un site et les testent. Le pot de miel (*honeypot*) leur en donne quelques-uns à trouver : des URL leurres qui ressemblent à des points de terminaison de paiement, de commande et de compte, dissimulées dans votre JavaScript compilé, qu'aucun être humain ne sollicite jamais. Cette page explique ce qui se passe lorsque l'une d'elles est demandée, quelles requêtes sont refusées sans bannissement, comment mettre en place les pièges avec le plugin Vite et comment les maintenir opérationnels. En dehors de Laravel, consultez [Sans Laravel](without-laravel.md).

![Le pot de miel : shieldon:honeypot generate écrit des chemins leurres dans shieldon-honeypot.json ; le plugin Vite répartit du code leurre dans les paquets JavaScript compilés ; un scanner qui sollicite un leurre est refusé et banni, tandis qu'une requête navigateur intersite est refusée et journalisée mais non bannie par défaut.](../../images/honeypot.svg)

## Ce que fait un piège

Une requête vers un piège, quelle que soit la méthode, est refusée et l'adresse est bannie pendant `honeypot.ban_seconds` (un jour ; `0` ou `null` pour un bannissement définitif, ce qui le pousse également vers les [pare-feux en périphérie](edge-firewalls.md) ; un bannissement temporaire reste dans l'application). Elle est journalisée avec le motif `honeypot` et fait l'objet d'une [alerte](alerts.md) `honeypot_ban`. La durée du bannissement peut être modifiée à l'exécution sur la carte de l'étape dans la page [Composants de règles](rule-components.md).

## Requêtes qui ne bannissent pas

Certaines requêtes sont refusées sans bannissement, afin que personne ne puisse retourner le pot de miel contre vos propres visiteurs :

- Une requête d'un navigateur qui ne provient pas d'un script de votre propre site effectuant un `fetch` : seuls `Sec-Fetch-Site` `same-origin` (ou `none`), `Sec-Fetch-Dest` `empty`, `Sec-Fetch-Mode` `cors` (ou `same-origin`) et l'absence de `Sec-Purpose` entraînent un bannissement. Une balise `<img>` sur un autre site pointant vers un piège, un lien vers celui-ci, ainsi qu'un `<a ping>` ou `<link rel=prefetch>` dans du HTML publié par vos utilisateurs ne bannissent personne. Une requête dépourvue de tous ces en-têtes (scanners, scripts, clients en ligne de commande) est bannie, sauf si elle envoie `Sec-Purpose` (un préchargement ou prérendu).

  Les en-têtes reflètent la déclaration du client : un scanner qui envoie `Sec-Fetch-Site: cross-site` à chaque requête échappe au bannissement. Chacune de ses requêtes vers un piège reste refusée et journalisée, mais son adresse n'est pas bannie pour le reste du site. Pour le bannir malgré tout, activez `honeypot.ban_cross_site` (dans le panneau, *Ban requests made for other sites*, désactivé par défaut) : une requête indiquant `Sec-Fetch-Site: cross-site` ou `same-site` bannit alors quels que soient ses autres en-têtes. Le prix à payer est l'attaque qu'empêche le comportement par défaut : n'importe quelle page ouverte par vos visiteurs peut alors placer un piège dans une balise `<img>` et les faire bannir. Un piège étant caché dans vos scripts, une page doit lire votre bundle pour en trouver un ; voir [Bannir les requêtes émises pour d'autres sites](cross-site-bans.md).
- Une adresse interne (boucle locale, privée, CGNAT). Derrière un proxy auquel `TrustProxies` ne fait pas confiance, chaque client ressemble au proxy ; le bannir bloquerait tout le monde. Déclarez d'abord vos proxys de confiance ; `shieldon:doctor` avertit lorsque toutes les adresses sont approuvées, car un en-tête `X-Forwarded-For` falsifié permet alors de faire bannir n'importe quelle adresse sur un serveur joignable sans passer par le proxy.

## Mise en place

1. Créez le fichier de pièges et validez-le dans le dépôt avec l'application :

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Cela génère `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) contenant des chemins tels que `/api/v2/payments/paypal/capture/8f3a1c` ou `/billing/invoices/2210984/pdf`. Un chemin auquel répond une route de votre application, le panneau ou le formulaire de défi n'est jamais généré. `shieldon.honeypot.count` et `shieldon.honeypot.keywords` contiennent les valeurs par défaut.

2. Ajoutez le plugin Vite, qui lit le fichier lors de la compilation :

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Il insère du code mentionnant les pièges (tables de correspondance de points de terminaison, tables de routes, assistants de requêtes) au début, au milieu et à la fin du premier, du milieu et du dernier chunk JavaScript, après minification. Ce code n'est jamais appelé : il n'exécute rien et n'envoie aucune requête. Les source maps restent exactes ; le CSS et les autres fichiers ne sont pas modifiés, pas plus qu'un bundle serveur (SSR). Placez-le avant les plugins qui calculent un hachage ou listent les fichiers compilés (intégrité des sous-ressources, manifeste de précache d'une PWA), afin qu'ils voient le code final. Il ne fait rien sous `vite dev` et ne nécessite aucun paquet supplémentaire.

   | Option | Ce qu'elle fait |
   |---|---|
   | `file` | Le fichier de pièges, relatif au répertoire de la configuration Vite (`shieldon-honeypot.json`). |
   | `base` | Le chemin d'une application servie depuis un sous-répertoire, tel que `'/shop'`, placé avant chaque piège. |
   | `positions` | Emplacements dans un chunk où le code est inséré (`['start', 'middle', 'end']`). |
   | `chunks` | Un filtre des chunks à utiliser. |
   | `missing` | `'warn'` (par défaut), `'error'` ou `'ignore'` lorsqu'il n'y a pas de fichier de pièges. |
   | `enabled` | `false` désactive le plugin. |

3. Déployez avec le fichier de pièges. Le fournisseur de services achemine chaque piège à travers le pare-feu, de sorte qu'un piège est intercepté même lorsque le middleware `shieldon` ne s'exécute que sur le groupe `web`. Exécutez `php artisan route:cache` en production : sans cela, chaque requête lit le fichier de pièges et enregistre ses routes (le diagnostic avertit). Mettez de nouveau les routes en cache après avoir modifié le fichier de pièges ; sous Octane, redémarrez les workers. Sur [plusieurs serveurs](several-servers.md), le fichier est déployé avec chaque livraison, comme le code.

### Sans Vite

`php artisan shieldon:honeypot list --json` affiche les chemins sous forme de liste JSON afin que votre outil de build les insère dans un script, de la manière de votre choix : comme des chaînes que tout scanner analysant le script prendrait pour des points de terminaison. Le fichier est du JSON brut, vous pouvez donc aussi modifier les chemins à la main (`shieldon:doctor` indique s'il n'est plus lisible).

### Ziggy et Wayfinder

Les routes pièges n'ont pas de nom, si bien que `@routes` de Ziggy et les routes nommées de Wayfinder ne les affichent jamais dans une page ; elles portent à la place le paramètre par défaut de route `_shieldon_trap`. Si l'un de vos outils liste le chemin de chaque route, excluez les routes possédant ce paramètre par défaut. Wayfinder génère également un fichier d'actions par contrôleur, celui de `HoneypotController` contenant les chemins pièges sous un nom explicite : ne l'importez jamais (ni aucun fichier *barrel* de l'espace de noms `Shieldon`), ou supprimez `resources/js/actions/Shieldon` après `php artisan wayfinder:generate`.

## Gérer les pièges

`shieldon:honeypot list` affiche les pièges ; `shieldon:honeypot check` échoue si une route de l'application y répond depuis ; `shieldon:doctor` indique combien de pièges existent, ou signale que le pot de miel n'est pas configuré. Pour renouveler les pièges, exécutez `generate --force`, recompilez le front-end et déployez les deux ensemble. L'étape lit un fichier de pièges nouveau ou modifié dès la requête suivante, mais avec des routes mises en cache, les routes pièges restent celles du cache jusqu'à ce que vous relanciez `php artisan route:cache` (redémarrez aussi les workers Octane).

Laravel fait correspondre les routes en tenant compte de la casse, si bien que `/API/V2/...` pour un piège `/api/v2/...` n'atteint le pare-feu que là où le middleware `shieldon` s'exécute sur toutes les requêtes ; ailleurs cela renvoie une 404, comme pour n'importe quel chemin inconnu. Les routes restent enregistrées même lorsque l'étape est désactivée, et répondent 404.

## Place dans l'ordre d'exécution

`HoneypotRule` figure dans `shieldon.stages` et est activée par défaut ; sans fichier de pièges, elle ne fait rien au-delà d'un appel `stat()` par requête. Gardez-la en dessous de la règle IP, des règles stockées et des robots de confiance, comme par défaut (la [vérification de l'ordre](rule-components.md) avertit sinon) : une adresse autorisée et un robot de confiance, lequel exécute les scripts et peut suivre une URL qu'il y découvre, la contournent.

Un client qui revendique l'agent utilisateur d'un robot de confiance que l'étape des robots de confiance n'a pas pu vérifier (budget de requêtes DNS épuisé, ou échec DNS) est banni pendant 10 minutes au maximum ; si cette étape est désactivée, placée en dessous du pot de miel ou avec `deny_impostors` à `false`, rien ne vérifie cette revendication, et il est banni comme n'importe qui. Un visiteur déjà sous le coup d'un bannissement temporaire reçoit la page de défi sur un piège, comme sur n'importe quelle page : le bannissement intervient après le bannissement temporaire. Autorisez vos propres outils de surveillance et scanners de sécurité avant de les pointer vers le site.

## Voir aussi

- [Sondes de scanners](scanner-probes.md) : l'autre étape qui bannit pour une URL qu'aucun visiteur ne demande.
- [Bannir les requêtes émises pour d'autres sites](cross-site-bans.md).
- [Commandes Artisan](artisan.md) : `shieldon:honeypot`.
