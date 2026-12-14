# 拡張

[すべてのドキュメント](README.md)

Shieldon はいくつかの明確な拡張ポイントを備えています。このページでは、独自ステージの作成とパネル向け説明の定義、ステージからのブロック要求、CAPTCHA ドライバーの追加、パネルで編集可能な設定の追加、およびカウンターストアやアラート通知の差し替えについて説明します。

## 独自のステージ

`Shieldon\Core\Inspection\Stage` を実装し、そのクラスを `shieldon.stages` に追加してください。ステージはコンテナから解決されるため、コンストラクターで Laravel が解決できる任意の依存を受け取ることができ、また有効になっている場合にのみ構築されます。訪問者ごとにカウントを行う場合は `Resettable` も実装し、CAPTCHA を通過したときにカウントがリセットされるようにしてください。判定結果には `Reason::CustomRule` を指定し、詳細文にどのルールに一致したかを記載します。ログとパネルには両方が表示され、組み込みの理由は組み込みステージ用として保たれます。

ステージはクラス名で[ルールコンポーネント](rule-components.md)ページに表示され、そこで順序の移動やオン・オフの切り替えを行えます。なお、順序チェックの対象にはなりません。

```php
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockWpLoginProbes implements Stage
{
    public function inspect(Visitor $visitor): ?Verdict
    {
        return str_starts_with($visitor->path, '/wp-login.php')
            ? Verdict::deny(Reason::CustomRule, 'probe for WordPress')
            : null;
    }
}
```

次のステージに判断を委ねる場合は `null` を返します。どのステージも判定を下さなかった場合、パイプラインの結果は `Verdict::undecided()`（アクションは `Allow`）になります。判定のチェックには必ず `isAllowed()` または `action` を使い、`Verdict::allow()` との比較は決して行わないでください。

### ステージの説明を定義する

名前、説明、オプション、判定内容を定義するには、代わりに `DescribedStage` を実装します。静的メソッド `describe()` はステージをインスタンス化せずに読み取られるため、オフになっているステージのコストはかかりません。`id` は保存された順序で参照される識別子（先頭が英小文字、続けて英小文字・数字・`_`・`.`・`-`、最大 64 文字）なので、公開後は変更しないでください。[順序チェック](rule-components.md)はこの種別、判定、コストをもとにステージを評価します。

```php
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockCountries implements DescribedStage
{
    public function __construct(private GeoIp $geo) {}

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'app.countries',
            name: 'Countries',
            description: 'Denies requests from the blocked countries. One GeoIP lookup in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['app.countries.'],
            translations: ['zh_TW' => ['name' => '國家']],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $country = $this->geo->country($visitor->ip);

        return in_array($country, $this->geo->blocked(), true)
            ? Verdict::deny(Reason::CustomRule, 'country '.$country)
            : null;
    }
}
```

`settings` にはそのステージのオプションとなる設定キーのプレフィックスを指定します（[独自の `SettingsSchema`](#独自の設定)で追加します）。これにより、該当項目が設定ページからそのステージのカードへ移動します。

### ブロックを要求する

ハニーポットやスキャナープローブと同様に、ステージからファイアウォールへ訪問者のブロックを要求できます。`Verdict::deny($reason, ban: BanRequest::for(3600))`（または `BanRequest::forGood()`）を返し、訪問者を通過させるステージより上に配置されたときに順序チェックが警告を出せるよう、`bans: true` を指定して説明を定義してください。`BanRequest::for(3600)->waitingFor(3, 600)` とすると、600 秒以内にそのアドレスから 3 回目の該当リクエストがあった時点でブロックします（回数はカウンターストアで集計されます）。内部アドレスは決してブロックされません。このブロックは `stage_ban` として[アラート通知](alerts.md)され、無期限のブロックは[エッジファイアウォール](edge-firewalls.md)へ反映されます。Laravel 以外で使う場合は、`Firewall` に `RequestedBans` を渡してください。[Laravel を使わない場合](without-laravel.md)を参照してください。

## 独自の CAPTCHA

`Shieldon\Core\Captcha\CaptchaInterface` を実装して登録し、`shieldon.captcha.driver` で選択します。

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

フォームにスタイルが必要なドライバーは `HasStyles` も実装します。チャレンジ用レイアウトがそのスタイルを `<style>` タグ内に出力します（[設定](configuration.md)を参照）。

## 独自の設定

キーを追加した `SettingsSchema` をバインドすると、独自のオプションをパネル上で編集できるようになります。

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## その他のストアと通知チャンネル

- カウンターを別の場所に保存したい場合は、独自の `Shieldon\Core\Contracts\CounterStore` をバインドしてください。ルール、ログ、設定の各リポジトリ（`RuleRepository`、`LogRepository`、`SettingsRepository`）も同様に、まだバインドされていない場合にのみ既定の実装がバインドされる仕組みになっています。
- 任意の通知チャンネルからアラートを送信したい場合は、`shieldon.notifications.notification` に `Shieldon\Laravel\Notifications\FirewallAlert` のサブクラスを指定してください。[アラート](alerts.md)を参照してください。

## 関連項目

- [仕組み](how-it-works.md)：ステージが組み込まれるパイプラインの仕組み。
- [Laravel を使わない場合](without-laravel.md)：パイプラインを自前で構築する方法。
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md)：コントリビューター向けの設計解説。
