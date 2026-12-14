# Pilotes CAPTCHA

[Toute la documentation](README.md)

Un visiteur soumis à un défi voit une page contenant un CAPTCHA. Le résoudre
lève son bannissement temporaire et réinitialise les compteurs des filtres, de
sorte que la requête suivante passe. Cette page compare les pilotes, explique
comment les pilotes auto-hébergés gèrent leurs jetons, et détaille la preuve de
travail et le puzzle à glissière : ce que chacun prouve, ce qu'il ne bloque pas
et ce qu'il coûte.

## Choisir un pilote

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) détermine ce qu'un
visiteur soumis à un défi doit résoudre ; la page Paramètres du panneau permet
de le changer à chaud. Après un changement (en particulier vers `slider`, dont
elle vérifie les clés, le répertoire de cache et les vues), exécutez une fois
`php artisan shieldon:doctor`.

| Pilote | Ce que fait le visiteur | Tiers |
|---|---|---|
| `image` (par défaut) | Saisit les caractères d'une image dessinée avec GD. | Aucun. |
| `pow` | Rien : le navigateur travaille un instant et soumet le formulaire lui-même. | Aucun. |
| `slider` | Fait glisser une pièce de puzzle dans le vide d'une image dessinée avec GD (ou utilise les touches fléchées). | Aucun. |
| `recaptcha`, `recaptcha_v3` | Coche la case de Google, ou rien (la v3 évalue un score en arrière-plan). | Google. |
| `turnstile` | Généralement rien ; Cloudflare décide. | Cloudflare. |

- Les pilotes `image` et `slider` nécessitent l'extension GD (`ext-gd`) ; sans
  elle, le premier visiteur soumis à un défi obtient une page d'erreur.
- `recaptcha` et `recaptcha_v3` lisent `RECAPTCHA_SITE_KEY` et
  `RECAPTCHA_SECRET_KEY` ; `turnstile` lit `TURNSTILE_SITE_KEY` et
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 secondes) est la durée maximale
  pendant laquelle Shieldon attend leur réponse.
- Avec `recaptcha_v3`, un visiteur dont le score est inférieur à `min_score`
  (0.5) n'a aucun puzzle de secours et continue de voir que la vérification a
  échoué jusqu'à l'expiration du bannissement ; ne vous fiez donc pas à lui seul
  pour des pages que les utilisateurs doivent impérativement pouvoir atteindre.
- Les scripts des fournisseurs doivent être autorisés par votre
  `Content-Security-Policy` ; les pages de Shieldon utilisent le nonce issu de
  `Vite::useCspNonce()` lorsqu'il y en a un.

Pour ajouter votre propre pilote, consultez [Extension](extending.md).

## La route du défi

Le formulaire est envoyé vers `captcha.route.path` (`shieldon/challenge`) et
renvoie le visiteur vers la page qu'il avait demandée. La route s'exécute en
dehors du groupe de middlewares `web` : elle n'a besoin ni de session ni de
jeton CSRF, et les middlewares qui définissent la locale depuis la session ou
l'utilisateur ne s'exécutent pas pour elle ; une page affichée après une
mauvaise réponse est donc dans la locale par défaut de l'application.

`captcha.route.middleware` (`throttle:10,1`, 10 par minute) empêche les clients
d'inonder les fournisseurs de requêtes de vérification via cette route, et
freine les solveurs automatisés.

## Jetons auto-hébergés

Les trois pilotes auto-hébergés ne conservent aucune session : le formulaire
transporte un jeton lié à l'adresse IP du visiteur, valable pour un seul essai
et consommé dans le magasin de compteurs. Il est signé avec
`SHIELDON_CAPTCHA_SECRET` lorsqu'il est défini, sinon avec une clé dérivée de
`APP_KEY`. Sur plusieurs serveurs, chacun doit disposer de la même clé et du
même magasin de compteurs ; consultez
[Exécution sur plusieurs serveurs](several-servers.md).

## Preuve de travail

La preuve de travail (`pow`) s'inspire d'[ALTCHA](https://altcha.org/) : la page
publie le SHA-256 d'un sel aléatoire et d'un nombre secret, et un script dans le
navigateur teste des nombres jusqu'à le trouver, puis soumet le formulaire ; le
serveur vérifie la réponse avec un seul hachage. Le script est intégré
directement dans la page, y compris sur les pages HTTP ; il n'y a ni fichier
externe, ni cookie, ni suivi.

- Ce qu'elle prouve, c'est que le client exécute JavaScript ; consommer du CPU
  n'est pas l'objectif. Un solveur automatisé (la même recherche en code natif)
  ne paie que quelques millisecondes par jeton, et la résolution lève le défi et
  réinitialise les compteurs des filtres ; un tel client n'est donc freiné que
  par la limitation de débit de la route du défi (`captcha.route.middleware`, 10
  par minute), et l'escalade ne l'intercepte pas non plus. Pour bloquer les
  scrapers, resserrez cette limitation ou utilisez `image`, `turnstile` ou
  `recaptcha`.
- `max_number` règle la difficulté, soit le nombre maximal de valeurs que le
  navigateur essaie (de 1 000 à 10 000 000). Au pire cas avec la valeur par
  défaut de 250 000 : environ 0,3 seconde dans Chrome sur ordinateur (mesuré),
  1 à 1,5 seconde sur un téléphone de milieu de gamme et environ 3 secondes sur
  un vieux téléphone d'entrée de gamme (estimé) ; la moyenne correspond à la
  moitié. Doubler `max_number` double toutes ces durées.
- Avec une `Content-Security-Policy`, la page doit transmettre son nonce
  (`Vite::useCspNonce()` ; `FormOptions` sans Laravel), sinon le script est
  bloqué. Le CAPTCHA image n'a besoin d'aucun script. Tant que le script ne
  s'exécute pas, la ligne d'état indique quoi faire en cas de blocage : activer
  JavaScript, ou contacter le site si ses réglages bloquent la vérification.
- Après un essai infructueux, la page attend que le visiteur clique sur le
  bouton au lieu d'envoyer le formulaire automatiquement. Dans un onglet en
  arrière-plan, le calcul continue par tranches plus longues.

## Puzzle à glissière

Le puzzle à glissière (`slider`) reprend l'interaction de
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha) : GD découpe une
encoche en forme de pièce de puzzle dans une image, et le visiteur y fait
glisser la pièce à la souris, au doigt ou au stylet, ou la déplace avec les
touches fléchées (Maj pour dix pixels, Début et Fin) avant d'appuyer sur Entrée
ou sur le bouton. Le relâchement verrouille la poignée, indique que la réponse
est en cours d'envoi et soumet le formulaire un instant plus tard ; rien ne
ressemble à une validation tant que le serveur n'a pas vérifié la réponse. Après
un essai infructueux, la page attend un clic sur le bouton, et la pièce reste
déplaçable.

### Ce qu'il ne bloque pas

Son avantage par rapport à `image` est l'ergonomie sur écran tactile, rien de
plus. Soyez conscient de ce qu'il n'arrête pas :

- **Devinettes à l'aveugle.** Un script qui ne regarde jamais l'image et envoie
  n'importe quelle position `x` atteignable réussit dans
  `(2 × tolerance + 1) / positions` des essais : environ 5 % par défaut (mesuré :
  5,4 % sur 4 000 essais). Le pilote refuse les réglages dépassant 6 %. Chaque
  réussite lève le défi et réinitialise les compteurs.
- **Détection de l'encoche.** Elle est nettement visible dans l'image. L'ombrage
  de l'encoche change à chaque rendu, ce qui déjoue une comparaison par
  multiple fixe ; toutefois, la correspondance de modèle normalisée (un appel
  OpenCV), la détection de contours ou un modèle de vision parviennent tout de
  même à la trouver. Un leurre plus pâle d'une autre forme peut être découpé sur
  sa droite (jamais sur sa gauche, où un visiteur glissant depuis le départ le
  rencontrerait en premier) : cela incite les humains à regarder la forme, mais
  n'apporte rien contre les machines, puisque l'encoche la plus sombre ou la
  plus à gauche reste la vraie.
- **Glissements simulés.** Les vérifications du glissement (au moins 300 ms,
  `min_duration` ; une trajectoire de pointeur qui n'est pas une ligne droite
  parfaite à vitesse constante) sont produites par le navigateur du visiteur, et
  une réponse au clavier n'a aucune trajectoire du tout ; un bot peut donc
  envoyer n'importe quelles données valides. Elles augmentent le coût
  d'écriture d'un script, sans plus.

### La limite d'erreurs

Ce qui freine un script, c'est la limitation de débit de la route du défi
(`captcha.route.middleware`, 10 par minute) et la **limite d'erreurs** : après
`max_misses` mauvaises réponses (3), un client — compté comme le font les filtres
(une adresse IPv4, ou un réseau IPv6 de `ipv6_prefix` bits) — attend jusqu'à
`miss_window` secondes (600) et son formulaire indique le nombre de minutes.
Chaque réponse consomme son essai dès son arrivée, avant même d'être vérifiée,
de sorte que des réponses envoyées simultanément comptent aussi. Un script à
l'aveugle réussit alors environ une fenêtre sur six (mesuré : 15,8 % sur 3 000
fenêtres de dix minutes). Seules les réponses munies d'un jeton authentique
sont comptées, si bien que personne ne peut bloquer une autre adresse. Contre les
scrapers, utilisez `turnstile` ou `recaptcha`.

Le coût de cette limite d'erreurs : **toutes les personnes derrière une même
adresse forment un seul client.** Les visiteurs derrière un NAT d'opérateur
(CGNAT), dans un bureau ou sur un `/64` d'école la partagent ; lorsque l'un
d'eux échoue trois fois, chaque visiteur soumis à un défi à cet endroit attend
jusqu'à dix minutes. Les leviers de réglage : augmenter `max_misses`, raccourcir
`miss_window`, définir `max_misses` à `0` pour désactiver la limite (un script à
l'aveugle réussit alors environ 5,4 % de ses essais, freiné uniquement par la
limitation de débit de la route), ou choisir un autre pilote pour un site ayant
beaucoup de visiteurs derrière des adresses partagées.

### Vérification d'une réponse

Seul `x` est secret, et il ne quitte jamais le serveur : le jeton transporte un
HMAC de cette valeur, et le serveur vérifie le `x` envoyé ainsi que les pixels
situés à moins de `tolerance` (4, de 1 à 10) de celui-ci, soit au plus 9 HMAC.
Une seule réponse par jeton, bonne ou mauvaise.

### Taille, images et coût

L'image mesure `width` par `height` (320 par 160 ; de 200 à 640 par 100 à 400
pixels) et la pièce `piece_size` (50 ; de 30 à 80). Chaque `form()` dessine deux
images, intégrées en URI `data:`. Mesuré sur notre conteneur de test (PHP 8.4,
sans extension de couverture) : environ 3,6 ms de CPU contre 1,0 ms pour
`image`, et une page d'environ 30 Ko (une image PNG 256 couleurs d'environ 9 Ko,
la pièce d'environ 2,5 Ko, encodées en base64).

`backgrounds` accepte vos propres images (chemins absolus vers des fichiers
JPEG, PNG, GIF ou WebP d'au plus 12 mégapixels ; environ deux fois la taille du
puzzle suffit largement), recadrées pour s'ajuster et envoyées en JPEG lorsque GD
le gère. La première utilisation d'une grande image la décode (un PNG de 12 MP :
95 à 145 ms et 83 Mo) ; une copie mise à l'échelle au double du puzzle est
conservée dans le processus et dans `cache_path`
(`storage/framework/cache/shieldon` ; `null` la conserve uniquement dans le
processus), après quoi une page prend environ 6 ms dans le même processus et
17 ms (5 Mo) dans un nouveau processus.

### Le répertoire de cache

- Seules les pages servies écrivent des copies : le répertoire est créé par la
  première page, avec le mode par défaut diminué de l'umask comme le cache de
  fichiers de Laravel crée le sien, et chaque copie n'est lisible que par son
  propriétaire. Les commandes Artisan n'y écrivent jamais rien, afin qu'une
  commande exécutée en tant que root ou utilisateur de déploiement ne laisse
  aucun fichier inutilisable par l'utilisateur du serveur web ; les workers
  Octane conservent leur copie en mémoire dans le processus. L'utilisateur du
  serveur web doit pouvoir écrire dans ce répertoire.
- Une copie n'est utilisée que si l'utilisateur du processus lecteur en est
  propriétaire et qu'elle a la bonne taille mise à l'échelle ; une nouvelle
  version de l'image, ou une nouvelle taille de puzzle, remplace l'ancienne
  copie du fichier. Les copies d'images que vous n'utilisez plus restent sur
  place : videz `cache_path` après avoir modifié `backgrounds`.
- La commande doctor indique sous quel utilisateur elle a vérifié le répertoire.
  La page Système du panneau (`GET /system`) s'exécute en tant que l'utilisateur
  du serveur web et avertit lorsque cet utilisateur ne peut pas écrire dans le
  répertoire ou n'en est pas propriétaire. `php artisan shieldon:doctor`,
  exécuté en tant qu'utilisateur de déploiement ou root, signale seulement le
  propriétaire et le mode du répertoire, puisqu'un répertoire créé par le
  serveur web ne lui appartient pas ; vérifiez dans le panneau, ou exécutez la
  commande en tant que l'utilisateur du serveur web
  (`sudo -u www-data php artisan shieldon:doctor`). Les deux avertissent lorsque
  le répertoire est absent et ne peut pas être créé, ainsi que lorsqu'un gabarit
  ou une vue de défi publiés omettent les styles du puzzle à glissière.

### Styles et accessibilité

- L'image s'adapte à la largeur de la page ; le script convertit les pixels
  d'écran en pixels de l'image. Ses styles figurent dans le gabarit de défi de
  Shieldon, qui les récupère auprès de tout pilote implémentant `HasStyles` ;
  une page personnalisée a besoin de `$captcha->styles()` dans son `<style>`. Un
  gabarit publié doit conserver `@stack('styles')` ; consultez
  [Configuration](configuration.md). Comme pour `pow`, une CSP nécessite le
  nonce, et la ligne d'état indique quoi faire lorsque le script est bloqué.
- Accessibilité : la poignée porte `role="slider"` avec sa valeur, ses
  instructions au clavier sont annoncées lorsqu'elle reçoit le focus, et chaque
  déplacement au clavier active le bouton du formulaire. Un visiteur qui ne peut
  pas voir l'image ne peut pas le résoudre : conservez le lien de contact de la
  page de défi (`pages.contact_url`), ou proposez un autre pilote.

## Voir aussi

- [Fonctionnement](how-it-works.md) : le bannissement temporaire qu'un CAPTCHA
  lève.
- [Sans Laravel](without-laravel.md) : construire un pilote en PHP pur.
- [Extension](extending.md) : votre propre pilote.
