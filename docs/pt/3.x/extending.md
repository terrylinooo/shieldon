# Estendendo o Shieldon

[Toda a documentação](README.md)

O Shieldon foi projetado para ser estendido em alguns pontos bem
definidos. Esta página aborda como escrever um estágio próprio e
descrevê-lo para o painel, solicitar um banimento a partir de um estágio,
adicionar um driver de CAPTCHA, adicionar configurações editáveis pelo
painel e substituir o store de contadores ou a notificação de alerta.

## Seu próprio estágio

Implemente `Shieldon\Core\Inspection\Stage` e adicione a classe em
`shieldon.stages`; ela é resolvida pelo container, portanto seu
construtor pode solicitar qualquer dependência que o Laravel saiba
instanciar, e somente quando o estágio estiver ativado. Implemente
também `Resettable` se ele contabilizar por visitante, para que um
CAPTCHA resolvido reinicie sua contagem. Atribua `Reason::CustomRule` aos
veredictos dele e informe qual regra correspondeu no detalhe: os logs e o
painel mostram ambos, e os motivos nativos ficam reservados aos estágios
nativos.

Ele aparece na página [Componentes de regra](rule-components.md) pelo
nome da classe, pode ser movido e desativado lá e nunca é avaliado pela
verificação de ordem.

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

Retorne `null` para deixar o próximo estágio decidir. Quando nenhum
estágio decide, o veredicto do pipeline é `Verdict::undecided()`, cuja
ação é `Allow`: teste um veredicto com `isAllowed()` ou pela propriedade
`action`, nunca comparando-o com `Verdict::allow()`.

### Descrevendo seu estágio

Para dar a ele um nome, uma descrição, suas opções e o que ele decide,
implemente `DescribedStage` em vez de `Stage`: o método estático
`describe()` é lido sem instanciar o estágio, portanto um estágio
desativado não tem custo algum. O `id` é o identificador usado pela
ordem salva (uma letra minúscula, seguida de letras minúsculas, dígitos,
`_`, `.` e `-`, no máximo 64 caracteres), portanto mantenha-o após o
lançamento; a [verificação de ordem](rule-components.md) avalia o
estágio por seu tipo (`kind`), veredictos (`verdicts`) e custo (`cost`).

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

`settings` lista os prefixos de chave das configurações que são opções
dele (adicione-as com
[seu próprio `SettingsSchema`](#suas-próprias-configurações)): elas saem
da página Configurações para o cartão do estágio.

### Solicitando um banimento

Um estágio pode pedir ao firewall que bana o visitante, como fazem o
honeypot e as sondas de varredura: retorne
`Verdict::deny($reason, ban: BanRequest::for(3600))` (ou
`BanRequest::forGood()`), e descreva-o com `bans: true` para que a
verificação de ordem avise quando ele estiver acima de um estágio que
deixa visitantes passarem. `BanRequest::for(3600)->waitingFor(3, 600)`
aguarda a terceira requisição desse tipo vinda do endereço em até 600
segundos, contadas no store de contadores. Um endereço interno nunca é
banido. O banimento gera um [alerta](alerts.md) como `stage_ban`; um
banimento em definitivo é enviado aos
[firewalls de borda](edge-firewalls.md). Fora do Laravel, forneça um
`RequestedBans` ao `Firewall`; veja [Sem Laravel](without-laravel.md).

## Seu próprio CAPTCHA

Implemente `Shieldon\Core\Captcha\CaptchaInterface`, registre-o e
selecione-o com `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Um driver cujo formulário precise de estilos também implementa
`HasStyles`; o layout do desafio injeta os estilos em sua tag `<style>`
(veja [Configuração](configuration.md)).

## Suas próprias configurações

Vincule um `SettingsSchema` com mais chaves para tornar suas próprias
opções editáveis no painel:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Outros stores e canais

- Vincule seu próprio `Shieldon\Core\Contracts\CounterStore` para manter
  os contadores em outro lugar. Os repositórios de regras, logs e
  configurações são vinculados da mesma forma (`RuleRepository`,
  `LogRepository`, `SettingsRepository`), cada um apenas se ainda não
  estiver vinculado.
- Defina `shieldon.notifications.notification` como uma subclasse de
  `Shieldon\Laravel\Notifications\FirewallAlert` para enviar alertas por
  qualquer canal de notificação; veja [Alertas](alerts.md).

## Veja também

- [Como funciona](how-it-works.md): o pipeline ao qual seu estágio se
  junta.
- [Sem Laravel](without-laravel.md): montando o pipeline por conta
  própria.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): o design, para
  contribuidores.
