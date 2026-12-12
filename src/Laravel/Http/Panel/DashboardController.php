<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\JsonResponse;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Support\Options;

/**
 * GET shieldon.panel.api.dashboard: the figures of the Dashboard query and
 * how the firewall is set up (its switch, the stages switched on in the
 * order they run, bans and CAPTCHA). A stage is named by its class, a
 * component built in the panel by its id ("component:<id>").
 */
final readonly class DashboardController
{
    public function __construct(
        private Dashboard $dashboard,
        private Settings $settings,
        private Config $config,
        private PipelineLayout $pipeline,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'stats' => Json::dashboard(($this->dashboard)()),
            'status' => [
                'enabled' => Options::root($this->config)->bool('enabled', true),
                'stages' => array_map(
                    static fn (PipelineEntry $entry): string => $entry->class === null ? $entry->id() : StageDescription::shortName($entry->class),
                    $this->pipeline->enabled(),
                ),
                'captcha_driver' => $this->settings->get('captcha.driver'),
                'temporary_ban_seconds' => $this->settings->get('bans.temporary_seconds'),
                'escalation' => $this->settings->get('bans.escalation.enabled'),
                'logs' => Options::from($this->config, 'logs')->bool('enabled', true),
            ],
        ]);
    }
}
