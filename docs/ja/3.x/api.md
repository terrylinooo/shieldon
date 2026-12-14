# REST API

[すべてのドキュメント](README.md)

`{panel.path}/api/v1`（`/shieldon/api/v1`）配下の REST API を使うと、スクリプトやエージェントからパネルと同じデータの参照や変更を行えます。このページでは、キーの作成、API の呼び出し方、ページ分割とエラー、制限、OpenAPI ドキュメント、およびパネル内の API ドキュメントについて説明します。AI エージェントは同じキーを [MCP サーバー](mcp.md)経由でも利用できます。

## 対象範囲

この API では、ダッシュボード、ルール、ログ、エッジファイアウォール（状態、同期、接続テスト、ブロックリスト）、現在有効な設定（読み取り専用）、監査ログ、および[システムページ](admin-panel.md)のレポート（`GET /system`、読み取り専用、ネットワークチェックなし）の読み取りや変更を行えます。認証にはセッションではなく API キーのみを使うため、Cookie や CSRF トークンは不要です。

アカウント、API キー、設定、エッジ認証情報の変更はパネル上でのみ行えます。パネル上では、設定変更に `settings:update` が必要であり、アカウント管理、キー作成、エッジ認証情報の変更、保護を緩めるパイプラインの変更ではパスワード（またはコード）の再入力も求められます（[sudo モード](panel-accounts.md)）。パイプラインおよびルールコンポーネントはまだ API に対応していません。

API をオフにするには `SHIELDON_API_ENABLED=false`（`shieldon.api.enabled`）を設定してください。ルートをキャッシュしている場合は `php artisan route:cache` を再実行してください。`shieldon.api.middleware` はキーの検証前に実行されます。キーはパネル独自のアカウントに属するため、gate モードでは API と API キーページは提供されません。

## キー

![API キーページ：AI エージェントを接続またはキーを作成するボタン、アカウント・スコープ・制限・有効期限・最終使用を表示するキー一覧テーブル、MCP サーバーエンドポイントのカード。](../../images/panel-api-keys.png)

キーはパネルの API キーページ（`api_keys:create`、15 分経過後はパスワード再確認が必要）から作成します。名前、有効期限（特に選ばない限り `shieldon.api.key_days` の 90 日、最大 `shieldon.api.max_key_days` の 365 日、無期限を作れるのはオーナーのみ）、必要に応じて利用元として許可するアドレスまたは CIDR 範囲、キー個別の 1 分あたりのレート制限（最大 `shieldon.api.max_rate_limit` の 1,000）を指定し、スコープにチェックを入れます。自分が保持している権限のみチェックでき、初期状態では閲覧系のみが選択されているため、追加しない限り読み取り専用になります。エージェント向けに作るキーでは、書き込みに人の承認を必要とすることもできます。[AI エージェントと MCP](mcp.md)を参照してください。

作成直後のキーはコピーボタン付きで一度だけ表示されます。形式は `shd_` に続いてキーの ID、その後にシークレットです。Shieldon はシークレットの SHA-256 ハッシュしか保存しないため、紛失したキーを後から読み出すことはできません。新しく作り直し、古いキーは無効化してください。`shd_` プレフィックスにより、漏洩したキーをシークレットスキャナーで検出できます（`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`）。

キーはそのアカウント以上の権限を持つことはできません。リクエストごとにアカウントの権限が参照されるため、アカウントが権限を失った時点でキーもそのスコープを失います。無期限のキーは、アカウントがオーナーでなくなると動作を停止します。アカウントを削除すると、そのアカウントのキーも同時に無効化されます。ページには各キーのアカウント、スコープ（アカウントが権限を失った場合は残っているスコープ）、有効期限、最終使用（日時とアドレス）が表示され、無効化（`api_keys:delete`）すると即座に停止します。

キーの作成・無効化、およびキーを使って行ったすべての変更は、そのキー名とアカウント名で[監査ログ](admin-panel.md)に記録されます。拒否されたキー（シークレット誤り、期限切れ、許可されていないアドレスからの利用、オーナーでなくなったアカウントの無期限キー）も同様に記録されます。

## API の呼び出し

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## ページ分割とエラー

一覧系エンドポイントは `page` と `per_page`（最大 100）を受け取り、`{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}` を返します。エラーは原因に関わらず共通の形式で返されます。

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | ステータス | 条件 |
|---|---|---|
| `unauthenticated` | 401 | キーがない、またはキーが拒否された。 |
| `forbidden` | 403 | レスポンス内の `permission` で示された権限がキーにない。 |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | そのパスが受け付けるメソッドを示す `Allow` ヘッダーが付く。 |
| `conflict` | 409 | そのアドレスにはすでにルールがある。 |
| `invalid` | 422 | `fields` が付く。 |
| `throttled` | 429 | `retry_after` が付く。 |
| `server_error` | 500 | 例外の内容は表示されない。 |

## 制限

- 各キーは個別に設定されていない限り、1 分あたり `shieldon.api.rate_limit`（60）リクエストまで送信できます。レスポンスには `X-RateLimit-Limit` と `X-RateLimit-Remaining` ヘッダーが付きます。
- 1 分間に 20 回拒否されたキーを送ったアドレスは、その分の残りの間アクセスを拒否されます。
- キーによるブロックには MCP サーバーと同じ[ハードリミット](mcp.md)が適用されます。対象外アドレスへのブロックは `invalid` と理由を示す `refusal`（`reserved`、`never_block`、`allowed`、`trusted_bot`、`unchecked`）で拒否され、キーの 1 時間あたりのブロック上限（個別設定がなければ `shieldon.api.bans_per_hour`、既定 20）を超えると `refusal: "limit"` 付きの `throttled` で拒否されます。
- 書き込みに人の承認が必要なキーは、REST API では読み取りのみ可能です。そのキーが権限を持つ書き込み操作は `approval_required: true` 付きの `forbidden` になります（MCP サーバー経由で実行するか、承認不要のキーを使用してください）。

## OpenAPI ドキュメント

OpenAPI 3.1 ドキュメントは `/shieldon/api/v1/openapi.json`（キーが必要）で配信されており、[openapi.json](../../3.x/openapi.json) にも保存されています。各操作には必要な権限が `x-shieldon-permission` で記載されています。

## パネル内での閲覧

![API ドキュメントページ：このインストールのベース URL、OpenAPI ダウンロードボタン、認証ヘッダー、ページ分割パラメーターを表示する REST API タブ。](../../images/panel-api-docs.png)

パネル右上にある **API ドキュメント** リンク（`api_keys:view` を持つアカウント向け）から、同じドキュメントをパネル内で閲覧できます。**REST API** タブには、このインストールのベース URL、API が有効かどうか、認証方法、エラー形式とページ分割、タグ別の全エンドポイント（必要なスコープ、パラメーター、リクエスト本文、レスポンス、キー部分を `shd_YOUR_KEY` とした curl 例）が表示され、**openapi.json をダウンロード** ボタンも用意されています。この画面から実際のリクエストが送信されることはありません。ページ表示はパネルの言語に従いますが、ダウンロードされるドキュメントは英語のままです。パネルはセッション認証で `GET {panel.path}/api/docs/openapi.json` を読み込みますが、これは API 配信分およびリポジトリ保存分と同じ `OpenApi::document()` によって生成され、サーバー URL にはこのインストールの URL が入ります。**MCP** タブについては[AI エージェントと MCP](mcp.md)を参照してください。

## 関連項目

- [AI エージェントと MCP](mcp.md)：同じキーを AI エージェントで使う方法。
- [パネルアカウント](panel-accounts.md)：キーのスコープ元となる権限。
