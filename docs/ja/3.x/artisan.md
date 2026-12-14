# Artisan コマンドとファサード

[すべてのドキュメント](README.md)

管理パネルで行うすべての操作は、サーバー上からも実行できます。このページでは、Shieldon の Artisan コマンド、自分のコードから使える `Shieldon` ファサード、および Shieldon がディスパッチするイベントを一覧で紹介します。

## コマンド

| コマンド | |
|---|---|
| `shieldon:install [--force]` | 設定ファイルとパネルのファイルを公開し、マイグレーションと最初のオーナー作成を案内します。`--force` を付けると公開済みの設定ファイルを上書きします。 |
| `shieldon:admin {task} [username]` | パネルのアカウントを管理します：`create`、`password`、`delete`、`list`、`reset-2fa`。[パネルアカウント](panel-accounts.md)を参照してください。 |
| `shieldon:doctor [--edge]` | セットアップを検査します。`--edge` を付けると各エッジプロバイダーにもリストを問い合わせます。パネルのシステムページでも同じチェックが実行されます。 |
| `shieldon:ban {ip} [--seconds=]` | アドレスを無期限または指定した秒数のあいだブロックします。CAPTCHA では解除できません。 |
| `shieldon:unban {ip} [--keep-counters]` | ブロックを解除し、そのアドレスのカウントをリセットします（`--keep-counters` を付けるとカウントを保持するため、上限を超えたままのクライアントには引き続きチャレンジが出ます）。 |
| `shieldon:list [--type=] [--limit=] [--page=]` | 保存済みの許可とブロックを新しい順に表示します（`--type`：`allow`、`deny`、`temporary_deny`、1 ページあたり 50 件）。 |
| `shieldon:prune [--log-days=] [--audit-days=]` | 期限切れのルール、古いログ、古い監査ログエントリー、古い承認要求を削除します。毎日定期実行するようスケジュールしてください。 |
| `shieldon:migrate-config {path} [--dry-run]` | 2.x の `config.json` を設定に変換します。[UPGRADE.md](../../../UPGRADE.md) を参照してください。 |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | ハニーポットのトラップファイルを作成し、トラップ一覧を表示し（`--json`：Vite を使わないビルド向けのパス一覧）、ルートがトラップに応答しないか検査します。[ハニーポット](honeypot.md)を参照してください。 |
| `shieldon:pipeline [--reset] [--force]` | 適用中の検査順序とルールコンポーネントページで切り替えられたステージを出力します。`--reset` は確認のあと（端末なしの場合は `--force`）、`shieldon.stages` に戻します。[ルールコンポーネント](rule-components.md)を参照してください。 |
| `shieldon:alert-test` | すべての送信先にテストアラートを送り、それぞれの結果を報告します。[アラート](alerts.md)を参照してください。 |
| `shieldon:edge-sync [--dry-run]` | 永久ブロックをエッジファイアウォールへ反映します。定期実行するようスケジュールしてください。[エッジファイアウォール](edge-firewalls.md)を参照してください。 |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | 信頼するプロキシのプリセット用にエッジの公開 IP 範囲を更新し、すべてのサーバーが参照するデータベースへ保存します。毎週定期実行するようスケジュールしてください。`--file` はプロバイダーからダウンロードしたファイル（Azure の Service Tags など）を読み込みます。`--path` は素の PHP 向けにディレクトリへファイルを書き出します。 |

`shieldon:admin`、`shieldon:ban`、`shieldon:unban`、`shieldon:pipeline --reset` は[監査ログ](admin-panel.md)に記録されます。

## ファサード

コードからも同じ操作を行えます。

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

ファサードにはこのほか、`unban($ip, resetCounters: false)`、有効期限付きの許可を行う `allow($ip, seconds: ...)`、`revokeAllow($ip)`、`resetCounters($ip)`、`settings()`（現在有効な設定）、キーを設定ファイルの値に戻す `updateSettings($values, forget: [...])`、`prune($logDays)` も用意されています。

`updateSettings()` は `pipeline.*` キーに対する[順序チェック](rule-components.md)を行わず直接設定を書き込むため、検査順序の変更はパネルまたは `shieldon:pipeline` から行ってください。

## イベント

各操作は Laravel のイベントディスパッチャーを通じてイベント（`Shieldon\Core\Events\IpBanned`、`VisitorBlocked`、`BanEscalated`、`CaptchaPassed` など）をディスパッチするため、通常のイベントと同様にリスナーを登録できます。[fail2ban](fail2ban.md) では永久ブロックを記録するリスナーの例を紹介しています。エージェントの承認要求時には `Shieldon\Laravel\Events\ApprovalRequested` がディスパッチされます。

## 関連項目

- [インストール](installation.md)：実行およびスケジュールするコマンド。
- [拡張](extending.md)
