# Extensión

[Toda la documentación](README.md)

Shieldon está diseñado para ampliarse en varios puntos bien definidos. Esta página cubre cómo escribir una etapa propia y describirla para el panel, solicitar un bloqueo desde una etapa, añadir un controlador CAPTCHA, añadir ajustes editables desde el panel y sustituir el almacén de contadores o la notificación de alerta.

## Tu propia etapa

Implementa `Shieldon\Core\Inspection\Stage` y añade la clase a `shieldon.stages`; se resuelve desde el contenedor, de modo que su constructor puede solicitar cualquier dependencia que Laravel pueda construir, y solo cuando está activada. Implementa también `Resettable` si cuenta por visitante, para que un CAPTCHA resuelto reinicie su cuenta. Asigna a sus veredictos `Reason::CustomRule` e indica qué regla coincidió en el detalle: los registros y el panel muestran ambos, y los motivos integrados quedan reservados para las etapas integradas.

Aparece en la página [Componentes de reglas](rule-components.md) bajo el nombre de su clase, puede moverse y desactivarse allí, y nunca es evaluada por la comprobación de orden.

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

Devuelve `null` para dejar decidir a la siguiente etapa. Cuando ninguna etapa decide, el veredicto del pipeline es `Verdict::undecided()`, cuya acción es `Allow`: comprueba un veredicto con `isAllowed()` o su `action`, nunca comparándolo con `Verdict::allow()`.

### Cómo describir tu etapa

Para darle un nombre, una descripción, sus opciones y lo que decide, implementa `DescribedStage` en su lugar: su método estático `describe()` se lee sin instanciar la etapa, así que una etapa desactivada no cuesta nada. El `id` es lo que nombra el orden guardado (una letra minúscula, luego letras minúsculas, dígitos, `_`, `.` y `-`, máximo 64), así que mantenlo una vez publicado; la [comprobación de orden](rule-components.md) evalúa la etapa por su tipo, veredictos y coste.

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

`settings` lista los prefijos de clave de los ajustes que forman sus opciones (añádelos con [tu propio `SettingsSchema`](#tus-propios-ajustes)): se trasladan de la página de Ajustes a la tarjeta de la etapa.

### Cómo solicitar un bloqueo

Una etapa puede pedir al firewall que bloquee al visitante, como hacen el honeypot y las sondas de escáneres: devuelve `Verdict::deny($reason, ban: BanRequest::for(3600))` (o `BanRequest::forGood()`), y descríbela con `bans: true` para que la comprobación de orden avise cuando se ejecute por encima de una etapa que deja pasar visitantes. `BanRequest::for(3600)->waitingFor(3, 600)` espera la tercera petición de ese tipo desde la dirección en un plazo de 600 segundos, contada en el almacén de contadores. Una dirección interna nunca se bloquea. El bloqueo se [notifica por alerta](alerts.md) como `stage_ban`; un bloqueo permanente se envía a los [firewalls perimetrales](edge-firewalls.md). Fuera de Laravel, pasa un `RequestedBans` a `Firewall`; consulta [Sin Laravel](without-laravel.md).

## Tu propio CAPTCHA

Implementa `Shieldon\Core\Captcha\CaptchaInterface`, regístralo y selecciónalo con `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Un controlador cuyo formulario necesite estilos implementa también `HasStyles`; la plantilla de desafío los inserta en su `<style>` (consulta [Configuración](configuration.md)).

## Tus propios ajustes

Vincula un `SettingsSchema` con más claves para hacer editables en el panel tus propias opciones:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Otros almacenes y canales

- Vincula tu propio `Shieldon\Core\Contracts\CounterStore` para guardar los contadores en otro lugar. Los repositorios de reglas, registros y ajustes se vinculan del mismo modo (`RuleRepository`, `LogRepository`, `SettingsRepository`), cada uno solo si aún no está vinculado.
- Establece `shieldon.notifications.notification` en una subclase de `Shieldon\Laravel\Notifications\FirewallAlert` para enviar alertas por cualquier canal de notificación; consulta [Alertas](alerts.md).

## Véase también

- [Cómo funciona](how-it-works.md): el pipeline al que se une tu etapa.
- [Sin Laravel](without-laravel.md): cómo construir el pipeline tú mismo.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): el diseño, para colaboradores.
