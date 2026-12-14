# Estensione

[Tutta la documentazione](README.md)

Shieldon è progettato per essere esteso in alcuni punti ben definiti. Questa pagina spiega come scrivere una fase personalizzata e descriverla per il pannello, richiedere un blocco da una fase, aggiungere un driver CAPTCHA, aggiungere impostazioni modificabili dal pannello e sostituire l'archivio dei contatori o la notifica degli avvisi.

## La tua fase

Implementa `Shieldon\Core\Inspection\Stage` e aggiungi la classe a `shieldon.stages`; viene risolta dal container, quindi il suo costruttore può richiedere qualsiasi dipendenza risolvibile da Laravel, e soltanto quando la fase è attiva. Implementa anche `Resettable` se effettua conteggi per visitatore, così un CAPTCHA risolto azzera il suo contatore. Assegna ai suoi verdetti `Reason::CustomRule` e indica nel dettaglio quale regola ha trovato corrispondenza: i log e il pannello mostrano entrambi, mentre i motivi predefiniti restano riservati alle fasi integrate.

La fase compare nella pagina [Componenti delle regole](rule-components.md) con il proprio nome di classe, può essere spostata o disattivata da lì e non viene mai valutata dal controllo dell'ordine.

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

Restituisci `null` per lasciare la decisione alla fase successiva. Quando nessuna fase decide, il verdetto della pipeline è `Verdict::undecided()`, la cui azione è `Allow`: verifica sempre un verdetto con `isAllowed()` o tramite la sua `action`, mai confrontandolo con `Verdict::allow()`.

### Descrivere la tua fase

Per assegnarle un nome, una descrizione, le sue opzioni e cosa può decidere, implementa invece `DescribedStage`: il metodo statico `describe()` viene letto senza istanziare la fase, quindi una fase disattivata non costa nulla. L'ID è il nome memorizzato dall'ordine salvato (una lettera minuscola seguita da lettere minuscole, cifre, `_`, `.` e `-`, al massimo 64 caratteri), quindi mantienilo stabile una volta rilasciato; il [controllo dell'ordine](rule-components.md) valuta la fase in base al tipo, ai verdetti e al costo.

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

`settings` elenca i prefissi delle chiavi delle impostazioni che costituiscono le sue opzioni (aggiungile tramite la [tua `SettingsSchema`](#le-tue-impostazioni)): vengono spostate dalla pagina Impostazioni alla scheda della fase.

### Richiedere un blocco

Una fase può chiedere al firewall di bloccare il visitatore, come fanno l'honeypot e le sonde degli scanner: restituisci `Verdict::deny($reason, ban: BanRequest::for(3600))` (oppure `BanRequest::forGood()`) e descrivila con `bans: true` così il controllo dell'ordine avvisa se viene eseguita prima di una fase che lascia passare i visitatori. `BanRequest::for(3600)->waitingFor(3, 600)` attende la terza richiesta di questo tipo dallo stesso indirizzo entro 600 secondi, conteggiata nell'archivio dei contatori. Un indirizzo interno non viene mai bloccato. Il blocco viene [notificato](alerts.md) come `stage_ban`; un blocco permanente viene inviato ai [firewall edge](edge-firewalls.md). Al di fuori di Laravel, fornisci al `Firewall` un'istanza di `RequestedBans`; vedi [Senza Laravel](without-laravel.md).

## Il tuo CAPTCHA

Implementa `Shieldon\Core\Captcha\CaptchaInterface`, registralo e selezionalo con `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Un driver il cui modulo richiede degli stili implementa anche `HasStyles`; il layout della verifica li inserisce nel proprio `<style>` (vedi [Configurazione](configuration.md)).

## Le tue impostazioni

Effettua il binding di una `SettingsSchema` con altre chiavi per rendere modificabili dal pannello anche le tue opzioni:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Altri archivi e canali

- Effettua il binding della tua implementazione di `Shieldon\Core\Contracts\CounterStore` per conservare i contatori altrove. I repository di regole, log e impostazioni vengono registrati nello stesso modo (`RuleRepository`, `LogRepository`, `SettingsRepository`), ciascuno solo se non già registrato nel container.
- Imposta `shieldon.notifications.notification` su una sottoclasse di `Shieldon\Laravel\Notifications\FirewallAlert` per inviare gli avvisi tramite qualsiasi canale di notifica; vedi [Avvisi](alerts.md).

## Vedi anche

- [Come funziona](how-it-works.md): la pipeline a cui si unisce la tua fase.
- [Senza Laravel](without-laravel.md): costruire la pipeline manualmente.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): l'architettura interna, per chi contribuisce al progetto.
