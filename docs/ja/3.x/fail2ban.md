# fail2banによるサーバー上でのブロック

[すべてのドキュメント](README.md)

Shieldonはサーバー自身のファイアウォール（iptables、nftables）を直接変更しません。このページでは、訪問者が直接アクセスする単一サーバー構成において、BANされたアドレスをPHPに到達する前に遮断する方法を紹介します。具体的には、Shieldonが永久BANをログに書き出し、[fail2ban](https://github.com/fail2ban/fail2ban) がそれを読み取ってブロックします。

## どのような場合に使うか

サーバーのファイアウォールを変更するにはroot権限が必要ですが、PHPにroot権限を絶対に与えるべきではありません。また、CDN・ロードバランサー・リバースプロキシの背後では、サーバーはプロキシのアドレスしか認識できないため、サーバー上でBANするとプロキシ自体（ひいてはすべての訪問者）をブロックしてしまいます。エッジの背後にある場合は、代わりに[エッジファイアウォール](edge-firewalls.md)を使用してください。

fail2banは独立してroot権限で動作し、ログファイルを読み取ります。永久BANごとに専用のログファイルへ1行ずつ書き出すようにします。一時的なBANを意図的に除外しているのは、一時的なBANはCAPTCHAを解くことで解除できるのに対し、接続レベルで遮断されるとCAPTCHAを解くこと自体が不可能になるためです。

## BANをログに書き出す

`config/logging.php` にチャンネルを追加します。

```php
'channels' => [
    // ...
    'fail2ban' => [
        'driver' => 'single',
        'path' => storage_path('logs/fail2ban.log'),
        'level' => 'notice',
    ],
],
```

サービスプロバイダーの `boot()` メソッドにリスナーを登録します。

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

Event::listen(function (IpBanned $event): void {
    if (DesiredBlocklist::pushes($event->rule)) {
        Log::channel('fail2ban')->notice('Shieldon ban '.$event->rule->ip);
    }
});

Event::listen(function (BanEscalated $event): void {
    Log::channel('fail2ban')->notice('Shieldon ban '.$event->visitor->ip);
});
```

`DesiredBlocklist::pushes()` は[エッジ同期](edge-firewalls.md)でも使われている判定メソッドです。手動BANおよび有効期限なしでステージが要求したBANを通過させ、一時的なBANや有効期限付きでステージが要求したBAN（[ハニーポット](honeypot.md)や[スキャナープローブ](scanner-probes.md)の1日間BANなど）を除外します。これらを除外しないと、1日ではなくfail2banの `bantime`（下の例では1週間）の間ブロックされ続けてしまいます。エスカレーションによる永久BANは `BanEscalated` イベントとして通知されます。

各BANによって、`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7` のような行が出力されます。

## fail2banを設定する

サーバー上に `/etc/fail2ban/filter.d/shieldon.conf` を作成します。

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

次に `/etc/fail2ban/jail.d/shieldon.local` を作成します。

```ini
[shieldon]
enabled     = true
filter      = shieldon
logpath     = /var/www/app/storage/logs/fail2ban.log
backend     = auto
logtimezone = UTC
maxretry    = 1
bantime     = 1w
port        = http,https
banaction   = nftables-multiport
ignoreip    = 127.0.0.1/8 ::1
```

- `logtimezone` はアプリケーションの `timezone`（変更していなければUTC）、つまりLaravelがログの時刻を書き出すタイムゾーンと一致させる必要があります。
- `backend = auto` はログファイルを読み取ります。デフォルトが `systemd` になっているディストリビューションでは、この指定がないとjailがログを認識しません。
- `maxretry = 1`：1行のログで1回のBANとなります。`bantime` はfail2ban側独自の設定です。Shieldon側で設定した有効期限は引き継がれず、Shieldon側でBANを解除してもfail2ban側のBANは解除されません。解除する際はfail2ban側でも解除してください：`sudo fail2ban-client set shieldon unbanip 203.0.113.7`。
- `ignoreip` には自分自身のIPアドレスや監視サーバーのIPアドレスを入れておいてください。
- フィルターの動作確認は `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` で、全体設定の確認は `sudo fail2ban-client --test` で行えます。

## 関連項目

- [エッジファイアウォール](edge-firewalls.md)：同じBANをCDNやクラウドWAFにプッシュする方法。
- [Artisanコマンドとファサード](artisan.md)：Shieldonがディスパッチするイベントについて。
