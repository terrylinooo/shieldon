# Extension

[Toute la documentation](README.md)

Shieldon est conçu pour être étendu à quelques points bien définis. Cette page explique comment écrire votre propre étape et la décrire pour le panneau, demander un bannissement depuis une étape, ajouter un pilote CAPTCHA, ajouter des paramètres modifiables dans le panneau, et remplacer le magasin de compteurs ou la notification d'alerte.

## Votre propre étape

Implémentez `Shieldon\Core\Inspection\Stage` et ajoutez la classe à `shieldon.stages` ; elle est résolue depuis le conteneur, son constructeur peut donc demander tout ce que Laravel sait construire, et uniquement lorsqu'elle est activée. Implémentez également `Resettable` si elle compte par visiteur, afin qu'un CAPTCHA résolu remette son compteur à zéro. Attribuez `Reason::CustomRule` à ses verdicts et précisez quelle règle a correspondu dans le détail : les journaux et le panneau affichent les deux, et les motifs intégrés restent réservés aux étapes intégrées.

Elle apparaît sur la page [Composants de règles](rule-components.md) sous son nom de classe, peut y être déplacée et désactivée, et n'est jamais jugée par la vérification d'ordre.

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

Renvoyez `null` pour laisser l'étape suivante décider. Lorsqu'aucune étape ne tranche, le verdict du pipeline est `Verdict::undecided()`, dont l'action est `Allow` : testez un verdict avec `isAllowed()` ou son `action`, jamais en le comparant à `Verdict::allow()`.

### Décrire votre étape

Pour lui donner un nom, une description, ses options et ce qu'elle décide, implémentez plutôt `DescribedStage` : sa méthode statique `describe()` est lue sans instancier l'étape, de sorte qu'une étape désactivée ne coûte rien. L'identifiant est ce qu'enregistre l'ordre sauvegardé (une lettre minuscule, suivie de lettres minuscules, chiffres, `_`, `.` et `-`, 64 caractères au maximum) ; conservez-le donc une fois publié ; la [vérification d'ordre](rule-components.md) évalue l'étape d'après son type, ses verdicts et son coût.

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

`settings` liste les préfixes de clés des paramètres qui constituent ses options (ajoutez-les avec [votre propre `SettingsSchema`](#vos-propres-paramètres)) : elles passent alors de la page Paramètres à la carte de l'étape.

### Demander un bannissement

Une étape peut demander au pare-feu de bannir le visiteur, comme le font le honeypot et les sondes de scanners : renvoyez `Verdict::deny($reason, ban: BanRequest::for(3600))` (ou `BanRequest::forGood()`), et décrivez-la avec `bans: true` afin que la vérification d'ordre avertisse lorsqu'elle s'exécute au-dessus d'une étape qui laisse passer des visiteurs. `BanRequest::for(3600)->waitingFor(3, 600)` attend la troisième requête de ce type provenant de l'adresse en moins de 600 secondes, comptées dans le magasin de compteurs. Une adresse interne n'est jamais bannie. Le bannissement déclenche une [alerte](alerts.md) de type `stage_ban` ; un bannissement définitif est transmis aux [pare-feu périphériques](edge-firewalls.md). En dehors de Laravel, fournissez un `RequestedBans` à `Firewall` ; voir [Sans Laravel](without-laravel.md).

## Votre propre CAPTCHA

Implémentez `Shieldon\Core\Captcha\CaptchaInterface`, enregistrez-le et sélectionnez-le avec `shieldon.captcha.driver` :

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Un pilote dont le formulaire nécessite des styles implémente également `HasStyles` ; le gabarit de défi les injecte dans sa balise `<style>` (voir [Configuration](configuration.md)).

## Vos propres paramètres

Liez un `SettingsSchema` comportant des clés supplémentaires pour rendre vos propres options modifiables dans le panneau :

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Autres magasins et canaux

- Liez votre propre `Shieldon\Core\Contracts\CounterStore` pour conserver les compteurs ailleurs. Les dépôts de règles, de journaux et de paramètres se lient de la même façon (`RuleRepository`, `LogRepository`, `SettingsRepository`), chacun uniquement s'il n'est pas encore lié.
- Définissez `shieldon.notifications.notification` sur une sous-classe de `Shieldon\Laravel\Notifications\FirewallAlert` pour envoyer les alertes par n'importe quel canal de notification ; voir [Alertes](alerts.md).

## Voir aussi

- [Fonctionnement](how-it-works.md) : le pipeline que rejoint votre étape.
- [Sans Laravel](without-laravel.md) : construire le pipeline vous-même.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) : l'architecture, pour les contributeurs.
