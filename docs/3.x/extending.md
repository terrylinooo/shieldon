# Extending

[All documentation](README.md)

Shieldon is built to be extended at a few well-known points. This page
covers writing a stage of your own and describing it for the panel,
asking for a ban from a stage, adding a CAPTCHA driver, adding settings
the panel can edit, and replacing the counter store or the alert
notification.

## Your own stage

Implement `Shieldon\Core\Inspection\Stage` and add the class to
`shieldon.stages`; it is resolved from the container, so its constructor
can ask for anything Laravel can build, and only when it is switched on.
Implement `Resettable` too if it counts per visitor, so a solved CAPTCHA
starts its count over. Give its verdicts `Reason::CustomRule` and say
which rule matched in the detail: the logs and the panel show both, and
the built-in reasons stay for the built-in stages.

It shows on the [Rule components](rule-components.md) page under its
class name, can be moved and switched off there, and is never judged by
the order check.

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

Return `null` to let the next stage decide. When no stage decides, the
pipeline's verdict is `Verdict::undecided()`, whose action is `Allow`:
test a verdict with `isAllowed()` or its `action`, never by comparing it
with `Verdict::allow()`.

### Describing your stage

To give it a name, a description, its options and what it decides,
implement `DescribedStage` instead: its static `describe()` is read
without building the stage, so a stage that is off costs nothing. The id
is what the saved order names (a lowercase letter, then lowercase
letters, digits, `_`, `.` and `-`, at most 64), so keep it once released;
the [order check](rule-components.md#the-order-check) judges the stage by
its kind, verdicts and cost.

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

`settings` lists the key prefixes of the settings that are its options
(add them with [your own `SettingsSchema`](#your-own-settings)): they
move from the Settings page to the stage's card.

### Asking for a ban

A stage can ask the firewall to ban the visitor, as the honeypot and the
scanner probes do: return
`Verdict::deny($reason, ban: BanRequest::for(3600))` (or
`BanRequest::forGood()`), and describe it with `bans: true` so the order
check warns when it runs above a stage that lets visitors through.
`BanRequest::for(3600)->waitingFor(3, 600)` waits for the third such
request from the address within 600 seconds, counted in the counter
store. An internal address is never banned. The ban is
[alerted](alerts.md) as `stage_ban`; a ban for good is pushed to the
[edge firewalls](edge-firewalls.md). Outside Laravel, give the
`Firewall` a `RequestedBans`; see
[Without Laravel](without-laravel.md#honeypot).

## Your own CAPTCHA

Implement `Shieldon\Core\Captcha\CaptchaInterface`, register it and
select it with `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

A driver whose form needs styles also implements `HasStyles`; the
challenge layout pushes them into its `<style>` (see
[Configuration](configuration.md#pages-and-translations)).

## Your own settings

Bind a `SettingsSchema` with more keys to make your own options editable
in the panel:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Other stores and channels

- Bind your own `Shieldon\Core\Contracts\CounterStore` to keep counters
  elsewhere. The rule, log and settings repositories are bound the same
  way (`RuleRepository`, `LogRepository`, `SettingsRepository`), each
  only if not bound yet.
- Set `shieldon.notifications.notification` to a subclass of
  `Shieldon\Laravel\Notifications\FirewallAlert` to send alerts through
  any notification channel; see [Alerts](alerts.md#other-channels).

## See also

- [How it works](how-it-works.md): the pipeline your stage joins.
- [Without Laravel](without-laravel.md): building the pipeline yourself.
- [ARCHITECTURE.md](design/ARCHITECTURE.md): the design, for contributors.
