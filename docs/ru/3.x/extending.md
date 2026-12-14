# Расширение функциональности

[Вся документация](README.md)

Shieldon спроектирован так, чтобы его можно было расширять в нескольких чётко определённых точках. На этой странице описаны создание собственного этапа проверки и его описание для панели, запрос блокировки из этапа, добавление драйвера CAPTCHA, добавление настроек, редактируемых в панели, а также замена хранилища счётчиков или уведомления об оповещениях.

## Собственный этап

Реализуйте интерфейс `Shieldon\Core\Inspection\Stage` и добавьте класс в `shieldon.stages`; экземпляр разрешается через контейнер зависимостей, поэтому его конструктор может запрашивать любые зависимости, которые способен собрать Laravel — и только тогда, когда этап включён. Реализуйте также `Resettable`, если этап ведёт подсчёт по каждому посетителю, чтобы после успешного прохождения CAPTCHA его счётчик сбрасывался. В вердиктах указывайте `Reason::CustomRule` и поясняйте в деталях, какое именно правило сработало: и журнал, и панель показывают оба значения, а встроенные причины зарезервированы за встроенными этапами.

Этап отображается на странице [Компоненты правил](rule-components.md) под именем своего класса, его можно перемещать и отключать там же, и на него никогда не распространяется проверка порядка.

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

Возвращайте `null`, чтобы передать решение следующему этапу. Если ни один этап не вынес решения, итоговый вердикт конвейера равен `Verdict::undecided()`, его действие — `Allow`: проверяйте вердикт через `isAllowed()` или свойство `action`, но никогда не сравнивайте его с `Verdict::allow()`.

### Описание этапа

Чтобы задать этапу название, описание, параметры и перечень выносимых решений, реализуйте вместо этого `DescribedStage`: его статический метод `describe()` считывается без создания экземпляра этапа, поэтому отключённый этап не расходует ресурсов. Идентификатор `id` используется в сохранённом порядке этапов (строчная буква, далее строчные буквы, цифры, `_`, `.` и `-`, не более 64 символов), поэтому не меняйте его после выпуска; [проверка порядка](rule-components.md) оценивает этап по его виду, вердиктам и стоимости выполнения.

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

Параметр `settings` перечисляет префиксы ключей настроек, относящихся к этому этапу (добавьте их с помощью [вашей собственной `SettingsSchema`](#собственные-настройки)): они перемещаются со страницы «Настройки» непосредственно в карточку этапа.

### Запрос блокировки

Этап может попросить межсетевой экран заблокировать посетителя — так работают ловушка honeypot и пробы сканеров: верните `Verdict::deny($reason, ban: BanRequest::for(3600))` (или `BanRequest::forGood()`) и укажите `bans: true` в описании этапа, чтобы проверка порядка предупреждала, если этап стоит выше этапов, пропускающих посетителей без проверки. `BanRequest::for(3600)->waitingFor(3, 600)` ожидает третьего такого запроса с данного адреса в течение 600 секунд, подсчитываемых в хранилище счётчиков. Внутренние адреса никогда не блокируются. О такой блокировке отправляется [оповещение](alerts.md) с типом `stage_ban`; постоянная блокировка передаётся на [пограничные межсетевые экраны](edge-firewalls.md). При использовании вне Laravel передайте в `Firewall` объект `RequestedBans`; см. [Без Laravel](without-laravel.md).

## Собственная CAPTCHA

Реализуйте `Shieldon\Core\Captcha\CaptchaInterface`, зарегистрируйте драйвер и выберите его в `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Драйвер, форме которого нужны стили, дополнительно реализует `HasStyles`; макет страницы проверки вставляет их в свой тег `<style>` (см. раздел [Конфигурация](configuration.md)).

## Собственные настройки

Привяжите в контейнере `SettingsSchema` с дополнительными ключами, чтобы ваши собственные параметры можно было редактировать в панели:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Другие хранилища и каналы

- Привяжите собственный `Shieldon\Core\Contracts\CounterStore`, чтобы хранить счётчики в другом месте. Репозитории правил, журналов и настроек привязываются аналогичным образом (`RuleRepository`, `LogRepository`, `SettingsRepository`) — каждый регистрируется пакетом только в том случае, если ещё не привязан.
- Задайте в `shieldon.notifications.notification` подкласс `Shieldon\Laravel\Notifications\FirewallAlert`, чтобы отправлять оповещения через любой канал уведомлений; см. раздел [Оповещения](alerts.md).

## См. также

- [Как это работает](how-it-works.md): конвейер, к которому подключается ваш этап.
- [Без Laravel](without-laravel.md): сборка конвейера вручную.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): архитектура проекта, для контрибьюторов.
