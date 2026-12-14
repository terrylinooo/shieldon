# Erweitern

[Alle Dokumentationen](README.md)

Shieldon ist darauf ausgelegt, an einigen klar definierten Stellen erweitert zu werden. Diese Seite beschreibt, wie Sie eine eigene Prüfstufe schreiben und für das Panel beschreiben, aus einer Stufe heraus eine Sperre anfordern, einen CAPTCHA-Treiber ergänzen, im Panel bearbeitbare Einstellungen hinzufügen sowie den Zähler-Store oder die Benachrichtigungsklasse austauschen.

## Ihre eigene Prüfstufe

Implementieren Sie `Shieldon\Core\Inspection\Stage` und fügen Sie die Klasse zu `shieldon.stages` hinzu; sie wird über den Service-Container aufgelöst, sodass ihr Konstruktor beliebige Abhängigkeiten anfordern kann, die Laravel erzeugen kann – und zwar nur dann, wenn die Stufe eingeschaltet ist. Implementieren Sie zusätzlich `Resettable`, falls die Stufe pro Besucher zählt, damit ein gelöstes CAPTCHA ihren Zähler zurücksetzt. Geben Sie ihren Verdikten `Reason::CustomRule` mit und nennen Sie die ausgelöste Regel im Detailfeld: Sowohl die Protokolle als auch das Panel zeigen beides an, während die eingebauten Gründe den eingebauten Stufen vorbehalten bleiben.

Die Stufe erscheint auf der Seite [Regelkomponenten](rule-components.md) unter ihrem Klassennamen, lässt sich dort verschieben und abschalten und wird von der Reihenfolgeprüfung niemals beanstandet.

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

Geben Sie `null` zurück, damit die nächste Stufe entscheidet. Wenn keine Stufe eine Entscheidung trifft, lautet das Verdikt der Pipeline `Verdict::undecided()`, dessen Aktion `Allow` ist: Prüfen Sie ein Verdikt daher immer mit `isAllowed()` oder anhand seiner `action`, niemals durch einen Vergleich mit `Verdict::allow()`.

### Ihre Stufe beschreiben

Um der Stufe einen Namen, eine Beschreibung, eigene Optionen und ihre möglichen Entscheidungen zu geben, implementieren Sie stattdessen `DescribedStage`: Ihre statische Methode `describe()` wird gelesen, ohne die Stufe zu instanziieren, sodass eine ausgeschaltete Stufe keinerlei Kosten verursacht. Die `id` ist der Bezeichner, den die gespeicherte Reihenfolge verwendet (ein Kleinbuchstabe, gefolgt von Kleinbuchstaben, Ziffern, `_`, `.` und `-`, höchstens 64 Zeichen), behalten Sie sie nach der Veröffentlichung also unverändert bei; die [Reihenfolgeprüfung](rule-components.md) bewertet die Stufe anhand ihrer Art (`kind`), ihrer Verdikte (`verdicts`) und ihrer Kosten (`cost`).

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

`settings` nennt die Schlüsselpräfixe der Einstellungen, die als Optionen zu dieser Stufe gehören (fügen Sie sie über [Ihr eigenes `SettingsSchema`](#ihre-eigenen-einstellungen) hinzu): Sie wandern dadurch von der Seite Einstellungen direkt auf die Karte der Stufe.

### Eine Sperre anfordern

Eine Stufe kann die Firewall bitten, den Besucher zu sperren, genau wie es der Honeypot und die Scanner-Sonden tun: Geben Sie `Verdict::deny($reason, ban: BanRequest::for(3600))` (oder `BanRequest::forGood()`) zurück und beschreiben Sie die Stufe mit `bans: true`, damit die Reihenfolgeprüfung warnt, wenn sie oberhalb einer Stufe läuft, die Besucher durchlässt. `BanRequest::for(3600)->waitingFor(3, 600)` wartet auf die dritte derartige Anfrage von derselben Adresse innerhalb von 600 Sekunden, gezählt im Zähler-Store. Eine interne Adresse wird niemals gesperrt. Die Sperre löst eine [Benachrichtigung](alerts.md) als `stage_ban` aus; eine dauerhafte Sperre wird an die [Edge-Firewalls](edge-firewalls.md) übertragen. Außerhalb von Laravel übergeben Sie der `Firewall` eine Instanz von `RequestedBans`; siehe [Ohne Laravel](without-laravel.md).

## Ihr eigenes CAPTCHA

Implementieren Sie `Shieldon\Core\Captcha\CaptchaInterface`, registrieren Sie den Treiber und wählen Sie ihn über `shieldon.captcha.driver` aus:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Ein Treiber, dessen Formular eigenes CSS benötigt, implementiert zusätzlich `HasStyles`; das Challenge-Layout fügt die Styles in sein `<style>`-Element ein (siehe [Konfiguration](configuration.md)).

## Ihre eigenen Einstellungen

Binden Sie ein `SettingsSchema` mit weiteren Schlüsseln im Container, damit Ihre eigenen Optionen im Panel bearbeitet werden können:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Weitere Stores und Kanäle

- Binden Sie Ihren eigenen `Shieldon\Core\Contracts\CounterStore`, um Zähler an anderer Stelle zu speichern. Die Repositories für Regeln, Protokolle und Einstellungen werden auf dieselbe Weise gebunden (`RuleRepository`, `LogRepository`, `SettingsRepository`), jeweils nur dann, wenn noch keine Bindung existiert.
- Setzen Sie `shieldon.notifications.notification` auf eine Unterklasse von `Shieldon\Laravel\Notifications\FirewallAlert`, um Benachrichtigungen über beliebige Kanäle zu versenden; siehe [Benachrichtigungen](alerts.md).

## Siehe auch

- [Funktionsweise](how-it-works.md): die Pipeline, in die sich Ihre Stufe einreiht.
- [Ohne Laravel](without-laravel.md): die Pipeline selbst zusammenbauen.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): die Architektur für Mitwirkende.
