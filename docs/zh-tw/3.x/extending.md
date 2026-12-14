# 擴充功能

[所有文件](README.md)

Shieldon 在幾個明確的擴充點上設計為可自由擴充。本頁介紹如何撰寫自訂檢查階段並為面板提供階段說明、從階段中請求封鎖、新增 CAPTCHA 驗證碼驅動、加入可在面板編輯的自訂設定，以及替換計數器存放區或警示通知類別。

## 自訂檢查階段

實作 `Shieldon\Core\Inspection\Stage` 介面並將類別加入 `shieldon.stages`；該類別會透過服務容器解析，因此其建構函式可注入任何 Laravel 能建立的依賴，且僅在該階段開啟時才會被解析建構。若您的階段會依訪客進行計數，請同時實作 `Resettable` 介面，讓通過驗證碼的訪客能將計數歸零。請為判決指定 `Reason::CustomRule` 並在詳細說明中寫明觸發了哪條規則：紀錄與面板都會同時顯示這兩項資訊，而內建的判決原因則保留給內建階段使用。

自訂階段會以類別名稱顯示在[規則元件](rule-components.md)頁面上，可以在該處移動順序與切換開關，且不會受到順序檢查的限制。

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

回傳 `null` 代表交由下一個階段決定。若所有階段皆未做出決定，管線最終的判決為 `Verdict::undecided()`，其動作為 `Allow`：判斷判決是否放行時請使用 `isAllowed()` 或檢查其 `action`，絕不要直接與 `Verdict::allow()` 進行比較。

### 描述您的階段

若想為自訂階段提供顯示名稱、說明、所屬選項與可能的判決結果，請改為實作 `DescribedStage`：系統會在不實際建構該階段物件的情況下讀取其靜態 `describe()` 方法，因此關閉的階段不會帶來任何額外開銷。其中的 `id` 會作為儲存順序時的識別名稱（須以小寫字母開頭，後接小寫字母、數字、`_`、`.` 與 `-`，最多 64 個字元），發布後請勿隨意更動；[順序檢查](rule-components.md)會依據階段的類型、可能判決與執行成本來進行判斷。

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

`settings` 列出屬於該階段選項的設定鍵前綴（請搭配[自訂設定](#自訂設定)加入這些設定鍵）：這些選項將會從「設定」頁面移至該階段的卡片中顯示。

### 請求封鎖

階段可以要求防火牆封鎖訪客，就像誘捕陷阱與掃描探測所做的一樣：回傳 `Verdict::deny($reason, ban: BanRequest::for(3600))`（或 `BanRequest::forGood()`），並在階段描述中設定 `bans: true`，讓順序檢查在該階段位於會放行訪客的階段上方時發出警告。`BanRequest::for(3600)->waitingFor(3, 600)` 表示在 600 秒內等待來自該位址的第三次這類請求才執行封鎖，次數會計入計數器存放區中。內部保留位址絕不會被封鎖。此類封鎖會以 `stage_ban` 類型發送[警示通知](alerts.md)；若是永久封鎖，則會推送至[邊緣防火牆](edge-firewalls.md)。在不使用 Laravel 的環境中，請將 `RequestedBans` 傳入 `Firewall`；請參閱[不使用 Laravel](without-laravel.md)。

## 自訂驗證碼

實作 `Shieldon\Core\Captcha\CaptchaInterface` 介面、向管理器註冊，並透過 `shieldon.captcha.driver` 選用：

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

若該驗證碼表單需要搭配樣式表，請同時實作 `HasStyles` 介面；挑戰頁面版型會自動將這些樣式置入 `<style>` 標籤中（請參閱[組態設定](configuration.md)）。

## 自訂設定

綁定一個包含額外設定鍵的 `SettingsSchema`，即可讓您自己的選項也能在面板中編輯：

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## 其他存放區與通知管道

- 綁定您自己的 `Shieldon\Core\Contracts\CounterStore` 實作，即可將計數器儲存在其他位置。規則、紀錄與設定儲存庫也以相同方式綁定（`RuleRepository`、`LogRepository`、`SettingsRepository`），且皆採用「僅在尚未綁定時才使用預設實作」的註冊方式。
- 將 `shieldon.notifications.notification` 設為 `Shieldon\Laravel\Notifications\FirewallAlert` 的子類別，即可透過任意通知管道發送警示；請參閱[警示通知](alerts.md)。

## 延伸閱讀

- [運作原理](how-it-works.md)：您的階段所加入的檢查管線。
- [不使用 Laravel](without-laravel.md)：自行組裝檢查管線。
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md)：給貢獻者參考的系統架構設計。
