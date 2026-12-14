# アラート

[すべてのドキュメント](README.md)

Shieldonは、IPアドレスをBANした際にメール、Slack、Discord、またはTelegramで通知できます（追加パッケージは不要です）。このページでは、通知先ルートの設定、テスト送信、通知対象イベントの選択、フラッド保護、およびその他のチャンネルを通じたアラート送信について説明します。Laravel以外の環境については、[Laravelなしでの利用](without-laravel.md)を参照してください。

## 通知先ルートの設定

`.env` に必要な通知先ルートを設定し、使わないものは省略します。

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` が各チャンネルをその通知先ルートにマッピングします。`mail` には単一のアドレスまたはアドレスのリストを指定できます。通知先ルートが1つも設定されていない場合は何も送信されません。

設定後、すべてのルートへテストアラートを送信します。

```bash
php artisan shieldon:alert-test
```

このコマンドはキューを経由せず即座に送信を実行し、各ルートについてアラートが送信できたかどうか、失敗した場合はその理由（サービスからの応答「Telegram answered with HTTP 400: Bad Request: chat not found」や設定の不備など）を表示します。`shieldon:doctor` も送信は行わずにルートの設定を確認します。

## イベント

`notifications.events` には、アラートを送信するイベントを列挙します。

| イベント | 発生タイミング |
|---|---|
| `ban_escalated` | 一時的なBANが永久BANへ昇格したとき（[エスカレーション](how-it-works.md)）。 |
| `temporary_ban` | チャレンジを受けた訪問者が一時的にBANされたとき。トラフィックの多いサイトでは頻繁に発生します。 |
| `manual_ban` | 管理者がアドレスをBANしたとき。 |
| `honeypot_ban` | クライアントが[おとりURL](honeypot.md)をリクエストしてBANされたとき。 |
| `probe_ban` | クライアントが[スキャナーが試みるパス](scanner-probes.md)の探索を繰り返しBANされたとき。公開サイトでは頻繁に発生します。 |
| `stage_ban` | [独自のステージ](extending.md)が訪問者を拒否し、BANを要求したとき。 |
| `approval_requested` | APIキーによる書き込み操作が人間の承認待ちになったとき。[AIエージェントとMCP](mcp.md)を参照してください。 |

デフォルトは `ban_escalated` と `approval_requested` です。管理パネルのSettingsページからこのリストを変更できます。`approval_requested` はLaravel統合機能独自のイベントです（Coreには承認機能がありません）。サービスプロバイダーは、どの `SettingsSchema` がバインドされているかにかかわらずこれを選択肢に追加するため、Settingsページおよび `GET {panel}/api/settings` では他のイベントと並んで一覧表示されます。

## アラート送信の仕組み

- **キューによる非同期送信：** アラートはキュー投入型の通知として送信されるため、BANされたリクエストがメールサーバーやWebhookの応答を待つことはありません。キューワーカーが送信を実行し、配信に失敗するとジョブが失敗扱いとなり、ワーカーの `--tries` オプションに従ってリトライされます。`notifications.queue` でキュー接続とキュー名を指定でき、Webhookは `notifications.timeout`（5秒）応答を待ちます。
- **フラッド保護：** 1つのウィンドウ（デフォルトでは10分間、`SHIELDON_NOTIFY_THROTTLE_WINDOW` で秒数を指定。`null` または `0` にするとすべてのアラートを送信）につき、各種類の最初の1件のみ即座に送信されます。その後の同じ種類のBANはカウントされ、ウィンドウが終了すると「Shop: 37 more temporary bans during this period」のように件数をまとめたサマリーが1件送信されます。このサマリーは遅延ジョブ、または同種の次のBANのいずれか早い方によって送信されます。`sync` キュー接続では遅延ジョブが機能しないため、サマリーは同種の次のBANを待ち、`lookback`（デフォルトでは6ウィンドウ分＝1時間）以内に次のBANが発生しなければ破棄されます。カウントはカウンター用のキャッシュストア（`shieldon.counters`）に保存されるため、同じストアを共有するすべてのワーカーとサーバーで制限が共有されます。ウィンドウは最初のBAN発生時刻ではなく時計の時刻（10:00、10:10、...）に従います。ウィンドウ幅を変更すると待機中のサマリーは破棄されます。ジョブの遅延上限が15分であるSQSでは、ウィンドウを15分以下に保ってください。`approval_requested` は毎回判断を待つ必要があるため、スロットル制御の対象外です。
- **シークレット情報の保護：** Webhook URLやボットトークンは `.env` に留まります。キューに投入される通知オブジェクトは設定へのポインターのみを保持するため、これらのシークレットが `jobs` テーブルや `failed_jobs` テーブルに保存されたり、エラー・ログ・コマンド出力に表示されたりすることはありません。
- **文面：** メッセージの言語は `shieldon.notifications.locale`、未設定の場合はアプリの現在のロケールが使われます（英語、繁体字中国語、簡体字中国語、日本語が同梱されており、`--tag=shieldon-lang` でパブリッシュして変更できます）。ミドルウェアが訪問者ごとにロケールを切り替える場合は `locale` を明示的に設定してください。すべてのチャンネルでプレーンテキスト形式になります。

## Telegram

@BotFather でボットを作成してグループまたはチャンネルに追加する（あるいはボットとのチャットを開始する）ことで利用できます。チャットIDには数値ID（グループやチャンネルの場合は `-100...`）または公開チャンネルの `@name` を指定してください。独自のBot APIサーバーを使用する場合は `SHIELDON_NOTIFY_TELEGRAM_API_BASE` を指定します。Telegram側ではメッセージによるメンション通知（ping）を無効にできないため、アプリ名に `@username` が含まれているとそのメンバーに通知が届きます。Discordでは誰にもメンション通知は飛びません。

## その他のチャンネル

`notifications.notification` に `Shieldon\Laravel\Notifications\FirewallAlert` のサブクラスを指定し、その中に独自チャンネル用の `to<Channel>()` メソッドを実装して `notifications.routes` にルートを追加します。Slack、Discord、Telegramに送信される内容を変更したい場合は `toAlert()` をオーバーライドしてください。

それ以外の用途については、すべてのBAN時にリスン可能なイベントがディスパッチされます。[Artisanコマンドとファサード](artisan.md)および [fail2ban](fail2ban.md) の例を参照してください。

## 関連項目

- [設定](configuration.md)。
- [複数サーバーでの運用](several-servers.md)：キューワーカーと共有カウンターストアについて。
