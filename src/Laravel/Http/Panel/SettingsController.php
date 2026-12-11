<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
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
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Http\Middleware\RequireConfirmation;
use Shieldon\Laravel\Http\Middleware\RequirePermission;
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
 */
final readonly class SettingsController
{
    public function __construct(
        private SettingsSchema $schema,
        private SettingsLoader $loader,
        private Config $config,
        private PanelAuth $auth,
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
        $secrets = array_filter(
            [...array_map(strval(...), array_keys($values)), ...$forget],
            fn (string $key): bool => $this->schema->has($key) && $this->schema->setting($key)->type === SettingType::Secret,
        );

        if ($secrets !== []) {
            if ($this->auth->actor($request)?->can('edge_credentials:update') !== true) {
                return RequirePermission::refuse('edge_credentials:update');
            }

            if (! $this->auth->confirmed($request)) {
                return RequireConfirmation::refuse();
            }
        }

        try {
            $settings = $update($values, $forget);
        } catch (InvalidArgumentException $e) {
            $key = $e instanceof InvalidSetting && $e->key !== null && $this->schema->has($e->key) ? $e->key : 'values';

            throw ValidationException::withMessages([$key => $e->getMessage()]);
        }

        return new JsonResponse($this->payload($settings, $request));
    }

    /**
     * @return array{settings: list<array<string, mixed>>}
     */
    private function payload(Settings $settings, Request $request): array
    {
        $credentials = $this->auth->actor($request)?->can('edge_credentials:view') === true;
        $defaults = Settings::resolve($this->loader->static(), [], $this->schema);
        $drivers = $this->config->get('shieldon.captcha.drivers', []);
        $list = [];

        foreach ($this->schema->all() as $key => $setting) {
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
                ];

                continue;
            }

            $list[] = [
                'key' => $key,
                'type' => $setting->type->value,
                'min' => $setting->min,
                'max' => $setting->max,
                'choices' => $setting->choices,
                // Names a free-text setting is likely to take; the API
                // accepts others (CaptchaManager::extend() adds drivers).
                'suggestions' => match (true) {
                    $key === 'captcha.driver' && is_array($drivers) => array_map(strval(...), array_keys($drivers)),
                    $key === 'edge.drivers' => array_keys(EdgeSetup::DRIVERS),
                    default => [],
                },
                'value' => $settings->get($key),
                'default' => $defaults->get($key),
                'stored' => $settings->isStored($key),
            ];
        }

        return ['settings' => $list];
    }
}
