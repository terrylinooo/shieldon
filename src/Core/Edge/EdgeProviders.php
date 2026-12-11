<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use SensitiveParameter;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Throwable;

/**
 * The built-in edge drivers, from settings as they come from a
 * configuration file or the environment, as AlertChannels does for the
 * alert channels.
 */
final class EdgeProviders
{
    /**
     * - "cloudflare_api_token", "cloudflare_account_id" and
     *   "cloudflare_list_id", all three needed: the "cloudflare" provider.
     *
     * A provider whose settings are all empty or missing is left out,
     * quietly; one that is set but malformed or incomplete is left out
     * and reported as build() does. Other keys are ignored.
     *
     * @param  array<string, mixed>  $settings
     * @param  (Closure(Throwable, string): void)|null  $report
     * @return array<string, EdgeBlocklist>
     */
    public static function fromSettings(EdgeHttp $http, #[SensitiveParameter] array $settings, ?Closure $report = null): array
    {
        $setting = static function (string $key) use ($settings): string {
            $value = $settings[$key] ?? null;

            return is_string($value) ? trim($value) : '';
        };

        $cloudflare = [
            'cloudflare_api_token' => $setting('cloudflare_api_token'),
            'cloudflare_account_id' => $setting('cloudflare_account_id'),
            'cloudflare_list_id' => $setting('cloudflare_list_id'),
        ];
        $factories = [];

        if (implode('', $cloudflare) !== '') {
            $factories['cloudflare'] = static function () use ($http, $cloudflare): EdgeBlocklist {
                $missing = array_search('', $cloudflare, true);

                if (is_string($missing)) {
                    throw new InvalidEdgeSetting('The Cloudflare edge needs cloudflare_api_token, cloudflare_account_id and cloudflare_list_id.', $missing);
                }

                return new CloudflareIpList($http, $cloudflare['cloudflare_account_id'], $cloudflare['cloudflare_list_id'], $cloudflare['cloudflare_api_token']);
            };
        }

        return self::build($factories, $report);
    }

    /**
     * The providers whose drivers could be built, leaving out the others:
     * what a factory throws goes to $report with the provider's name, or
     * to PHP's error log without it.
     *
     * @param  array<string, Closure(): EdgeBlocklist>  $factories  Keyed by the provider's name.
     * @param  (Closure(Throwable, string): void)|null  $report
     * @return array<string, EdgeBlocklist>
     */
    public static function build(array $factories, ?Closure $report = null): array
    {
        $edges = [];

        foreach ($factories as $name => $factory) {
            try {
                $edges[$name] = $factory();
            } catch (Throwable $e) {
                EdgeLog::report($report, $e, $name, sprintf('set up the edge provider "%s"', $name));
            }
        }

        return $edges;
    }
}
