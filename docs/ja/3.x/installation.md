# インストール

[すべてのドキュメント](README.md)

このガイドでは、Laravel アプリに Shieldon をインストールする手順を説明します。パッケージの導入、テーブルの作成、ミドルウェアの登録、プロキシ配下でのクライアントアドレス取得、キューワーカー、定期クリーンアップ、最初の管理パネルアカウントの作成までを扱います。最後に確認コマンドと Shieldon アップデート後の手順を記載しています。Laravel を使用しないサイトについては、[Laravel なしでの利用](without-laravel.md)をご覧ください。

## 動作要件

- PHP 8.2 以上。
- Laravel 12 または 13（Laravel 13 には PHP 8.3 が必要）。
- 保存するルール、ログ、設定用のデータベース：MySQL、MariaDB、PostgreSQL、または SQLite。
- カウンター用にすべてのワーカーが共有するキャッシュストア（Redis、Memcached、database、単一サーバーの場合は file）。`array` ストアはリクエストごとにすべてを忘れるため、どの制限も発動しません。
- デフォルトの画像 CAPTCHA とスライダーパズルには GD 拡張が必要。Proof of Work CAPTCHA には不要。Google reCAPTCHA と Cloudflare Turnstile にはそれぞれのキーが必要です。[CAPTCHA ドライバー](captcha.md)を参照してください。

オプション：

- AI エージェントが利用する [MCP サーバー](mcp.md) 用の [laravel/mcp](https://github.com/laravel/mcp)（`^1.4`）。
- サービスアカウントのキーで署名する Google Cloud Armor の[エッジファイアウォール](edge-firewalls.md)用の openssl 拡張。

## パッケージのインストール

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` は `config/shieldon.php` と管理パネルのビルド済みファイルを公開（publish）します。`--force` を指定しない限り既存の設定ファイルは上書きされませんが、パネルのファイルは常に最新の状態に更新されます。ターミナルで実行すると、マイグレーションの実行と最初のパネルアカウントの作成を行うかどうか尋ねられます。

## マイグレーション

マイグレーションファイルは公開されません。`php artisan migrate` によってパッケージから直接実行されるため、Shieldon をアップグレードした後も `php artisan migrate` を実行するだけで新しいテーブルやカラムが反映されます。

マイグレーションを変更したい場合は、最初の `migrate` を実行する前に公開してください：

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

公開したファイルは、パッケージ内のファイルの代わりに実行されます。最初の `migrate` の後に公開すると新しいタイムスタンプが付与され、テーブルを再度作成しようとしてしまうので注意してください。アプリ側で独自のマイグレーションを実行する場合は、`shieldon.database.migrations` を `false` に設定すると `migrate` の対象から完全に除外できます。

テーブル名は `shieldon.database.tables` で指定し、デフォルト以外の接続を使う場合は `shieldon.database.connection`（`SHIELDON_DB_CONNECTION`）で選択します。マイグレーションは実行時に設定されている名前でテーブルを作成するため、テーブル名を変更した場合はテーブルをリネームするか、マイグレーションをロールバックしてから再実行してください。

> **ミドルウェアを有効にする前にマイグレーションを実行してください。** デフォルトのステージはリクエストごとに Shieldon のルールテーブルを読み取り、またすべてのリクエストで設定が必要になります。テーブルが存在するまで、あるいはデータベースが停止している間は、ミドルウェアを通るリクエストはチェックを素通りせずエラーで失敗します（ファイアウォールはフェイルクローズで動作します）。`php artisan shieldon:doctor` はテーブル、設定、ステージ、カウンターストア、CAPTCHA ドライバー、パネルを検証します。パネルの [System ページ](admin-panel.md)でも同じチェックを実行できます。

## ルートの保護

`shieldon` ミドルウェアでルートを保護します。サイト全体を保護する場合は、`bootstrap/app.php` の `web` グループ末尾に、セッションミドルウェアの後ろへ追加してください（セッションフィルターで必要になります）：

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

一部のルートのみに適用する場合：

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

`web` グループに追加すれば `routes/api.php` は対象外となり、[JavaScript Cookie](javascript-cookie.md) を有効にした場合でも API クライアントは影響を受けません。Shieldon のうち次の 2 つの機能はこのミドルウェア外で独自に動作します：[ハニーポット](honeypot.md)のトラップルート、およびルートが応答しないパスを[スキャナープローブ](scanner-probes.md)ステージが確認できるようにするグローバル `CatchProbes` ミドルウェアです。

`SHIELDON_ENABLED=false`（`shieldon.enabled`）を設定すると、ミドルウェアを外さずにファイアウォールを無効化できます。

## CDN やロードバランサー配下での利用

CDN やロードバランサーの配下では、接続元が訪問者ではなくプロキシになります。Shieldon に設定を伝えるまではすべての訪問者がプロキシのアドレスを持つことになり、全員で 1 つのカウンターを共有してしまうため、少しアクセスが増えただけで全員にチャレンジが表示され、BAN されるとプロキシごとすべての訪問者が遮断されてしまいます。ミドルウェアを有効にする前に必ず設定してください：

- **エッジ配下の場合**（Cloudflare、Amazon CloudFront、Google のロードバランサー、Azure Front Door）、`.env` にその名前を指定します：

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  これにより Shieldon は、接続がエッジの公開 IP 範囲から来ている場合にのみ、エッジのヘッダーからクライアントのアドレスを読み取るようになります。このプリセットは Shieldon 専用のものです。アプリ内の他の箇所で `Request::ip()` を使う場合は、Laravel の `TrustProxies` も設定してください。[エッジ配下での実際のクライアント IP](edge-firewalls.md)を参照してください。
- **独自のロードバランサーやリバースプロキシ配下の場合**は、Laravel の `TrustProxies` にそのアドレスを設定してください。Shieldon は `Request::ip()` を参照します。さらにその前段にエッジがある場合は、[複数サーバーでの運用](several-servers.md)をご覧ください。

`php artisan shieldon:doctor` はプリセットと、その IP 範囲リストの経過日数を確認します。

## キューワーカーの実行

ブロックされたリクエストのログ記録や通知の送信は、訪問者を待たせないようキュー投入されたジョブによって処理されるため、キューワーカーを実行してください：

```bash
php artisan queue:work
```

`sync` 接続では結局リクエスト処理中に実行されます。`shieldon.logs.queue` と `shieldon.notifications.queue` で接続先とキューを指定できます（`SHIELDON_QUEUE_CONNECTION`、`SHIELDON_QUEUE`）。攻撃を受けている最中はブロックされたリクエストごとに 1 つのジョブが発生するため、他のジョブが後ろで待たされないよう専用キューを割り当てることを検討してください。

## クリーンアップのスケジュール設定

`routes/console.php` で `shieldon:prune` をスケジュール登録してください。期限切れのルール、古いログ、古い監査ログエントリ、古い承認リクエストを削除します：

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

複数サーバー構成では `onOneServer()` が重要になります。[複数サーバーでの運用](several-servers.md)を参照してください。

## 最初のパネルアカウントの作成

最初のパネルアカウントは Owner 権限となり、Artisan コマンドからのみ作成できます（`shieldon:install` でも作成を提案します）：

```bash
php artisan shieldon:admin create admin
```

その後、`/shieldon/login` からサインインします。その他のアカウント、ロール、2 要素認証、あるいはアプリ自身のユーザーをログインさせる方法については、[パネルアカウント](panel-accounts.md)をご覧ください。

## セットアップの確認

```bash
php artisan shieldon:doctor
```

`doctor` コマンドはテーブル、設定、ステージ、カウンターストア、CAPTCHA ドライバー、アラート、エッジファイアウォール、パネルを確認し、単一サーバーでのみ動作する設定があれば警告を出します。`--edge` を付けると、各エッジファイアウォールに対してもリストを問い合わせます。パネルの [System ページ](admin-panel.md)でも同じチェックを実行できます。

## Shieldon（3.x）アップデート後の手順

`composer update` を実行した後：

1. 新しいテーブルやカラムを反映するため `php artisan migrate` を実行します。
2. パネルのビルド済みファイルを再公開します（古くなっている場合はパネル上に通知が表示されます）：

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` でも同じ処理が行われます。
3. ルートや設定をキャッシュしている場合は、再度キャッシュを作成します（`php artisan optimize`）。

2.x のサイトを移行する場合は、[UPGRADE.md](../../../UPGRADE.md) をご覧ください。

## 関連項目

- [仕組み](how-it-works.md)：ミドルウェアが各リクエストに対して行う処理。
- [設定](configuration.md)：`config/shieldon.php` の全セクション。
- [管理パネル](admin-panel.md)：パネルに表示される内容。
