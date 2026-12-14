# Le cookie JavaScript

[Toute la documentation](README.md)

`CookieFilter` soumet à un défi les clients qui n'exécutent pas JavaScript.
Cette page couvre son activation, le script qui définit le cookie, les requêtes
qui le transportent (AJAX, applications monopages, autres hôtes, clients API) et
ce que le filtre ne bloque pas. Il est désactivé par défaut.

## Activation

1. Décommentez `Filters\CookieFilter::class` dans `stages` dans
   `config/shieldon.php` (ou activez-le sur la page
   [Composants de règles](rule-components.md) du panneau).
2. Placez le composant dans le `<head>` du gabarit utilisé par chaque page
   protégée, avant `@vite` et vos propres scripts :

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Il génère un script en ligne qui définit le cookie pour 30 jours :

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

Le navigateur envoie ensuite le cookie avec chaque requête vers le même hôte, y
compris les appels `fetch` et XHR depuis la page, qui passent donc sans
problème. Une requête sans le cookie est comptabilisée par client :
`filters.cookie.limit` requêtes (5) dans la fenêtre `filters.cookie.window`
en secondes (une heure) passent, car une première visite n'a pas encore de
cookie ; la suivante reçoit un défi, et le client est banni comme tout autre
visiteur soumis à un défi.

## AJAX et API

Ce qui importe est de savoir si le client a exécuté le script, et non si la
requête est de type AJAX :

| Requête | Possède le cookie ? |
|---|---|
| `fetch` / XHR / Inertia / Livewire depuis une page ayant affiché le script | Oui, sur le même hôte. |
| Une application monopage dont le HTML n'est pas rendu par Laravel, sur le même hôte | Uniquement si l'application définit elle-même le cookie (ci-dessous). |
| Un front-end sur un autre hôte (`app.example.com` appelant `api.example.com`) | Non : le cookie est défini uniquement pour l'hôte de la page. |
| curl, applications mobiles, webhooks, autres serveurs, clients API | Non. |

Les clients sans le cookie reçoivent un défi après `limit` requêtes ; un client
qui demande du JSON reçoit un code 403 `{"message", "action": "challenge"}`,
qu'un client API ne peut pas résoudre. Gardez donc les routes destinées à ces
clients en dehors du middleware `shieldon` : son ajout au groupe `web` laisse
déjà `routes/api.php` à l'écart. Les étapes s'appliquent à toutes les routes sur
lesquelles le middleware s'exécute ; le filtre ne peut donc pas être désactivé
pour certaines routes seulement.

## Un front-end non rendu par Blade

Un front-end qui n'est pas rendu par Blade définit le même cookie avant sa
première requête, avec le nom et la valeur de `filters.cookie.name` et `.value` :

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Ce qu'il ne bloque pas

Le cookie ne contient aucun secret et ne peut pas être `HttpOnly`, puisque
JavaScript l'écrit. Un bot qui le définit manuellement passe : le filtre ne fait
qu'écarter les clients qui n'exécutent aucun script du tout, et le filtre de
fréquence continue de compter tout le monde.

Sans Laravel, affichez `$cookieFilter->script($nonce)` à la place du composant.

## Voir aussi

- [Fonctionnement](how-it-works.md) : les autres filtres.
- [Pilotes CAPTCHA](captcha.md) : ce que voit un client soumis à un défi.
