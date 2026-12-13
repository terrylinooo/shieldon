<?php

declare(strict_types=1);

namespace Shieldon\Core\Probes;

use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Inspection\Visitor;

/**
 * The app's routes as a list of the paths it serves, written as
 * ProbePattern writes them ("/info.php", "/admin/", "**\/status.json"), for
 * a platform without a router to ask: ProbeRule lets a path of the list
 * through, whatever a pattern of the catalogue says. Laravel asks its
 * router instead (Shieldon\Laravel\Probes\RouterPaths).
 *
 * It holds a catalogue of one group, so a path is compared as the probes
 * are: decoded, resolved, in lower case.
 *
 * Unlike the catalogue's exceptions, which say a path is never a probe
 * for whatever reason (a page the web server serves without the app, an
 * old link kept alive), this says which paths are the app's own: a
 * ProbeRule built without it takes only the exceptions for those. The
 * effect on a request is the same; keeping the app's paths here leaves
 * the exceptions to say why the others pass. Under Laravel, the router
 * plays this part and probes.exceptions the other.
 */
final readonly class StaticAppRoutes implements AppRoutes
{
    private ProbeCatalogue $paths;

    /**
     * @param  iterable<mixed>  $paths  The paths the app serves, as patterns.
     *
     * @throws InvalidProbePattern when a path does not fit the patterns' syntax.
     */
    public function __construct(iterable $paths)
    {
        $list = [];

        foreach ($paths as $path) {
            $list[] = $path;
        }

        $this->paths = new ProbeCatalogue(['app' => $list]);
    }

    /**
     * The pattern of the list that takes the visitor's path, or null.
     */
    public function answering(Visitor $visitor): ?string
    {
        return $this->paths->find($visitor->normalizedPath)?->pattern;
    }
}
