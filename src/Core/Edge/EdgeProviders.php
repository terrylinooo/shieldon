<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use SensitiveParameter;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Enums\AwsWafScope;
use Shieldon\Core\Enums\AzureMatchVariable;
use Shieldon\Core\Enums\AzureWafPolicyType;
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
     * - "aws_access_key_id", "aws_secret_access_key", "aws_region", and
     *   "aws_ipv4_set_name" with "aws_ipv4_set_id", "aws_ipv6_set_name"
     *   with "aws_ipv6_set_id" or both pairs; optional "aws_session_token"
     *   and "aws_scope" ("REGIONAL", the default, or "CLOUDFRONT"): the
     *   "aws" provider.
     * - "google_credentials" (a service account's JSON key, or the path
     *   of the file holding it), and "google_ipv4_group",
     *   "google_ipv6_group" or both; optional "google_project_id" (the
     *   key's by default) and "google_location" ("global"): the "google"
     *   provider.
     * - "azure_tenant_id", "azure_client_id", "azure_client_secret",
     *   "azure_subscription_id", "azure_resource_group" and
     *   "azure_policy_name"; optional "azure_policy_type" ("front_door",
     *   the default, or "application_gateway"), "azure_rule_prefix",
     *   "azure_first_priority", "azure_max_rules",
     *   "azure_values_per_rule", "azure_match_variable" ("SocketAddr" or
     *   "RemoteAddr") and "azure_ipv6" (true or "1"): the "azure"
     *   provider.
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
        $groups = [
            'cloudflare' => ['cloudflare_api_token', 'cloudflare_account_id', 'cloudflare_list_id'],
            'aws' => ['aws_access_key_id', 'aws_secret_access_key', 'aws_session_token', 'aws_region', 'aws_scope', 'aws_ipv4_set_name', 'aws_ipv4_set_id', 'aws_ipv6_set_name', 'aws_ipv6_set_id'],
            'google' => ['google_credentials', 'google_project_id', 'google_location', 'google_ipv4_group', 'google_ipv6_group'],
            'azure' => ['azure_tenant_id', 'azure_client_id', 'azure_client_secret', 'azure_subscription_id', 'azure_resource_group', 'azure_policy_name', 'azure_policy_type', 'azure_rule_prefix', 'azure_first_priority', 'azure_max_rules', 'azure_values_per_rule', 'azure_match_variable', 'azure_ipv6'],
        ];
        $factories = [];

        foreach ($groups as $name => $keys) {
            $values = [];

            foreach ($keys as $key) {
                $value = $settings[$key] ?? null;
                // Strings only, but for the numbers and the switch of Azure.
                $values[$key] = match (true) {
                    is_string($value) => trim($value),
                    is_int($value) && in_array($key, ['azure_first_priority', 'azure_max_rules', 'azure_values_per_rule'], true) => (string) $value,
                    $value === true && $key === 'azure_ipv6' => '1',
                    default => '',
                };
            }

            if (implode('', $values) === '') {
                continue;
            }

            $factories[$name] = match ($name) {
                'cloudflare' => static fn (): EdgeBlocklist => self::cloudflare($http, $values),
                'aws' => static fn (): EdgeBlocklist => self::aws($http, $values),
                'google' => static fn (): EdgeBlocklist => self::google($http, $values),
                default => static fn (): EdgeBlocklist => self::azure($http, $values),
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

    /**
     * @param  array<string, string>  $s
     */
    private static function cloudflare(EdgeHttp $http, #[SensitiveParameter] array $s): EdgeBlocklist
    {
        self::require($s, ['cloudflare_api_token', 'cloudflare_account_id', 'cloudflare_list_id'], 'The Cloudflare edge needs cloudflare_api_token, cloudflare_account_id and cloudflare_list_id.');

        return new CloudflareIpList($http, $s['cloudflare_account_id'], $s['cloudflare_list_id'], $s['cloudflare_api_token']);
    }

    /**
     * @param  array<string, string>  $s
     */
    private static function aws(EdgeHttp $http, #[SensitiveParameter] array $s): EdgeBlocklist
    {
        self::require($s, ['aws_access_key_id', 'aws_secret_access_key', 'aws_region'], 'The AWS WAF edge needs aws_access_key_id, aws_secret_access_key, aws_region and an IP set.');

        $scope = $s['aws_scope'] === '' ? AwsWafScope::Regional : AwsWafScope::tryFrom(strtoupper($s['aws_scope']));

        if ($scope === null) {
            throw new InvalidEdgeSetting('aws_scope must be REGIONAL or CLOUDFRONT.', 'aws_scope');
        }

        return new AwsWafIpSets(
            $http,
            $s['aws_access_key_id'],
            $s['aws_secret_access_key'],
            $s['aws_region'],
            $scope,
            self::optional($s['aws_ipv4_set_name']),
            self::optional($s['aws_ipv4_set_id']),
            self::optional($s['aws_ipv6_set_name']),
            self::optional($s['aws_ipv6_set_id']),
            self::optional($s['aws_session_token']),
        );
    }

    /**
     * @param  array<string, string>  $s
     */
    private static function google(EdgeHttp $http, #[SensitiveParameter] array $s): EdgeBlocklist
    {
        self::require($s, ['google_credentials'], 'The Google Cloud Armor edge needs google_credentials and an address group.');

        $key = $s['google_credentials'];

        if (! str_starts_with($key, '{')) {
            $key = is_file($key) && is_readable($key) ? (string) file_get_contents($key) : '';

            if ($key === '') {
                throw new InvalidEdgeSetting('google_credentials must be a service account\'s JSON key or the path of a readable file holding it.', 'google_credentials');
            }
        }

        return new GoogleAddressGroups(
            $http,
            new GoogleServiceAccount($key),
            self::optional($s['google_ipv4_group']),
            self::optional($s['google_ipv6_group']),
            self::optional($s['google_project_id']),
            $s['google_location'] === '' ? 'global' : $s['google_location'],
        );
    }

    /**
     * @param  array<string, string>  $s
     */
    private static function azure(EdgeHttp $http, #[SensitiveParameter] array $s): EdgeBlocklist
    {
        self::require(
            $s,
            ['azure_tenant_id', 'azure_client_id', 'azure_client_secret', 'azure_subscription_id', 'azure_resource_group', 'azure_policy_name'],
            'The Azure WAF edge needs azure_tenant_id, azure_client_id, azure_client_secret, azure_subscription_id, azure_resource_group and azure_policy_name.',
        );

        $type = $s['azure_policy_type'] === '' ? AzureWafPolicyType::FrontDoor : AzureWafPolicyType::tryFrom(strtolower($s['azure_policy_type']));

        if ($type === null) {
            throw new InvalidEdgeSetting('azure_policy_type must be front_door or application_gateway.', 'azure_policy_type');
        }

        $variable = $s['azure_match_variable'] === '' ? AzureMatchVariable::SocketAddr : AzureMatchVariable::tryFrom($s['azure_match_variable']);

        if ($variable === null) {
            throw new InvalidEdgeSetting('azure_match_variable must be SocketAddr or RemoteAddr.', 'azure_match_variable');
        }

        return new AzureWafPolicy(
            $http,
            new AzureClientCredentials($s['azure_tenant_id'], $s['azure_client_id'], $s['azure_client_secret']),
            $s['azure_subscription_id'],
            $s['azure_resource_group'],
            $s['azure_policy_name'],
            $type,
            $s['azure_rule_prefix'] === '' ? 'ShieldonBans' : $s['azure_rule_prefix'],
            self::number($s, 'azure_first_priority') ?? 90,
            self::number($s, 'azure_max_rules') ?? 10,
            self::number($s, 'azure_values_per_rule'),
            $variable,
            in_array(strtolower($s['azure_ipv6']), ['1', 'true', 'yes', 'on'], true),
        );
    }

    /**
     * @param  array<string, string>  $s
     * @param  list<string>  $keys
     *
     * @throws InvalidEdgeSetting naming the first key missing.
     */
    private static function require(#[SensitiveParameter] array $s, array $keys, string $message): void
    {
        foreach ($keys as $key) {
            if ($s[$key] === '') {
                throw new InvalidEdgeSetting($message, $key);
            }
        }
    }

    private static function optional(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, string>  $s
     *
     * @throws InvalidEdgeSetting when the setting is not a whole number.
     */
    private static function number(#[SensitiveParameter] array $s, string $key): ?int
    {
        if ($s[$key] === '') {
            return null;
        }

        if (preg_match('/^\d{1,9}\z/', $s[$key]) !== 1) {
            throw new InvalidEdgeSetting(sprintf('%s must be a whole number.', $key), $key);
        }

        return (int) $s[$key];
    }
}
