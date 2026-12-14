# Comptes du panneau

[Toute la documentation](README.md)

Le panneau d'administration dispose de ses propres comptes, distincts des utilisateurs de votre application. Cette page décrit leur création, la connexion, les rôles et permissions, l'authentification à deux facteurs, la confirmation demandée avant les modifications sensibles, ainsi que la manière de laisser entrer les utilisateurs de votre application via une gate.

## Création des comptes

Chaque compte possède un nom d'utilisateur, un mot de passe d'au moins 12 caractères (haché avec `Hash` de Laravel), un nom affiché, un rôle et un ensemble de permissions. Le premier compte est un Propriétaire, et il ne peut être créé que sur le serveur :

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Créer un compte (Propriétaire sauf si `--role` indique `admin`, `operator` ou `viewer`). |
| `password {username} [--password-stdin]` | Définir un nouveau mot de passe ; le compte est déconnecté partout. |
| `delete {username} [--force]` | Supprimer un compte ; le dernier Propriétaire est conservé. |
| `list` | Les comptes, leurs rôles, leur second facteur et leur dernière connexion. |
| `reset-2fa {username}` | Désactiver le second facteur d'un compte, en cas de téléphone perdu. |

Les mots de passe sont saisis via une invite masquée ou depuis l'entrée standard, jamais en argument, et ne sont ni affichés ni journalisés. Après le premier Propriétaire, les Propriétaires ajoutent les autres comptes depuis la page Utilisateurs du panneau.

## Connexion

![La page de connexion : le logo Shieldon au-dessus d'une carte blanche contenant les champs nom d'utilisateur, mot de passe et le bouton Se connecter.](../../images/panel-login.png)

La page de connexion se trouve à `{panel.path}/login` (`/shieldon/login`). Une tentative échouée indique uniquement que les identifiants ne correspondent pas, que le nom d'utilisateur existe ou non ; les tentatives sont limitées par couple nom d'utilisateur/adresse et par adresse. La connexion attribue un nouvel identifiant de session, conserve le compte dans une clé de session propre à Shieldon (l'utilisateur `Auth` de votre application reste intact) et expire après `shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`) minutes d'inactivité, ou immédiatement lorsque le mot de passe change. La déconnexion s'effectue via une requête POST.

Chaque connexion, réussie ou non, est enregistrée dans le [journal d'audit](admin-panel.md).

## Rôles et permissions

Chaque permission correspond à une action sur un domaine du panneau : `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit` et `system`, avec `view`, `create`, `update`, `delete`, ainsi que `logs:export`, `edge:sync`, `edge:test`. Un rôle coche ses permissions prédéfinies ; chaque case reste modifiable par compte, à ceci près qu'un Propriétaire détient toutes les permissions et que seuls les Propriétaires détiennent les permissions `users`.

| Rôle | Préréglage |
|---|---|
| Propriétaire | Tout, et le seul rôle qui gère les comptes. |
| Administrateur | Tout sauf les comptes (la page Système et le journal d'audit inclus). |
| Opérateur | Les règles, journaux, pare-feu périphériques, clés API et approbations ; consulte le tableau de bord, les paramètres, les composants de règles et si les identifiants sont définis. |
| Lecteur | Consulte le tableau de bord, les règles, les journaux, les pare-feu périphériques, les paramètres, les composants de règles et les approbations, ainsi que si les identifiants sont définis ; ne modifie rien. |

Le serveur vérifie la permission à chaque appel API ; le panneau se contente de masquer ce qu'un compte n'a pas le droit d'utiliser. Les identifiants périphériques sont en écriture seule : le panneau indique s'ils sont définis, jamais leur valeur. Le dernier Propriétaire ne peut être ni supprimé ni affecté à un autre rôle.

`audit:view` affiche le rôle, les permissions et les adresses de connexion de chaque compte (voir [Journal d'audit](admin-panel.md)), même pour un compte ne disposant pas de `users:view`.

![La page Utilisateurs : le tableau des comptes avec le rôle de chaque personne, l'état de l'authentification à deux facteurs, la dernière connexion et les actions, ainsi que la carte permettant de choisir quels rôles doivent utiliser l'authentification à deux facteurs.](../../images/panel-users.png)

## Authentification à deux facteurs

![La page Compte : le résumé du compte connecté, le formulaire de changement de mot de passe et la carte d'authentification à deux facteurs avec son état actuel et le bouton de configuration.](../../images/panel-account.png)

Sur la page Compte, chaque personne peut modifier son mot de passe et activer un second facteur : un code TOTP issu d'une application d'authentification (RFC 6238 : 30 secondes, 6 chiffres), configuré à partir d'un QR code affiché dans la page, ainsi que 10 codes de récupération à usage unique affichés une seule fois. Les secrets sont chiffrés avec la clé de votre application, les codes de récupération sont stockés sous forme hachée et chaque code n'est accepté qu'une seule fois.

Sur la page Utilisateurs, un Propriétaire peut exiger un second facteur pour certains rôles (ces comptes doivent alors le configurer juste après leur mot de passe) et réinitialiser celui d'un autre compte. `shieldon:admin reset-2fa` fait de même depuis le serveur.

## Confirmation des modifications sensibles

Modifier les comptes ou les permissions, les identifiants périphériques et les seconds facteurs, créer une clé API et effectuer une [modification du pipeline qui assouplit le pare-feu](rule-components.md) demandent de nouveau le mot de passe (ou un code) si la dernière saisie remonte à plus de 15 minutes. Tant que ce n'est pas confirmé, le serveur répond par un code 423. Cela s'applique aux comptes propres à Shieldon ; en mode gate, cela relève de votre application (voir ci-dessous).

## Utiliser plutôt les utilisateurs de votre application

Définissez `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) pour laisser entrer les utilisateurs connectés de votre application via la gate `viewShieldon`, sans page de connexion ni comptes propres à Shieldon, pour une authentification unique (SSO). Tant que vous n'avez pas défini la gate, elle refuse tout le monde. Définissez-la dans la méthode `boot()` d'un fournisseur de services :

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Toute personne autorisée par la gate détient toutes les permissions sauf celles sur les comptes. Chaque permission est accordée, sauf si vous définissez une gate nommée `shieldon:<area>:<action>` pour elle ; seules les permissions dotées d'une gate s'y conforment :

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

En mode gate, le panneau ne redemande pas le mot de passe avant une modification sensible (le mode sudo appartient à l'application, tout comme le second facteur). Pour le conserver, protégez ces permissions par une gate qui exige une confirmation récente via la route `password.confirm` de votre application :

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Pour rediriger les visiteurs non connectés vers la page de connexion de l'application au lieu d'une erreur 403, ajoutez votre middleware d'authentification (`auth`) à `shieldon.panel.middleware`, uniquement en mode gate ; en mode `shieldon`, laissez-le de côté, sinon la connexion de l'application passerait avant celle du panneau.

Le menu du compte affiche l'utilisateur de l'application par son nom (son `name`, `username` ou `email`) et ne propose que la langue : le compte, son mot de passe, son second facteur et la déconnexion appartiennent à votre application, et le panneau n'a aucune session propre à fermer. Les pages Utilisateurs et Compte sont désactivées. Les clés API, l'API REST, le serveur MCP et la documentation API appartiennent aux comptes propres à Shieldon et ne sont donc pas disponibles en mode gate.

`php artisan shieldon:doctor` vérifie le mode, émet un avertissement lorsqu'aucun Propriétaire n'existe encore et échoue en mode gate tant que `viewShieldon` n'est pas définie.

## Voir aussi

- [Panneau d'administration](admin-panel.md).
- [Commandes Artisan](artisan.md) : `shieldon:admin`.
