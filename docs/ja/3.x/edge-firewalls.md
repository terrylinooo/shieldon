# エッジファイアウォール

[すべてのドキュメント](README.md)

ShieldonはどのクライアントをBANするかを判定し、エッジファイアウォール（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）はそれらのクライアントがサーバーに到達する前に遮断できます。このページでは、プッシュされるルールと決してプッシュされないルール、Laravelおよび管理パネルのEdge firewallsページでの設定方法、各プロバイダーの設定と制限、そしてエッジ背後での実クライアントIPアドレスの読み取り方について説明します。Laravel以外の環境については[Laravelなしでの利用](without-laravel.md)を、同期処理の設計については [EDGE.md](../../3.x/design/EDGE.md) を参照してください。

- [プッシュされる内容](#プッシュされる内容)
- [プッシュされない内容](#プッシュされない内容)
- [同期の仕組み](#同期の仕組み)
- [セットアップ](#セットアップ)
- [エッジファイアウォールページ](#エッジファイアウォールページ)
- [プロバイダー](#プロバイダー)
- [エッジ背後の実クライアントIP](#エッジ背後の実クライアントip)

## プッシュされる内容

- **永久BANと手動BAN**：すべての手動BAN（有効期限の有無を問わない）、永久BANへ昇格した一時的BAN、およびステージが要求した無期限のBAN（[ハニーポット](honeypot.md)や[スキャナープローブ](scanner-probes.md)によるもの）。有効期限付きのステージBANはプッシュされません。エッジのリストが頻繁に書き換わってしまい、手動BANが上限を超えて押し出されるのを防ぐためです。
- **一時的なBANはアプリケーション側に留まります。** ファイアウォールは一時的BANの訪問者にチャレンジを提示し、CAPTCHAを解くことでBANが解除されます。エッジ側で接続を遮断されたクライアントはCAPTCHAを解くことができません。
- **手動BANを優先し、次に新しいものから順に対象とし、上限件数までプッシュします**（`SHIELDON_EDGE_MAX_ENTRIES`、デフォルト1,000）。これにより、自動BANが手動BANの枠を奪うことはありません。上限を超えた古いBANはアプリケーションのファイアウォール側に残り、引き続き拒否されます。上限値はプロバイダーの制限内に収めてください（各[プロバイダー](#プロバイダー)を参照）。

## プッシュされない内容

以下のいずれかとIPアドレスが重複するエントリは、決してプッシュされません。

- 特殊用途のアドレス範囲：プライベート、ループバック、リンクローカル、CGNAT、ドキュメント用、ベンチマーク用、マルチキャスト、および予約済みアドレス空間。
- `shieldon.edge.never_block`：サーバー自身のアドレス、ロードバランサー、オフィスなど、あなたが指定したアドレスや範囲。
- 有効になっているIP許可リスト（管理パネルの設定および設定ファイル）。
- `TrustedBotRule` によって検証されたクローラー（`edge.skip_trusted_bots`、デフォルトでオン）。

## 同期の仕組み

各同期の実行では、プロバイダーの現在のリストを読み取り、そこにあるべきBANのリストと比較して差分を適用します。そのため、解除されたBANや期限切れのBANはリストから削除され、過去の失敗、プロバイダー側の障害、あるいは手動編集によるズレも次回の実行で正しく修正されます。Shieldonは自身が登録したもの以外をすべて削除するため、**Shieldon専用のリストを1つ用意し**、それを1つのWAFルールでブロックするようにしてください。同期処理はリクエスト経路上では一切動作しないため、プロバイダーがダウンしていてもリクエスト処理が遅くなることはありません。クラウド事業者のSDKも不要です。

## セットアップ

管理パネルの[エッジファイアウォールページ](#エッジファイアウォールページ)からプロバイダーを設定する（プロバイダーをオンにし、各項目を入力して「Test connection」と「Sync now」を実行する）か、`.env` にプロバイダー名と認証情報を指定します。

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

他のプロバイダーの環境変数キーも同じ規則（`SHIELDON_EDGE_AWS_*`、`SHIELDON_EDGE_GOOGLE_*`、`SHIELDON_EDGE_AZURE_*`）に従い、[プロバイダー](#プロバイダー)の各項目と1対1で対応します。たとえば `shieldon.edge.providers.aws.region` は `SHIELDON_EDGE_AWS_REGION` です。すべてのキーは `config/shieldon.php` に記載されています。プロバイダーを構築できない場合は問題のある設定キー（例：`shieldon.edge.providers.cloudflare.list_id`）が報告され、他のプロバイダーの同期は継続されます。`never_block` にはIPアドレスとCIDR範囲を指定できます。

設定を確認し、同期によって何が変更されるかをドライランで確認します。

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` は何も変更することなく認証情報と権限が正しいことを検証します。また `doctor` は、指定された各プロバイダーが構築可能か、除外設定、上限数、ドライラン設定、キュー、および最終実行結果もチェックします。

次に、すべてのサーバー全体で1回だけ動くように同期をスケジュール登録します。

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()` には全サーバーで共有するデフォルトキャッシュストアが必要です。[複数サーバーでの運用](several-servers.md)を参照してください。

### 同期コマンドとキュー投入による同期

- `php artisan shieldon:edge-sync [--dry-run]` は設定されたすべてのプロバイダーと同期を取り、プロバイダーごとに1行の結果（`+added -removed`、保持中、除外済み、上限超過。`-v` を付けると変更詳細を一覧表示）を出力し、いずれか1つでも失敗した場合は終了コード1で終了します。
- `edge.sync_on_change`（デフォルトでオン）が有効な場合、永久BAN、永久BANの解除、許可リストへの追加、設定内の許可リスト変更（`rules.ip.allow`）、エスカレーション、またはルールを削除したprune処理が発生すると、`edge.delay` 秒後（10秒後）に同期ジョブがキューに投入されます。短時間にBANが集中しても投入されるジョブは1つだけです。このジョブはリトライされませんが、定期スケジュールによって最終的に収束します。キューが停止している場合は例外ハンドラーに報告され、BAN処理を行ったリクエスト自体は失敗しません。キューワーカーを起動しておいてください。`sync` キュー接続では、BANを行ったリクエストがプロバイダーの応答を待つことになります。
- コマンドとジョブは1つのキャッシュロック（`edge.lock_store`、有効期限30分）を取得するため、同時に実行されることはありません（複数サーバー構成では、`lock_store` に `redis`、`memcached`、`database`、`dynamodb` のいずれかの共有ストアを指定した場合のみ有効です。`file` や `array` の場合は `shieldon:doctor` が警告します）。ロックが取得中の場合、コマンドは実行をスキップし（終了コード0）、ジョブは30秒後に新しいジョブを再投入します（その間に新たなBANがすでにジョブを投入している場合を除く）。
- `edge.dry_run` を有効にすると、`--dry-run` と同様にすべての実行で変更内容の報告のみを行います。
- プロバイダーへのHTTP呼び出しはLaravelのHTTPクライアント経由で行われるため（テスト時に `Http::fake()` が機能します）、リダイレクトを追跡せず、`edge.timeout` 秒（10秒）以内に完了します。
- 各実行結果は記録されます（`shieldon_edge_syncs`、`shieldon_edge_entries`。ドライラン時は記録されません）。管理パネルのダッシュボードには各プロバイダーの最終実行結果が表示され、Rulesページの各永久BANにはエッジに反映済み、一部反映、次回同期待ち、あるいは対象外とその理由（除外条件、またはAWSでIPv6セット未設定の場合のIPv6 BANなど、プロバイダーが保持できない形式であること）が表示されます。`GET {panel.path}/api/edge` でも同じ情報が返されます。

## エッジファイアウォールページ

![Edge firewallsページ：Overviewタブと各プロバイダータブ、CloudflareとAWSが同期済みであることを示し保持中のアドレスへのリンクを備えたSync statusテーブル、およびEdge network rangesテーブル。](../../images/panel-edge.png)

管理パネルの **Edge firewalls** ページ（閲覧には `edge:view`、保存には `settings:update` 権限が必要）からは、デプロイなしで同じ設定キーを変更できます。変更できる項目は各プロバイダーの有効スイッチ（`edge.drivers`）、`dry_run`、`sync_on_change`、`skip_trusted_bots`、`max_entries`、`never_block`、および各プロバイダーのすべてのフィールド（`edge.providers.<provider>.<field>`）です。`delay`、`timeout`、`lock_store`、`queue` は設定ファイルからのみ読み取られます。挙動のルールはSettingsページと同じです。

- パネルで保存した値は次回の同期からデプロイ不要で `config/shieldon.php` および `.env` の値を上書きし、「Use config value」を選択すると上書きが解除されて元の設定値が復活します。各フィールドには現在の値の出典が表示されます。`sync_on_change` が有効な場合、設定変更自体が同期をキューに投入します。
- 必須フィールドの欠落や形式不正によりプロバイダーを構築できない場合、そのプロバイダーをオンにすることは拒否され、該当フィールドの横にエラーメッセージが表示されます。
- 認証情報（`cloudflare.api_token`、`aws.secret_access_key`、`aws.session_token`、`google.credentials`、`azure.client_secret`）は書き込み専用です。`APP_KEY` で暗号化された状態で保存され、ブラウザーへ返送されたり、ログやエラーメッセージに出力されたりすることは一切ありません。設定済みかどうかや出典の確認には `edge_credentials:view` 権限が、変更には `edge_credentials:update` 権限と直近の[パスワード確認](panel-accounts.md)が必要です。画面上では「Enter or Replace」（入力または置換）、「Clear」（`.env` に値があっても空にする）、「Use config value」（設定ファイルの値を使う）を選択できます。GoogleのキーはJSONデータそのものを指定する必要があります（貼り付けまたはファイルから読み込み）。キーファイルへのパス指定は `config/shieldon.php` からのみ読み取られ、パネル操作によってサーバー上のローカルファイルを読み取らせることはできません。
- `APP_KEY` をローテーションした後、古いキーが `APP_PREVIOUS_KEYS` に記載されていない場合、保存済みの認証情報を復号できなくなります。該当プロバイダーには「stored encrypted with another key」と報告され、`shieldon:doctor` が再入力の必要な設定項目名を表示します。
- **Test connection**（`edge:test` 権限、1分間に10回まで）は、プロバイダーがオンになっているかどうかにかかわらず保存された設定からプロバイダーを構築し、現在のリストを読み取ります（保持中のエントリ数、またはプロバイダーからの安全なメッセージを表示します）。**Sync now**（`edge:sync` 権限、1分間に6回まで）はBAN時と同様に即座に同期をキューへ投入するため、`dry_run` やロックが適用されます。`sync` キュー接続の場合は、画面に応答が返る前に同期が実行されます。
- 信頼済みプロキシのプリセット（`shieldon.trusted_proxies.preset`）は読み取り専用で表示されます。これはプロセスごとに一度読み込まれる値であり、誤ったエッジを指定するとすべての訪問者のIPアドレスがエッジ自身のアドレスになってしまうためです。

このページで行われたすべての変更は[監査ログ](admin-panel.md)に記録されます。

### 各プロバイダーが保持する内容

![Cloudflareがブロックしているアドレス一覧：リストに反映されている同期時刻、アドレスをBANしてプッシュするフォーム、次回同期で削除予定のマークとRulesページへのリンクが付いた保持中エントリ、および同期待ち・対象外BANのタブ。](../../images/panel-edge-blocklist.png)

Sync statusの「View addresses」をクリックすると、有効になっている各プロバイダーについて最後の同期後に保持していたエントリが一覧表示されます。これはプロバイダーへ直接問い合わせるのではなく記録された同期データから読み取られ、サーバー側で検索とページネーションが行われるため、数万件のエントリを保持するプロバイダーであっても一度に全件送信されることはありません。エントリはアドレスの文字列表現の順序で並びます（順序が固定されるためページングが安定しますが、IPv4とIPv6が混在します）。検索はアドレスの部分一致で行われ、完全なアドレスが入力された場合はまず正規化表現に変換されます（`2001:0DB8::1` で検索すると `2001:db8::1/128` が見つかります）。画面には3つのタブがあります。

- **Held**：ページに表示されている同期時刻の時点でプロバイダーが保持していたエントリです。対応する永久BANの情報（理由、開始日時、Rulesページへのリンク）と、次回の同期での扱い（維持、または「Removed at next sync」とその理由：永久BANの解除、`never_block` などの除外対象、または上限超過）が表示されます。
- **Waiting**：まだプロバイダーに保持されていない永久BANです。
- **Kept off**：次回の同期で除外される永久BANと、その除外理由です。

何をプッシュするかの唯一の情報源は常にShieldon側の永久BANであるため、この画面での変更は永久BANへの変更として扱われます。

- **Add address**（`edge:create` 権限）：Rulesページと同様にアドレスを無期限でBANします。ルールは単一のIPアドレスのみを保持するため、範囲指定は拒否されます（範囲をエッジから除外したい場合は `never_block` を使用してください）。すでにルールが存在するアドレスは409応答となり、Rulesページ側で変更するよう促されます。
- **Remove**（`edge:delete` 権限）：1件または最大100件の選択項目に対して、まず処理方法を確認します。BANそのものを解除する（Rulesページと同様にフィルターのカウントもリセットされます）か、サイト側でのBANは維持したままそのアドレスを `never_block` に追加するかを選べます。`never_block` に追加した場合、設定ファイルの内容を含む有効リスト全体がランタイム設定に保存されるため、その後 `config/shieldon.php` の `never_block` を変更しても「Use config value」を実行するまで反映されません。確認ダイアログにもその旨が表示されます。

どちらの操作もデータベースに保存され、通常のイベント（`IpBanned`、`IpUnbanned`、`SettingsUpdated`）が発行され、監査ログに記録されます。また `sync_on_change` がオンの場合は同期がキューに投入され、同期が完了するまでエントリは「Waiting」または「Removed at next sync」と表示されます。これらの変更操作は1分間に30回までに制限されています。

### エッジネットワーク範囲

**Edge network ranges** カードには、各[信頼済みプロキシプリセット](#エッジ背後の実クライアントip)が信頼しているIP範囲が、すべてのサーバーから読み取られる状態（データベース内のコピー、またはShieldon同梱の範囲）のまま表示されます。現在使用中のプリセットかどうか、出典（同梱データ、特定日付に更新、または特定日付に管理者が編集、および取得元URL）、IPv4とIPv6それぞれの範囲数、そして保存されたコピーが使用できない場合はその理由が確認できます。各エッジのリストは検索とページングが可能で、特定のアドレスが範囲内に含まれるかどうかのテストや、データベース上のコピーの編集も行えます。

- **Add ranges**（`edge:create` 権限）：プロバイダーのリストが許容するプレフィックス長の制限（`0.0.0.0/0` は不可、エッジが持つ範囲より広いものは不可）に加え、プライベート、ループバック、ドキュメント用、その他の特殊用途の範囲も拒否されます。エッジがそうしたアドレスから接続してくることはなく、それを信頼すると誰でもクライアントIPを偽装できてしまうためです。自前のロードバランサーは `shieldon.trusted_proxies.proxies` に記載してください。
- **Remove**（`edge:delete` 権限）：削除前に確認を求め、少なくとも1つの範囲を残す必要があります。
- **Refresh**（`edge:update` 権限、1分間に6回まで）：CloudflareまたはAWSの公開リストを取得します（Azureのファイルは毎週URLが変わるため `shieldon:edge-ranges azure --file` を使用してください。GoogleはJSON等のリストを公開していません）。
- **Reset**（`edge:update` 権限）：データベース上のコピーを削除し、同梱のIP範囲が再び使われるようにします。破損したコピーもパネルから消去できるよう、読み取れないコピーを含む何らかのコピーが保存されていれば常に表示されます。

編集内容は有効な範囲リストに対して行われ、編集日とともに全体が保存されます。Refreshを実行すると編集内容を含めてプロバイダーの最新リストで置き換えられ、画面上にもその旨が表示されます。すべての変更はデータベースと設定キャッシュストアに書き込まれるため、デプロイなしで1分以内に全サーバーへ反映されます。追加、削除、リセットの操作は1分間に30回までに制限されています。

## プロバイダー

プロバイダー名は `cloudflare`、`aws`、`google`（または `gcp`）、`azure` です。各セクションでは最小権限でのセットアップ方法、設定フィールド、および `max_entries` を収めるべき制限値を説明します。各ドライバーがプロバイダーのAPIとどのように通信するかは [EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider) を参照してください。

### Cloudflare

アカウントレベルの1つの **IP list** を用意し、クライアントを遮断したい各ゾーンの1つの **WAF custom rule** から参照します。

1. アカウント内にIPタイプのカスタムリストを作成します（Manage Account > Configurations > Lists）。例として `shieldon_bans` とします。Shieldonが登録したもの以外のエントリは同期時に削除されるため、他の用途には使用しないでください。
2. ゾーンにWAFカスタムルールを追加し、式を `ip.src in $shieldon_bans`、アクションを Block に設定します（[式でのリストの使用方法](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)）。
3. 対象アカウントに対する **Account Filter Lists Edit** 権限のみを持つAPIトークンを作成します（[itemsエンドポイントの権限](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)）。
4. `cloudflare_api_token`、`cloudflare_account_id`、`cloudflare_list_id`（`SHIELDON_EDGE_CLOUDFLARE_*`）を設定します。IDはそれぞれ32文字の16進数です。リストIDはダッシュボード上のリストのURL、または `GET /accounts/{account_id}/rules/lists` から確認できます。

制限（[カスタムリスト](https://developers.cloudflare.com/waf/tools/lists/custom-lists/)、[利用可能枠](https://developers.cloudflare.com/waf/tools/lists/#availability)、[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)）：

- IPリストにはIPv4のアドレスおよび `/8` 〜 `/32` の範囲、IPv6のアドレスおよび `/12` 〜 `/128` の範囲を指定できます。これより広い範囲は拒否されます。
- 全カスタムリスト合計のアイテム上限は、Free・Pro・Businessプランで10,000件、Enterpriseプランで500,000件です（Freeプランではカスタムリストは1つのみ）。`max_entries` は、契約プランの上限から他のリストが使用している件数を引いた値以下に設定してください。
- 12時間あたり、アイテム変更は最大1,000,000件、アイテムを変更するAPIリクエストは最大30,000回までです。バッチごとに1リクエストが消費されるため、バッチサイズは大きく保ってください。デフォルトの1000かつ5分間隔の実行であればどちらの上限にも近づきませんが、バッチサイズを1にするとリクエスト上限に達する恐れがあります。
- Cloudflareのドキュメントには1リクエストあたりの最大アイテム数が明記されていないため、バッチサイズ（デフォルト1000、最大10,000）はドライバー側で定めています。

### AWS WAF

`IPV4` 用と `IPV6` 用の2つの **IP sets**（1つのIP setは1つのアドレスバージョンのみを保持します）を用意し、Web ACLのBlockルール内のIP set参照ステートメントからそれぞれを参照します。1つのドライバーが両方を管理するため、どちらも設定していれば非対応として除外されるBANはありません。片方のセットしか指定しない場合、もう一方のバージョンのBANは `unsupported` として除外されます。

1. Web ACLと同じリージョンに空のIP setを作成します（CloudFrontの場合は `us-east-1` でスコープ `CLOUDFRONT`）。例：`shieldon-v4`（IPv4）および `shieldon-v6`（IPv6）。他の用途には使用しないでください。
2. Web ACLにルールを追加します。各セットに対する「IP set」一致条件でアクションを Block にします（またはORステートメントで両方をまとめた1つのルールにします）。
3. 以下のポリシーのみを付与した同期用IAMアイデンティティを作成します（2つのARNは各IP setのページで確認できます）。

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   `aws_scope` が `CLOUDFRONT` の場合、セットはグローバルになるためARNは `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...` となります（[AWS WAF V2のアクション、リソース、条件キー](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)）。
4. `aws_access_key_id`、`aws_secret_access_key`、`aws_region`、`aws_ipv4_set_name` と `aws_ipv4_set_id`、`aws_ipv6_set_name` と `aws_ipv6_set_id`、および `aws_scope`（デフォルトは `REGIONAL`、または `CLOUDFRONT`）（`SHIELDON_EDGE_AWS_*`）を設定します。一時的な認証情報を使う場合は `aws_session_token` も設定しますが、有効期限が切れるため同期を実行する仕組み側で更新する必要があります。

商用リージョンおよびGovCloud（`us-gov-*`）リージョンに対応しています（[AWS WAF エンドポイント](https://docs.aws.amazon.com/general/latest/gr/waf.html)）。中国（`cn-*`）および隔離リージョン（`*-iso*-*`）は `aws_region` の設定エラーとして拒否されます。アドレスはCIDR表記（`192.0.2.44/32`）で送信され、`/0` 以外のすべての範囲が受け付けられます。

制限（[AWS WAF クォータ](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)）：IP setあたりCIDR表記で10,000アドレスまで（固定上限であり、ドライバーはそれ以上の書き込みを拒否するため、`max_entries` は各バージョン10,000以内に収めてください）。アカウントおよびリージョンあたりデフォルトで100個のIP setまで。アカウントおよびリージョンあたりUpdateアクションは毎秒1回、Getアクションは毎秒5回までですが、バッチサイズ10,000（デフォルトかつ最大値）であれば制限内に十分収まります。

### Google Cloud Armor

Cloud Armorのセキュリティポリシールール1つに指定できるIP範囲は10個までのため（[割り当て](https://docs.cloud.google.com/armor/quotas)）、BANは1つの拒否ルールから参照されるNetwork Securityの **address groups**（アドレスグループ）へ送信します。1つのグループは作成時にIPv4またはIPv6のいずれかに固定され、容量も作成時に決まるため（[概要](https://docs.cloud.google.com/armor/docs/address-groups-overview)）、ドライバーはIPバージョンごとに2つのグループを管理します（片方を省略することもできます）。アドレスグループには **Cloud Armor Enterprise** が必要であり、グローバルバックエンドセキュリティポリシーでのみ動作します。ドライバーはサービスアカウントのキーで署名を行うため、PHPの `openssl` 拡張モジュールが必要です。

セットアップ（[アドレスグループの構成](https://docs.cloud.google.com/armor/docs/address-groups-using)）：

1. Network Security API（`networksecurity.googleapis.com`）を有効にします。
2. グループを作成します。例：

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. バックエンドセキュリティポリシーに拒否ルールを追加し、式を `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)` とします。
4. サービスアカウントとそのJSONキーを作成し、プロジェクト上で `networksecurity.addressGroups.get`、`networksecurity.addressGroups.update`、および `networksecurity.operations.get` のみを持つカスタムロールを付与します（[get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get)、[addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)、[removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems) のリファレンスに記載されている権限、およびそれらが開始するオペレーションの読み取り権限）。事前定義ロールの「Compute ネットワーク管理者」でも動作しますが、必要以上に広い権限が付与されます。
5. `google_credentials`（JSONキーそのもの、または同期処理のみが読み取れるキーファイルのパス）、`google_ipv4_group` および／または `google_ipv6_group`、必要に応じて `google_project_id`（デフォルトはキー内の `project_id`）と `google_location`（`global`）（`SHIELDON_EDGE_GOOGLE_*`）を設定します。

制限（[割り当て](https://docs.cloud.google.com/armor/quotas)）：グループには作成時に設定した容量（最大でIPv4は150,000範囲、IPv6は50,000範囲）まで保持できます。1回の呼び出しで変更できるのは最大でIPv4が50,000範囲、IPv6が20,000範囲のため、バッチサイズ（デフォルト1000）の上限は20,000です。プロジェクトスコープの全グループの容量はプロジェクト単位および組織単位のクォータにも計上され、IPv6範囲は3倍としてカウントされます。`max_entries` はグループの容量内に保ってください。容量を超えるとGoogle側が変更を拒否し、その結果が報告されます。

### Azure WAF

**Front Door** または **Application Gateway** のWAFポリシーにおける、`IPMatch` 条件を持つカスタムルールを使用します。ドライバーは `{prefix}1`、`{prefix}2`、...（デフォルトでは `ShieldonBans1`、...）という名前で、`azure_first_priority` から始まる連続した優先度（デフォルトでは90〜99）のルールを管理し、ポリシー内の他のすべてのルールや設定は読み取ったそのままの状態で維持します。1つのルールが保持できるのは最大600範囲のため、BAN件数に応じて必要な数のルール（最大 `azure_max_rules`、デフォルト10個）に分割されます。

1. Front DoorエンドポイントまたはApplication Gatewayに関連付けられたWAFポリシーを作成（または選択）します。優先度 `azure_first_priority` から `azure_first_priority + azure_max_rules - 1` までの範囲は空けておいてください。別のルールがその優先度を使用している間、同期は実行を拒否します。
2. Entra IDでアプリを登録してクライアントシークレットを作成し、対象ポリシーに対してのみ、そのサービスプリンシパルに以下の権限を持つカスタムロールを付与します。
   - Front Door：`Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` および `/write`
   - Application Gateway：`Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read` および `/write`
   （[ネットワーキングのアクセス許可](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)）
3. `azure_tenant_id`、`azure_client_id`、`azure_client_secret`、`azure_subscription_id`、`azure_resource_group`、`azure_policy_name`、`azure_policy_type`（デフォルトは `front_door`、または `application_gateway`）を設定し、必要に応じて `azure_rule_prefix`、`azure_first_priority`、`azure_max_rules`、`azure_values_per_rule`、`azure_match_variable`、`azure_ipv6`（後述）を設定します（`SHIELDON_EDGE_AZURE_*`。`.env` から読み取られる項目は `config/shieldon.php` に記載されています）。

ルールが比較するIPアドレスについて：

- Front Doorには、Front Doorに接続してきたアドレスである `SocketAddr` と、通常 `X-Forwarded-For` から取得されクライアントが書き換え可能な元のクライアントアドレスである `RemoteAddr` があります（[IP制限ルール](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)）。`SocketAddr` はTCPピアであり、Front Doorが `X-Azure-SocketIP` として渡し、`X-Forwarded-For` の最も右側のエントリにも追記します。一方、`RemoteAddr` は `X-Azure-ClientIP` に一致しますが、Microsoftのドキュメントには「ユーザーによって任意に上書きされる可能性がある」と記載されています（[Front Door HTTPヘッダー](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)）。ドライバーはデフォルトで、BANされたクライアントが改ざんできない `SocketAddr` を使用します。`azure_match_variable` はShieldonがクライアントIPを読み取るヘッダーと一致している必要があります。`SocketAddr` の場合は `X-Azure-SocketIP`（または `X-Forwarded-For` の最も右側のエントリ）を読み取るようにし、決して `X-Azure-ClientIP` は読まないでください。一致していないと、Shieldonはクライアントが書いたアドレスをBANし、エッジルールは別のアドレスを比較することになります（偽装された `X-Forwarded-For` によって他人のアドレスをブロックさせることすらできてしまいます）。`azure` 信頼済みプロキシプリセットは `X-Azure-SocketIP` を読み取ります。`RemoteAddr` は、Front Doorの手前に信頼できるプロキシが存在し、Shieldonがそのプロキシから転送されたアドレスを読み取る場合にのみ設定してください。
- Application Gatewayのルールは接続元アドレスである `RemoteAddr` を比較し、その `IPMatch` はIPv4のみを受け付けます（[カスタムルール](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview)）。そのためIPv6のBANは `unsupported` として除外されます。
- Front Doorのリファレンスには `IPMatch` がIPv6を受け付けるかどうか明記されていないため、`azure_ipv6` が設定されていない限りFront DoorでもIPv6のBANは除外されます。書き込みが拒否されるとIPv4のBANも同時に止まってしまうため、`azure_ipv6` を有効にする前にご利用のポリシーでテストしてください。

制限（[Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits)、[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)）：どちらも1ポリシーあたり独自のルールと合わせて最大100個のカスタムルールまで。1カスタムルール（Front Door Classic）または1一致条件（Front Door Standard/Premium）あたり600 IP範囲まで。Application Gatewayでは1一致条件あたり540 IP範囲（CRS 3.2またはDRSの場合は600）まで。`azure_values_per_rule` のデフォルトはFront Doorで600、Application Gatewayで540（最大600）であり、Application Gatewayの優先度は1〜100の範囲です。ドライバーは `azure_max_rules × azure_values_per_rule` 件（デフォルトで6,000件または5,400件）を超える書き込みを拒否するため、`max_entries` はその範囲内に収めてください。

## エッジ背後の実クライアントIP

エッジの背後では、サーバーへの接続元はエッジ自身になるため、対策をしていないとすべてのBANがエッジのアドレスに対して発動してしまいます。`SHIELDON_TRUSTED_PROXY_PRESET`（`shieldon.trusted_proxies.preset`）に使用するエッジを設定すると、接続がエッジの公開IP範囲（または `shieldon.trusted_proxies.proxies` に指定したプロキシ）から来た場合にのみ、`X-Forwarded-For` を右から辿りながらエッジ専用のヘッダーから実際のクライアントIPを読み取ります。エッジごとに送信するヘッダーが異なるため、プリセットは一度に1つのみ指定できます。

| プリセット | ヘッダー | 信頼される範囲 | 出典 |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | CloudflareのIP範囲 | [HTTPヘッダー](https://developers.cloudflare.com/fundamentals/reference/http-headers/)、[IPリストAPI](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFrontのオリジン向けサーバー（`CLOUDFRONT_ORIGIN_FACING`） | [カスタムオリジンの動作](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html)、[ip-ranges.jsonの構文](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google`（または `gcp`） | `X-Forwarded-For`（ロードバランサー自身のアドレスを除く） | `130.211.0.0/22`、`35.191.0.0/16`、`2600:2d00:1:1::/64` | [外部アプリケーションロードバランサー](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | `AzureFrontDoor.Backend` サービスタグ | [Front Doorヘッダー](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)、[オリジンセキュリティ](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security)、[サービスタグのダウンロード](https://www.microsoft.com/download/details.aspx?id=56519) |

- Googleのロードバランサーは `X-Forwarded-For` に `client, load-balancer` を追記するため、このプリセットはGoogleのIP範囲に該当するホップごとに1つ余分にエントリをスキップします（その場合にのみスキップします）。PHPの手前に独自のリバースプロキシを置いてもクライアントIPがずれることはありません。
- `X-Azure-SocketIP` はFront Doorの `SocketAddr` ルールが比較するアドレスであり、クライアントが書き換え可能な `X-Azure-ClientIP` が読み取られることはありません。
- AWS Application Load Balancer（ALB）には公開IP範囲がないため、そのサブネットを `proxies` に追加してください。CloudFrontとALBの背後に配置している場合は、プリセットによって両方が信頼されます。
- IP範囲データは公開日情報とともにShieldonに同梱されています。`php artisan shieldon:edge-ranges [preset]` を実行すると、CloudflareやAWSのリストを取得（Azureはダウンロードページの背後で公開されているため `--file` でサービスタグファイルを読み込み）してデータベース（`shieldon_files` テーブルの1行）に保存し、同梱データよりも優先して使用されるようになります。すべてのサーバーがその1つのコピーを参照するため、1台のサーバーで週に1回実行すれば十分です。リクエスト処理時は設定キャッシュストアからこのコピーを読み取り（キャッシュミス時のみテーブルを参照し、以降 `cache_ttl` ごとに更新）、リフレッシュ時には即座にキャッシュへ書き込まれます。長時間稼働するワーカーではメモリ上に1分間保持されます。リクエスト処理中に外部取得が行われることはありません。GoogleはIP範囲をドキュメント上の文章のみで公開しているため、Shieldonのリリースに合わせて更新されます。
- 使用中のIP範囲が90日以上古い場合や、保存されたコピーを読み取れない／使用できない場合、`shieldon:doctor` が警告を出します。管理パネルも同じコピーを表示し、編集することができます（[エッジネットワーク範囲](#エッジネットワーク範囲)）。その後にリフレッシュを実行すると、それらの編集内容は上書きされます。

ここでの設定が適用されるのはShieldon自身の `Visitor` のみです。Laravelの `TrustProxies` や `Request::ip()` は変更されないため、アプリケーションの他の部分についても同様に設定を行ってください（Cloudflareの場合はその範囲を信頼して `CF-Connecting-IP` を読み取るか、対応パッケージを使用します）。エッジとPHPの間にロードバランサーを挟む構成については、[複数サーバーでの運用](several-servers.md)を参照してください。

## 関連項目

- [fail2ban](fail2ban.md)：エッジを介さず直接アクセスされる単一サーバーでのブロック方法。
- [EDGE.md](../../3.x/design/EDGE.md)：コントリビューター向けの同期設計ドキュメント。
- [Artisanコマンド](artisan.md)：`shieldon:edge-sync`、`shieldon:edge-ranges`、`shieldon:doctor --edge`。
