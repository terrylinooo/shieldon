# JavaScript Cookie

[すべてのドキュメント](README.md)

`CookieFilter` は、JavaScriptを実行しないクライアントに対してチャレンジを課します。このページでは、このフィルターの有効化方法、Cookieを設定するスクリプト、Cookieが送信されるリクエスト（AJAX、シングルページアプリケーション、別ホスト、APIクライアントなど）と送信されないリクエスト、そしてこのフィルターでは防げないものについて説明します。デフォルトではオフになっています。

## 有効化する

1. `config/shieldon.php` の `stages` 内にある `Filters\CookieFilter::class` のコメントを外します（または管理パネルの[ルールコンポーネント](rule-components.md)ページからオンにします）。
2. 保護対象のすべてのページで使用しているレイアウトの `<head>` 内に、`@vite` や独自のスクリプトよりも前にコンポーネントを配置します。

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   これにより、有効期限30日のCookieを設定するインラインスクリプトが1つ出力されます。

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

その後、ブラウザーは同じホストへのすべてのリクエスト（ページからの `fetch` や XHR 呼び出しを含む）にこのCookieを付与して送信するため、リクエストが通過します。このCookieを持たないリクエストはクライアントごとにカウントされます。初回アクセス時にはまだCookieを持っていないため、`filters.cookie.window` 秒（1時間）以内に `filters.cookie.limit` 回（5回）までは通過します。それを超えた次のリクエストでチャレンジが発生し、チャレンジを受けた他の訪問者と同様にクライアントがBANされます。

## AJAXとAPI

重要なのはリクエストがAJAXかどうかではなく、クライアントがスクリプトを実行したかどうかです。

| リクエスト | Cookieを持つか？ |
|---|---|
| スクリプトを出力したページからの `fetch` / XHR / Inertia / Livewire | はい（同一ホストの場合）。 |
| 同一ホスト上でLaravelがHTMLをレンダリングしないシングルページアプリケーション | アプリ自身がCookieを設定する場合のみ（後述）。 |
| 別ホスト上のフロントエンド（`app.example.com` から `api.example.com` を呼び出すなど） | いいえ。Cookieはそのページのホスト専用に設定されます。 |
| curl、モバイルアプリ、Webhook、他サーバー、APIクライアント | いいえ。 |

Cookieを持たないクライアントは `limit` 回のリクエスト後にチャレンジを受けます。JSONを要求するクライアントはステータス403の `{"message", "action": "challenge"}` を受け取りますが、APIクライアントはこれを解決できません。そのため、このようなクライアント向けのルートは `shieldon` ミドルウェアの対象外にしてください。`web` ミドルウェアグループに追加している場合は、すでに `routes/api.php` は対象外になっています。ステージはミドルウェアが実行されるすべてのルートに適用されるため、一部のルートだけこのフィルターをオフにすることはできません。

## Bladeでレンダリングされないフロントエンド

Bladeでレンダリングされないフロントエンドでは、最初のリクエストを送信する前に、`filters.cookie.name` と `filters.cookie.value` に一致する名前と値で同じCookieを設定します。

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## このフィルターで防げないもの

このCookieには秘密情報が含まれておらず、JavaScriptから書き込むため `HttpOnly` にすることもできません。そのため、手動でこのCookieを設定するボットは通過します。このフィルターはスクリプトを一切実行しないクライアントをふるい落とすためのものであり、頻度フィルターによるカウントはすべてのクライアントに対して引き続き適用されます。

Laravelを使用しない環境では、コンポーネントの代わりに `$cookieFilter->script($nonce)` を出力してください。

## 関連項目

- [動作の仕組み](how-it-works.md)：その他のフィルターについて。
- [CAPTCHAドライバー](captcha.md)：チャレンジを受けたクライアントに表示される画面について。
