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
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Settings\SettingsLoader;

/**
 * shieldon.panel.api.settings.*: the settings that can be changed at run
 * time (SettingsSchema), each with its type, bounds, value in force,
 * whether that value is stored, and the value config/shieldon.php gives
 * it ("default"), which forgetting the stored value brings back.
 */
final readonly class SettingsController
{
    public function __construct(
        private SettingsSchema $schema,
        private SettingsLoader $loader,
        private Config $config,
    ) {}

    /**
     * GET settings
     */
    public function show(): JsonResponse
    {
        return new JsonResponse($this->payload($this->loader->load()));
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

        try {
            $settings = $update($values, $forget);
        } catch (InvalidArgumentException $e) {
            $key = $e instanceof InvalidSetting && $e->key !== null && $this->schema->has($e->key) ? $e->key : 'values';

            throw ValidationException::withMessages([$key => $e->getMessage()]);
        }

        return new JsonResponse($this->payload($settings));
    }

    /**
     * @return array{settings: list<array<string, mixed>>}
     */
    private function payload(Settings $settings): array
    {
        $defaults = Settings::resolve($this->loader->static(), [], $this->schema);
        $drivers = $this->config->get('shieldon.captcha.drivers', []);
        $list = [];

        foreach ($this->schema->all() as $key => $setting) {
            $list[] = [
                'key' => $key,
                'type' => $setting->type->value,
                'min' => $setting->min,
                'max' => $setting->max,
                'choices' => $setting->choices,
                // Names a free-text setting is likely to take; the API
                // accepts others (CaptchaManager::extend() adds drivers).
                'suggestions' => $key === 'captcha.driver' && is_array($drivers) ? array_map(strval(...), array_keys($drivers)) : [],
                'value' => $settings->get($key),
                'default' => $defaults->get($key),
                'stored' => $settings->isStored($key),
            ];
        }

        return ['settings' => $list];
    }
}
