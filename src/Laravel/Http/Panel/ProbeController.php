<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Probes\RouterPaths;
use Shieldon\Laravel\Support\Options;

/**
 * shieldon.panel.api.components.probes.*: what the scanner probes stage
 * checks, for its card on the Rule components page.
 *
 * - GET components/probes: whether the stage is switched on, every group
 *   of the catalogue (shieldon.probes.catalogue and extra) with its
 *   patterns and whether it is switched on, and the administrator's own
 *   patterns and exceptions. The catalogue is the configuration's; the
 *   switches, patterns and exceptions are settings (PUT settings).
 * - POST components/probes/test {path, method?}: what the stage makes of
 *   a path, with the settings in force: the path as it compares it, the
 *   group and pattern it matches, the exception that lets it pass, and
 *   the app's route that answers it, which wins (lookup: one such as
 *   "/{slug}" that wins only while it serves the path, a 404 of it
 *   denying the request), and whether the stage is
 *   switched on, which it must be to deny anything. The path is read as
 *   a request sends it (still percent-encoded); the scheme and host are
 *   the panel's. Nothing is counted or stored.
 */
final readonly class ProbeController
{
    public function __construct(
        private Settings $settings,
        private ProbeCatalogue $catalogue,
        private AppRoutes $routes,
        private PipelineLayout $layout,
    ) {}

    /**
     * GET components/probes
     */
    public function index(): JsonResponse
    {
        $options = Options::of($this->settings, 'probes');
        $factory = new StageFactory($this->settings);
        $off = $factory->offProbeGroups();
        $groups = $factory->probeGroups();

        return new JsonResponse([
            'enabled' => $this->layout->isEnabled(BuiltinStages::PROBES),
            'groups' => array_map(
                static fn (string $name, array $patterns): array => ['name' => $name, 'patterns' => array_map(strtolower(...), $patterns), 'enabled' => ! in_array($name, $off, true)],
                array_keys($groups),
                array_values($groups),
            ),
            'custom' => $options->strings('patterns'),
            'exceptions' => $options->strings('exceptions'),
        ]);
    }

    /**
     * POST components/probes/test {path, method?}
     */
    public function test(Request $request, Validation $validation): JsonResponse
    {
        $input = $validation->make($request->all(), [
            'path' => ['required', 'string', 'max:'.ProbeCatalogue::MAX_PATH, 'starts_with:/'],
            'method' => ['nullable', 'string', 'regex:/^[A-Za-z]{1,16}\z/'],
        ])->validate();

        $visitor = new Visitor(
            '192.0.2.1',
            headers: ['host' => $request->getHttpHost()],
            method: strtoupper((string) ($input['method'] ?? 'GET')),
            path: (string) $input['path'],
            host: $request->getHost(),
            scheme: $request->getScheme(),
        );
        $match = $this->catalogue->find($visitor->normalizedPath);
        $route = $match === null ? null : $this->routes->answering($visitor);
        $found = $route !== null && $this->routes instanceof RouterPaths ? $this->routes->routeOf($visitor) : null;
        $segments = ProbeCatalogue::segments($visitor->normalizedPath) ?? [];

        return new JsonResponse([
            'path' => $match->path ?? '/'.implode('/', $segments),
            'match' => $match === null ? null : ['group' => $match->group, 'pattern' => $match->pattern],
            'exception' => $match?->exception,
            'route' => $route,
            // The route looks the path up: it passes while the route serves it, and a 404 denies it.
            'lookup' => $found !== null && RouterPaths::kindOf($found) === RouterPaths::LOOKUP,
            'probe' => $match !== null && $match->isProbe() && $route === null,
            'enabled' => $this->layout->isEnabled(BuiltinStages::PROBES),
        ]);
    }
}
