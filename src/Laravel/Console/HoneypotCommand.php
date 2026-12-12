<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Laravel\Honeypot\TrapRoutes;
use Shieldon\Laravel\Support\Options;

/**
 * The honeypot's trap file (shieldon.honeypot.file):
 *
 * - generate: make the decoy URLs and write the file; never a path one
 *   of the app's routes or the panel answers. An existing file is kept
 *   unless --force: replacing it is rotating the traps, which the
 *   front-end build must follow.
 * - list: the traps the file holds; with --json, their paths as a JSON
 *   list, for a front-end build without Vite to put in its scripts.
 * - check: the traps a route of the app answers now, and whether the
 *   cached routes still match the file. Fails when one is taken.
 */
final class HoneypotCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:honeypot
        {action=list : generate, list or check}
        {--count= : How many traps to make (generate); shieldon.honeypot.count by default}
        {--keyword=* : A keyword to make traps around, such as paypal or invoice (generate); shieldon.honeypot.keywords by default}
        {--force : Replace the trap file that exists (generate)}
        {--json : Print the paths as a JSON list (list)}';

    /** @var string */
    protected $description = 'Make, list or check the honeypot\'s decoy URLs';

    public function handle(TrapFile $file, TrapRoutes $routes, Config $config, Application $app): int
    {
        return match ($this->argument('action')) {
            'generate' => $this->generate($file, $routes, $config, $app),
            'list' => $this->list($file),
            'check' => $this->check($file, $routes, $app),
            default => $this->fail('The action must be generate, list or check.'),
        };
    }

    private function generate(TrapFile $file, TrapRoutes $routes, Config $config, Application $app): int
    {
        if ($file->exists() && ! $this->option('force')) {
            $this->components->error(sprintf(
                '%s exists. Run with --force to replace its traps, then rebuild the front end and deploy both: the old traps stop working at once.',
                $file->path,
            ));

            return self::FAILURE;
        }

        $options = Options::from($config, 'honeypot');
        $count = $this->option('count');

        if ($count !== null && (! is_string($count) || preg_match('/^\d{1,3}\z/', $count) !== 1)) {
            $this->components->error('--count must be a whole number.');

            return self::FAILURE;
        }

        $keywords = (array) $this->option('keyword');

        try {
            $traps = (new TrapGenerator)->generate(
                $count === null ? $options->int('count', 12) : (int) $count,
                array_values(array_map(static fn (mixed $keyword): string => strtolower(trim((string) $keyword)), $keywords === [] ? $options->strings('keywords') : $keywords)),
                static fn (string $path): bool => $routes->taken($path) === [],
            );
            $file->write($traps);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->show($traps);
        $this->components->info(sprintf('Wrote %d traps to %s.', count($traps->traps), $file->path));
        $this->components->bulletList([
            'Commit the file with the app, so the build and the server read the same traps.',
            'Rebuild the front end with the Vite plugin (resources/vite/honeypot.js) and deploy it with the file.',
            ...($app instanceof CachesRoutes && $app->routesAreCached() ? ['The routes are cached: run "php artisan route:cache" again so they hold the new traps.'] : []),
        ]);

        return self::SUCCESS;
    }

    private function list(TrapFile $file): int
    {
        $traps = $this->read($file);

        if ($traps === null) {
            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(array_map(static fn (Trap $trap): string => $trap->path, $traps->traps), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->show($traps);

        return self::SUCCESS;
    }

    private function check(TrapFile $file, TrapRoutes $routes, Application $app): int
    {
        $traps = $this->read($file);

        if ($traps === null) {
            return self::FAILURE;
        }

        $taken = 0;

        foreach ($traps->traps as $trap) {
            $by = $routes->taken($trap->path);

            if ($by !== []) {
                $taken++;
                $this->components->error(sprintf('%s is answered by %s: a visitor of that page would be banned.', $trap->path, implode(', ', $by)));
            }
        }

        if ($app instanceof CachesRoutes && $app->routesAreCached()) {
            if (! TrapRoutes::sameTraps($routes->registered(), $traps)) {
                $this->components->warn('The cached routes hold other traps than the file: run "php artisan route:cache" again.');
            }
        }

        if ($taken > 0) {
            $this->components->error(sprintf('%d of %d traps are taken: run "php artisan shieldon:honeypot generate --force", then rebuild the front end and deploy both.', $taken, count($traps->traps)));

            return self::FAILURE;
        }

        $this->components->info(sprintf('None of the %d traps is answered by a route of the app or the panel.', count($traps->traps)));

        return self::SUCCESS;
    }

    private function read(TrapFile $file): ?TrapSet
    {
        $traps = $file->load();

        if ($traps === null) {
            $problem = $file->problem();
            $this->components->error($problem === 'missing'
                ? sprintf('%s does not exist: run "php artisan shieldon:honeypot generate".', $file->path)
                : sprintf('%s cannot be used: %s', $file->path, $problem));
        }

        return $traps;
    }

    private function show(TrapSet $traps): void
    {
        $this->table(['Path', 'Keyword'], array_map(static fn (Trap $trap): array => [$trap->path, $trap->family], $traps->traps));
        $this->line(sprintf('Generated %s.', $traps->generatedAt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s T')));
    }
}
