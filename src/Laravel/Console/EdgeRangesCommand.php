<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use RuntimeException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Refresh the published ranges of the edge network the site sits behind
 * (shieldon.trusted_proxies.preset), so its trusted proxies follow the
 * provider's changes. Nothing is fetched on a request: this writes a file
 * the firewall reads instead of the ranges Shieldon ships.
 *
 *     Schedule::command('shieldon:edge-ranges')->weekly();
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
        {--path= : The directory to write to, instead of shieldon.trusted_proxies.ranges_path}';

    /** @var string */
    protected $description = 'Refresh the published IP ranges of the edge network Shieldon trusts as proxies';

    public function handle(Config $config, Application $app, Http $http, Clock $clock): int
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
            $written = EdgeRanges::write(
                $edge,
                $ranges,
                $clock->now()->format('Y-m-d'),
                $source,
                is_string($path) && $path !== '' ? $path : VisitorFactory::rangesPath($options, $app->storagePath('app/shieldon/edge-ranges')),
            );
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Wrote %d %s ranges to %s.', count($ranges), $edge->label(), $written));

        return self::SUCCESS;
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
