<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Laravel\Edge\EdgeRangesEditor;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Refresh the published ranges of the edge network the site sits behind
 * (shieldon.trusted_proxies.preset), so its trusted proxies follow the
 * provider's changes. Nothing is fetched on a request: this stores the
 * ranges in the database (EdgeRangesStore), where every server reads the
 * same copy, instead of the ranges Shieldon ships. Run it on one server:
 *
 *     Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
 *
 * --path writes a file into a directory instead (the shipped files, or a
 * plain PHP site's EdgeRanges::load() directory); the firewall in Laravel
 * does not read it.
 *
 * Azure's file moves every week, so download it from the page the command
 * names and pass it with --file. Google publishes no list.
 */
final class EdgeRangesCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:edge-ranges
        {preset? : cloudflare, aws or azure; the configured preset by default}
        {--file= : A file downloaded from the provider instead of fetching it (Azure\'s service tags file)}
        {--path= : Write a file into this directory instead of storing the ranges in the database}';

    /** @var string */
    protected $description = 'Refresh the published IP ranges of the edge network Shieldon trusts as proxies';

    /** @var string */
    protected $help = <<<'HELP'
        The ranges are stored in the database, where every server reads the same copy, so
        with several servers run it on one of them only (see docs/3.x/several-servers.md):

            Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();

        --path writes a file instead, which only EdgeRanges::load() in plain PHP reads: run
        it on every server then, or put the directory on storage they share.
        HELP;

    public function handle(Config $config, EdgeRangesEditor $editor, Clock $clock): int
    {
        $options = Options::from($config, 'trusted_proxies');
        $argument = $this->argument('preset');
        $name = is_string($argument) && $argument !== '' ? $argument : (string) $options->nullableString('preset');

        if (trim($name) === '') {
            $this->components->error('Name a preset (cloudflare, aws or azure), or set shieldon.trusted_proxies.preset.');

            return self::FAILURE;
        }

        try {
            $edge = TrustedEdge::fromName($name);
            $file = $this->option('file');
            $file = is_string($file) && $file !== '' ? $file : null;

            if ($edge === TrustedEdge::Google) {
                $this->components->info('Google publishes no list of its load balancers\' ranges: Shieldon ships the ones its documentation names.');

                return self::SUCCESS;
            }

            if ($edge === TrustedEdge::Azure && $file === null) {
                $this->components->error(sprintf('Download the "Azure IP Ranges and Service Tags" file from %s and pass it with --file.', EdgeRanges::AZURE_DOWNLOAD));

                return self::FAILURE;
            }

            $path = $this->option('path');

            if (is_string($path) && $path !== '') {
                [$ranges, $source] = $editor->published($edge, $file);
                $written = EdgeRanges::write($edge, $ranges, $clock->now()->format('Y-m-d'), $source, $path);
            } else {
                $ranges = $editor->refresh($edge, $file)->ranges;
                $written = 'the database, for every server';
            }
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Wrote %d %s ranges to %s.', count($ranges), $edge->label(), $written));

        return self::SUCCESS;
    }
}
