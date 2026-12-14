# 확장하기

[전체 문서](README.md)

Shieldon은 몇 가지 명확한 확장 지점을 통해 기능을 확장할 수 있도록 설계되었습니다. 이 문서에서는 직접 만든 검사 단계를 작성하고 패널에 표시되도록 설명하는 방법, 단계에서 차단을 요청하는 방법, CAPTCHA 드라이버를 추가하는 방법, 패널에서 편집할 수 있는 설정을 추가하는 방법, 그리고 카운터 저장소나 알림 채널을 교체하는 방법을 설명합니다.

## 사용자 지정 단계

`Shieldon\Core\Inspection\Stage`를 구현하고 해당 클래스를 `shieldon.stages`에 추가하세요. 단계는 서비스 컨테이너에서 resolve되므로 생성자에서 Laravel이 생성할 수 있는 어떤 의존성도 주입받을 수 있으며, 단계가 켜져 있을 때만 인스턴스화됩니다. 방문자별로 횟수를 세는 단계라면 CAPTCHA를 통과했을 때 집계가 처음부터 다시 시작되도록 `Resettable`도 함께 구현하세요. 판정 사유에는 `Reason::CustomRule`을 사용하고 세부 정보에 어떤 규칙이 일치했는지 적으면 로그와 패널에 둘 다 표시되며, 내장 사유는 내장 단계 전용으로 유지됩니다.

사용자 지정 단계는 [규칙 구성 요소](rule-components.md) 페이지에 클래스 이름으로 표시되며, 거기서 순서를 옮기거나 끌 수 있고 순서 검사의 제약을 받지 않습니다.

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

다음 단계가 판단할 수 있도록 넘기려면 `null`을 반환하세요. 어떤 단계도 판정을 내리지 않으면 파이프라인의 최종 판정은 `Verdict::undecided()`가 되며 그 action은 `Allow`입니다. 따라서 판정을 확인할 때는 `Verdict::allow()`와 비교하지 말고 `isAllowed()`나 `action`을 확인하세요.

### 단계 설명하기

단계에 이름, 설명, 옵션, 내릴 수 있는 판정을 지정하려면 대신 `DescribedStage`를 구현하세요. 정적 메서드 `describe()`는 단계 객체를 생성하지 않고도 읽히므로, 꺼져 있는 단계는 비용이 전혀 들지 않습니다. `id`는 저장된 순서에서 해당 단계를 식별하는 이름(소문자로 시작하고 이후 소문자, 숫자, `_`, `.`, `-` 사용 가능, 최대 64자)이므로 한 번 배포한 뒤에는 바꾸지 않는 것이 좋습니다. [순서 검사](rule-components.md)는 단계의 종류(kind), 판정(verdicts), 비용(cost)을 기준으로 해당 단계를 평가합니다.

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

`settings`에는 이 단계의 옵션에 해당하는 설정 키 접두사 목록을 지정합니다([사용자 지정 설정](#사용자-지정-설정)으로 추가). 그러면 해당 옵션이 설정 페이지에서 이 단계의 카드로 이동합니다.

### 차단 요청하기

허니팟이나 스캐너 탐색 단계처럼 사용자 지정 단계에서도 방화벽에 방문자 차단을 요청할 수 있습니다. `Verdict::deny($reason, ban: BanRequest::for(3600))`(또는 `BanRequest::forGood()`)를 반환하고, 단계 설명에 `bans: true`를 지정하면 방문자를 통과시키는 단계보다 위에서 실행될 때 순서 검사가 경고를 표시합니다. `BanRequest::for(3600)->waitingFor(3, 600)`은 600초 안에 해당 주소에서 같은 요청이 3번째 들어올 때까지 기다렸다가 차단하며, 횟수는 카운터 저장소에 기록됩니다. 내부 IP 주소는 절대 차단되지 않습니다. 이 차단은 `stage_ban` 종류로 [알림](alerts.md)이 전송되며, 영구 차단인 경우 [엣지 방화벽](edge-firewalls.md)으로 동기화됩니다. Laravel 외부에서 사용할 때는 `Firewall`에 `RequestedBans`를 전달해야 합니다([Laravel 없이 사용하기](without-laravel.md) 참고).

## 사용자 지정 CAPTCHA

`Shieldon\Core\Captcha\CaptchaInterface`를 구현하고 드라이버를 등록한 뒤 `shieldon.captcha.driver`로 선택하세요.

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

폼에 스타일이 필요한 드라이버라면 `HasStyles`도 함께 구현하세요. 챌린지 레이아웃이 해당 스타일을 `<style>` 태그 안에 자동으로 삽입합니다([구성](configuration.md) 참고).

## 사용자 지정 설정

추가 키를 포함한 `SettingsSchema`를 바인딩하면 직접 만든 옵션도 패널에서 편집할 수 있습니다.

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## 기타 저장소 및 채널

- 카운터를 다른 곳에 저장하려면 자체 `Shieldon\Core\Contracts\CounterStore`를 바인딩하세요. 규칙, 로그, 설정 저장소(`RuleRepository`, `LogRepository`, `SettingsRepository`)도 아직 바인딩되지 않은 경우에만 기본 구현이 등록되므로 같은 방식으로 교체할 수 있습니다.
- 원하는 알림 채널로 알림을 보내려면 `shieldon.notifications.notification`에 `Shieldon\Laravel\Notifications\FirewallAlert`의 하위 클래스를 지정하세요([알림](alerts.md) 참고).

## 참고

- [동작 방식](how-it-works.md): 사용자 지정 단계가 참여하는 파이프라인 구조.
- [Laravel 없이 사용하기](without-laravel.md): 파이프라인을 직접 구성하는 방법.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): 기여자를 위한 설계 문서.
