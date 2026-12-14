# 扩展

[全部文档](README.md)

Shieldon 在几个关键节点上留出了清晰的扩展点。本页介绍如何编写自己的检查阶段并在面板中描述它、如何在阶段中请求封禁、添加自定义验证码驱动、添加可在面板中编辑的设置，以及替换计数器存储或告警通知类。

## 自定义阶段

实现 `Shieldon\Core\Inspection\Stage` 接口并将该类添加到 `shieldon.stages` 中；它会从服务容器中解析，因此其构造函数可以请求 Laravel 能够构建的任何依赖，并且只在该阶段开启时才会实例化。如果该阶段会按访客进行计数，请同时实现 `Resettable` 接口，以便访客通过验证码后重置计数。请为其裁决指定 `Reason::CustomRule` 并在 detail 中说明匹配到了哪条规则：日志和面板会同时显示这两项信息，而内置原因仅保留给内置阶段使用。

该阶段会以其类名显示在[规则组件](rule-components.md)页面上，可以在页面中调整顺序和开关状态，并且绝不会被顺序检查拦截。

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

返回 `null` 表示交给下一个阶段继续判断。当所有阶段都没有作出裁决时，检查流程的最终裁决为 `Verdict::undecided()`，其动作为 `Allow`：请使用 `isAllowed()` 或检查其 `action` 来判断裁决结果，切勿直接拿它与 `Verdict::allow()` 做相等比较。

### 描述你的阶段

如果希望为阶段指定名称、描述、选项以及它会作出的裁决类型，请改为实现 `DescribedStage`：它的静态方法 `describe()` 可以在不实例化该阶段的情况下被读取，因此关闭状态的阶段不会带来任何构建开销。其 ID 会被保存在已排序的检查流程中（需以小写字母开头，后接小写字母、数字、`_`、`.` 或 `-`，最多 64 个字符），因此一旦发布请保持稳定；[顺序检查](rule-components.md)会根据阶段的类别、裁决类型和开销来评估其位置。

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

`settings` 列出属于该阶段选项的配置键前缀（通过[自定义 `SettingsSchema`](#自定义设置)添加）：这些选项会自动从“设置”页面移至该阶段的卡片中。

### 请求封禁

阶段可以像蜜罐和扫描探测那样请求防火墙封禁访客：只需返回 `Verdict::deny($reason, ban: BanRequest::for(3600))`（或 `BanRequest::forGood()`），并在阶段描述中设置 `bans: true`，这样当它被排在可能放行访客的阶段之上时，顺序检查就会发出警告。`BanRequest::for(3600)->waitingFor(3, 600)` 会在计数器存储中累计，直到该地址在 600 秒内发出第三次此类请求才触发封禁。内部地址绝不会被封禁。此类封禁会以 `stage_ban` 类型发送[告警](alerts.md)；永久封禁则会推送至[边缘防火墙](edge-firewalls.md)。在 Laravel 之外使用时，需要为 `Firewall` 传入 `RequestedBans`；请参阅[在 Laravel 之外使用](without-laravel.md)。

## 自定义验证码

实现 `Shieldon\Core\Captcha\CaptchaInterface` 接口，将其注册后通过 `shieldon.captcha.driver` 选用即可：

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

如果该验证码驱动的表单需要自带样式，请同时实现 `HasStyles` 接口；验证页面布局会将其样式注入到 `<style>` 标签中（请参阅[配置](configuration.md)）。

## 自定义设置

绑定一个包含额外配置键的 `SettingsSchema`，即可让你自己的选项在管理面板中可编辑：

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## 其他存储与渠道

- 绑定你自己的 `Shieldon\Core\Contracts\CounterStore` 即可将计数器存放在其他存储中。规则、日志和设置仓储也以相同方式绑定（`RuleRepository`、`LogRepository`、`SettingsRepository`），均为仅在尚未绑定时使用默认实现。
- 将 `shieldon.notifications.notification` 设为 `Shieldon\Laravel\Notifications\FirewallAlert` 的子类，即可通过任意通知渠道发送告警；请参阅[告警](alerts.md)。

## 另请参阅

- [工作原理](how-it-works.md)：你的自定义阶段所加入的检查流程。
- [在 Laravel 之外使用](without-laravel.md)：手动组装检查流程。
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md)：供贡献者参考的架构设计。
