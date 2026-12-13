<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Http\Middleware\RequireConfirmation;
use Shieldon\Laravel\Inspection\PipelineCatalog;
use Shieldon\Laravel\Probes\ProbeSettings;
use Shieldon\Laravel\Settings\SettingsLoader;

/**
 * shieldon.panel.api.settings.*: the settings that can be changed at run
 * time (SettingsSchema), each with its type, bounds, value in force,
 * whether that value is stored, and the value config/shieldon.php gives
 * it ("default"), which forgetting the stored value brings back.
 *
 * A credential (SettingType::Secret) is never sent back, in clear or
 * sealed: its "value" and "default" are null, and "set" and
 * "default_set" say whether each holds one. Store a new one to replace
 * it, null to clear it, or forget it to use the configuration's.
 *
 * The credentials have permissions of their own: edge_credentials:view
 * to see whether each is set, edge_credentials:update (and a recent
 * confirmation, sudo mode) to change one, on top of settings:update.
 *
 * Each setting names the stage whose option it is ("stage", by the
 * prefixes the stage declares), which the panel shows on the Components
 * page; null for the rest. The order and switches of the pipeline
 * (pipeline.*) are not listed nor taken here: they change on the
 * Rule components page only (components:update), judged first.
 *
 * The audit log records each change: the settings that changed, with
 * their values before and after, and apart from them the credentials,
 * by key only, as set, cleared or forgotten.
 */
final readonly class SettingsController
{
    public function __construct(
        private SettingsSchema $schema,
        private SettingsLoader $loader,
        private PanelAuth $auth,
        private AuditTrail $audit,
        private CaptchaManager $captchas,
        private PipelineCatalog $catalog,
    ) {}

    /**
     * GET settings
     */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse($this->payload($this->loader->load(), $request));
    }

    /**
     * PUT settings {values: {key: value}, forget: [key]}: one change, all
     * of it applied or none. A refused value answers 422 with the message
     * under the key of the setting at fault (InvalidSetting::$key), or
     * under "values" when no one setting is.
     */
    public function update(Request $request, Validation $validation, UpdateSettings $update): JsonResponse
    {
        $input = $validation->make($request->all(), [
            'values' => ['present', 'array'],
            'forget' => ['present', 'array'],
            'forget.*' => ['string'],
        ])->validate();

        /** @var array<array-key, mixed> $values */
        $values = $input['values'];
        /** @var list<string> $forget */
        $forget = array_values($input['forget']);

        foreach ([...array_map(strval(...), array_keys($values)), ...$forget] as $key) {
            if (self::isPipeline($key)) {
                throw ValidationException::withMessages([$key => 'The order and switches of the pipeline change on the Rule components page.']);
            }
        }
        $secrets = array_filter(
            [...array_map(strval(...), array_keys($values)), ...$forget],
            fn (string $key): bool => $this->schema->has($key) && $this->schema->setting($key)->type === SettingType::Secret,
        );

        if ($secrets !== []) {
            $this->auth->authorize($request, 'edge_credentials:update');

            if (! $this->auth->confirmed($request)) {
                return RequireConfirmation::refuse();
            }
        }

        $before = $this->loader->load();

        try {
            $settings = $update($values, $forget);
        } catch (InvalidArgumentException $e) {
            $key = $e instanceof InvalidSetting && $e->key !== null && $this->schema->has($e->key) ? $e->key : 'values';

            throw ValidationException::withMessages([$key => $e->getMessage()]);
        }

        $this->recordChange($request, $before, $settings, $values, $forget);

        return new JsonResponse($this->payload($settings, $request));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $forget
     */
    private function recordChange(Request $request, Settings $before, Settings $after, array $values, array $forget): void
    {
        $old = [];
        $new = [];
        $credentials = ['set' => [], 'cleared' => [], 'forgotten' => []];

        // UpdateSettings refused any key the schema does not have.
        foreach (array_unique([...array_map(strval(...), array_keys($values)), ...$forget]) as $key) {
            if ($this->schema->setting($key)->type === SettingType::Secret) {
                $credentials[match (true) {
                    in_array($key, $forget, true) => 'forgotten',
                    $values[$key] === null || $values[$key] === '' => 'cleared',
                    default => 'set',
                }][] = $key;

                continue;
            }

            if ($before->get($key) !== $after->get($key) || $before->isStored($key) !== $after->isStored($key)) {
                $old[$key] = $before->get($key);
                $new[$key] = $after->get($key);
            }
        }

        if ($new !== []) {
            $this->audit->record($request, AuditEvent::SettingsUpdated, implode(', ', array_keys($new)), $old, $new);
        }

        $changed = [...$credentials['set'], ...$credentials['cleared'], ...$credentials['forgotten']];

        if ($changed !== []) {
            $this->audit->record($request, AuditEvent::CredentialsUpdated, implode(', ', $changed), after: array_filter($credentials));
        }
    }

    /**
     * @return array{settings: list<array<string, mixed>>}
     */
    private function payload(Settings $settings, Request $request): array
    {
        $credentials = $this->auth->actor($request)?->can('edge_credentials:view') === true;
        $defaults = Settings::resolve($this->loader->static(), [], $this->schema);
        $list = [];

        foreach ($this->schema->all() as $key => $setting) {
            if (self::isPipeline($key)) {
                continue;
            }

            if ($setting->type === SettingType::Secret) {
                if (! $credentials) {
                    continue;
                }

                $list[] = [
                    'key' => $key,
                    'type' => $setting->type->value,
                    'min' => null,
                    'max' => null,
                    'choices' => [],
                    'suggestions' => [],
                    'value' => null,
                    'default' => null,
                    'stored' => $settings->isStored($key),
                    'set' => $settings->get($key) !== null,
                    'default_set' => $defaults->get($key) !== null,
                    'stage' => null,
                ];

                continue;
            }

            $list[] = [
                'key' => $key,
                'type' => $setting->type->value,
                'min' => $setting->min,
                'max' => $setting->max,
                // The panel offers the CAPTCHA drivers in a select: every
                // name the manager can build, the app's own included.
                // The probe groups as checkboxes: the catalogue's that the
                // setting switches, and any name it holds that the catalogue
                // lost, so it can be unticked.
                'choices' => match ($key) {
                    'captcha.driver' => $this->captchas->names(),
                    'probes.disabled_groups' => ProbeSettings::groupChoices($settings, 'disabled_groups'),
                    'probes.enabled_groups' => ProbeSettings::groupChoices($settings, 'enabled_groups'),
                    default => $setting->choices,
                },
                // Names a free-text setting is likely to take; the API accepts others.
                'suggestions' => $key === 'edge.drivers' ? array_keys(EdgeSetup::DRIVERS) : [],
                'value' => $settings->get($key),
                'default' => $defaults->get($key),
                'stored' => $settings->isStored($key),
                'stage' => $this->catalog->stageOf($key),
            ];
        }

        return ['settings' => $list];
    }

    private static function isPipeline(string $key): bool
    {
        return str_starts_with($key, 'pipeline.');
    }
}
