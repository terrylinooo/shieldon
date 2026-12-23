<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <strong>日本語</strong> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Laravel とのファーストクラス統合を備えた、PHP 向けの Web アプリケーションファイアウォールです。

Shieldon はアプリケーションに到達する前のすべてのリクエストを検査します。不要な IP アドレスやクローラーを拒否し、検索エンジンを DNS で検証し、各クライアントの閲覧速度や不審な挙動を計測して、スクリプトのような挙動を示すクライアントには CAPTCHA を表示します。認証をクリアした訪問者はそのまま閲覧を続けられ、過剰なアクセスを繰り返すスクリプトは永久 BAN にすることができます。管理パネルではブロックされた内容を確認でき、デプロイなしでルールや制限値を変更できます。

判定ロジックはフレームワークに依存しない純粋な PHP（`Shieldon\Core`）で実装されているため、WordPress やあらゆる PHP アプリケーションでも動作します。Laravel 環境では、ミドルウェア、設定、マイグレーション、Artisan コマンド、イベント、通知、キューを使ったロギング、そして管理パネル（`Shieldon\Laravel`）が提供されます。

![Shieldon 管理パネルのダッシュボード：過去7日間の拒否・チャレンジ・キュー待機リクエスト数、日別のブロック数、有効なルール、およびセットアップ状況を表示。](../docs/images/panel-dashboard.png)

## 防御の仕組み

![Shieldon の防御レイヤー：リクエストはまずエッジブロックリスト（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）を通過して BAN 済みクライアントを遮断し、次に任意のサーバー層で fail2ban が動作します。その後、PHP アプリのファイアウォールミドルウェアと検査パイプラインが許可、403 拒否、CAPTCHA チャレンジ、または 503 キュー待機を返します。期限付き BAN はアプリ内に留まり、永久 BAN（エスカレーションによるものはデフォルトで無効）および手動 BAN はエッジへプッシュされ、fail2ban 用のログに記録されます。](../docs/images/layers.svg)

すべてのリクエストはアプリケーション内のパイプラインの各ステージを通過します。ルールはリクエストの見た目（属性）から判定し、フィルターはクライアントの振る舞いから判定します。不審なクライアントには CAPTCHA と一時的な BAN が課され、アクセスを続けるクライアントは永久 BAN となり、その永久 BAN はエッジファイアウォールへプッシュされてサーバーに到達する前に遮断されます。エッジを前段に置かない単一サーバー構成では、代わりに [fail2ban](https://terrylinooo.github.io/shieldon/ja/3.x/fail2ban.html) を使ってサーバー自身のファイアウォールで遮断できます。詳しくは[動作の仕組み](https://terrylinooo.github.io/shieldon/ja/3.x/how-it-works.html)をご覧ください。

## 主な機能

- **[ルール](https://terrylinooo.github.io/shieldon/ja/3.x/how-it-works.html)**：IP 許可/拒否リスト、保存された BAN、User-Agent、ヘッダー、逆引き DNS。
- **[信頼されたクローラー](https://terrylinooo.github.io/shieldon/ja/3.x/how-it-works.html)**：Google や Bing などを DNS で検証し、なりすましを拒否。
- **[振る舞いフィルター](https://terrylinooo.github.io/shieldon/ja/3.x/how-it-works.html)**：リクエスト頻度、JavaScript Cookie、リファラー、クライアントごとのセッション数、オンライン訪問者数。
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/ja/3.x/captcha.html)**：サードパーティ不要の画像認証、Proof of Work、スライダーパズル、または reCAPTCHA や Turnstile。
- **[ハニーポット](https://terrylinooo.github.io/shieldon/ja/3.x/honeypot.html)**：JavaScript 内に隠されたおとり URL へアクセスしたスキャナーを BAN。
- **[スキャナープローブ](https://terrylinooo.github.io/shieldon/ja/3.x/scanner-probes.html)**：`/.env` や `/wp-login.php` などスキャナーが試行するパスへのアクセスを拒否し、試行を続けるスキャナーを BAN。
- **[ルールコンポーネント](https://terrylinooo.github.io/shieldon/ja/3.x/rule-components.html)**：パネル上でステージの並び替えや切り替え、独自ルールの構築が可能。
- **[エッジファイアウォール](https://terrylinooo.github.io/shieldon/ja/3.x/edge-firewalls.html)**：永久 BAN を Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF へプッシュ。
- **[アラート](https://terrylinooo.github.io/shieldon/ja/3.x/alerts.html)**：メール、Slack、Discord、Telegram による通知（フラッド保護付き）。
- **[管理パネル](https://terrylinooo.github.io/shieldon/ja/3.x/admin-panel.html)**：ダッシュボード、ルール、ログ、設定、監査ログ、ヘルスチェックに加え、[アカウント・ロール・二要素認証](https://terrylinooo.github.io/shieldon/ja/3.x/panel-accounts.html)を搭載。
- **[REST API](https://terrylinooo.github.io/shieldon/ja/3.x/api.html) と [MCP サーバー](https://terrylinooo.github.io/shieldon/ja/3.x/mcp.html)**：スクリプトや AI エージェントが API キーを用いて連携可能（エージェント向けの承認フローと厳格な制限制御付き）。
- **[複数サーバーでの運用](https://terrylinooo.github.io/shieldon/ja/3.x/several-servers.html)**：共有ストア、単一のスケジュール同期、サーバー固有の状態を持たない設計。
- **[Laravel なしでの利用](https://terrylinooo.github.io/shieldon/ja/3.x/without-laravel.html)**：素の PHP や WordPress でも同じファイアウォールを利用可能。

## 動作要件

- PHP 8.2 以上。
- Laravel 統合を使用する場合は Laravel 12 または 13（Laravel 13 には PHP 8.3 が必要）。
- データベース（MySQL、MariaDB、PostgreSQL、または SQLite）およびカウンター用にすべてのワーカー間で共有されるキャッシュストア（Redis、Memcached、データベース、または単一サーバーの場合はファイルストア）。
- デフォルトの画像 CAPTCHA を使用するための GD 拡張機能。

詳細は[インストール](https://terrylinooo.github.io/shieldon/ja/3.x/installation.html)を参照してください。

## クイックスタート

パッケージをインストールし、設定ファイルを公開してテーブルを作成します：

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

ミドルウェアを有効にする前に必ずマイグレーションを実行してください。ファイアウォールはリクエストごとにテーブルを読み取り、テーブルが存在しない場合はフェイルクローズ（遮断）します。その後、`bootstrap/app.php` の `web` グループにミドルウェアを追加してサイト全体を保護します：

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

CDN やロードバランサーの背後で運用する場合は、事前に Shieldon へ設定を伝えてください（Cloudflare などのエッジには `SHIELDON_TRUSTED_PROXY_PRESET`、ロードバランサーには Laravel の `TrustProxies` を使用します）。設定しない場合、すべての訪問者がプロキシのアドレスとして認識され、プロキシ自体が BAN されてしまいます。詳細は[インストール](https://terrylinooo.github.io/shieldon/ja/3.x/installation.html)を参照してください。

ブロックされたリクエストの記録はキュー済みジョブで行われるため、キューワーカーを起動します：

```bash
php artisan queue:work
```

また、`routes/console.php` にクリーンアップのスケジュールを追加します：

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

最初の管理パネルアカウントを作成して構成を診断し、`/shieldon/login` からサインインします：

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

各手順の詳細は[インストール](https://terrylinooo.github.io/shieldon/ja/3.x/installation.html)で解説しています。

## ドキュメント

[ドキュメント一覧](https://terrylinooo.github.io/shieldon/ja/3.x/)では各ドキュメントの概要とコントリビューター向けの設計ドキュメントをまとめています。

- **はじめに：** [インストール](https://terrylinooo.github.io/shieldon/ja/3.x/installation.html)、[動作の仕組み](https://terrylinooo.github.io/shieldon/ja/3.x/how-it-works.html)、[設定](https://terrylinooo.github.io/shieldon/ja/3.x/configuration.html)
- **保護機能：** [ルールコンポーネント](https://terrylinooo.github.io/shieldon/ja/3.x/rule-components.html)、[ハニーポット](https://terrylinooo.github.io/shieldon/ja/3.x/honeypot.html)、[スキャナープローブ](https://terrylinooo.github.io/shieldon/ja/3.x/scanner-probes.html)、[他サイト宛てのリクエストを BAN](https://terrylinooo.github.io/shieldon/ja/3.x/cross-site-bans.html)、[JavaScript Cookie](https://terrylinooo.github.io/shieldon/ja/3.x/javascript-cookie.html)、[CAPTCHA ドライバー](https://terrylinooo.github.io/shieldon/ja/3.x/captcha.html)
- **運用：** [アラート](https://terrylinooo.github.io/shieldon/ja/3.x/alerts.html)、[エッジファイアウォール](https://terrylinooo.github.io/shieldon/ja/3.x/edge-firewalls.html)、[fail2ban によるサーバー側ブロック](https://terrylinooo.github.io/shieldon/ja/3.x/fail2ban.html)、[複数サーバーでの運用](https://terrylinooo.github.io/shieldon/ja/3.x/several-servers.html)、[既知の制限事項](https://terrylinooo.github.io/shieldon/ja/3.x/known-limitations.html)
- **管理パネルと自動化：** [管理パネル](https://terrylinooo.github.io/shieldon/ja/3.x/admin-panel.html)、[パネルアカウント](https://terrylinooo.github.io/shieldon/ja/3.x/panel-accounts.html)、[REST API](https://terrylinooo.github.io/shieldon/ja/3.x/api.html)、[AI エージェントと MCP](https://terrylinooo.github.io/shieldon/ja/3.x/mcp.html)、[Artisan コマンドとファサード](https://terrylinooo.github.io/shieldon/ja/3.x/artisan.html)
- **Laravel 以外の環境：** [拡張](https://terrylinooo.github.io/shieldon/ja/3.x/extending.html)、[Laravel なしでの利用](https://terrylinooo.github.io/shieldon/ja/3.x/without-laravel.html)

## 2.x からのアップグレード

3.0 は全面的な書き直しです。[UPGRADE.md](../UPGRADE.md) に変更点と 2.x 環境からの移行手順（`php artisan shieldon:migrate-config` から始まるステップ）を記載しています。各リリースの変更点は [CHANGELOG.md](../CHANGELOG.md) をご覧ください。

## 他の言語版

Shieldon のコアは、ほかの 3 つの言語にも移植されています。それぞれ独立したパッケージ、汎用ミドルウェア、ドキュメントがあります。

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [ドキュメント](https://terrylinooo.github.io/shieldon.py/ja/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [ドキュメント](https://terrylinooo.github.io/shieldon.js/ja/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [ドキュメント](https://terrylinooo.github.io/shieldon.go/ja/) (net/http)

## 著者

**Terry Lin** によって開発されました — [terryl.in](https://terryl.in) · [Blog (日本語)](https://terryl.in/ja/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com/ja/)

## ライセンス

MIT
