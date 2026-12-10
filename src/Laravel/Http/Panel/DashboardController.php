<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\JsonResponse;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Settings\Settings;

/**
 * GET shieldon.panel.api.dashboard: the figures of the Dashboard query and
 * how the firewall is set up (its switch, stages, bans and CAPTCHA).
 */
final readonly class DashboardController
{
    public function __construct(
        private Dashboard $dashboard,
        private Settings $settings,
        private Config $config,
    ) {}

    public function __invoke(): JsonResponse
    {
        $stages = $this->config->get('shieldon.stages', []);

        return new JsonResponse([
            'stats' => Json::dashboard(($this->dashboard)()),
            'status' => [
                'enabled' => (bool) filter_var($this->config->get('shieldon.enabled', true), FILTER_VALIDATE_BOOL),
                'stages' => array_values(array_map(
                    static fn (mixed $class): string => is_string($class) ? class_basename($class) : get_debug_type($class),
                    is_array($stages) ? $stages : [],
                )),
                'captcha_driver' => $this->settings->get('captcha.driver'),
                'temporary_ban_seconds' => $this->settings->get('bans.temporary_seconds'),
                'escalation' => $this->settings->get('bans.escalation.enabled'),
                'logs' => (bool) filter_var($this->config->get('shieldon.logs.enabled', true), FILTER_VALIDATE_BOOL),
            ],
        ]);
    }
}
