<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as Http;
use RuntimeException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Laravel\Storage\EdgeRangesStore;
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
        with several servers run it on one of them only (see docs/3.x/SCALING.md):

            Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();

        --path writes a file instead, which only EdgeRanges::load() in plain PHP reads: run
        it on every server then, or put the directory on storage they share.
        HELP;

    public function handle(Config $config, EdgeRangesStore $store, Http $http, Clock $clock): int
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

            $source = EdgeRanges::SOURCES[$edge->value] ?? EdgeRanges::AZURE_DOWNLOAD;
            $body = $file === null ? $this->fetch($http, $source) : $this->read($file);
            $ranges = EdgeRanges::parse($edge, $body);
            $path = $this->option('path');
            $updated = $clock->now()->format('Y-m-d');
            $written = is_string($path) && $path !== ''
                ? EdgeRanges::write($edge, $ranges, $updated, $source, $path)
                : $this->store($store, $edge, $ranges, $updated, $source);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Wrote %d %s ranges to %s.', count($ranges), $edge->label(), $written));

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $ranges
     */
    private function store(EdgeRangesStore $store, TrustedEdge $edge, array $ranges, string $updated, string $source): string
    {
        try {
            $store->put($edge, $ranges, $updated, $source);
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('The ranges could not be stored in the files table (%s): run "php artisan migrate" if it is missing.', get_debug_type($e)), 0, $e);
        }

        return 'the database, for every server';
    }

    private function fetch(Http $http, string $url): string
    {
        $response = $http->withoutRedirecting()->timeout(30)->acceptJson()->get($url);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('%s answered with HTTP %d.', $url, $response->status()));
        }

        return $response->body();
    }

    private function read(string $file): string
    {
        $body = is_file($file) && is_readable($file) ? file_get_contents($file) : false;

        if ($body === false) {
            throw new RuntimeException(sprintf('%s cannot be read.', $file));
        }

        return $body;
    }
}
