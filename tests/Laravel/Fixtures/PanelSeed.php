<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use DateTimeImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Carbon;
use RuntimeException;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Auth\RecoveryCodes;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\ApprovalStatus;
use Shieldon\Laravel\Enums\AuditActorType;
use Shieldon\Laravel\Storage\AccountStore;
use Shieldon\Laravel\Storage\ApiKeyStore;
use Shieldon\Laravel\Storage\ApprovalStore;
use Shieldon\Laravel\Storage\AuditStore;

/**
 * Loads contracts/panel/seed.json, the sample data the panel's golden
 * cases run against, into the stores the Laravel panel reads: what a
 * port does with the same file for its own stores.
 *
 * Each record goes in through the store that keeps it, at the time the
 * seed gives it (the clock is moved there for the stores that take the
 * time from it), and the clock is left at the seed's "now". The sample
 * passwords are plaintext in the file and hashed here, with the app's
 * own hasher, as a port hashes them with its own.
 */
final class PanelSeed
{
    public const FILE = __DIR__.'/../../../contracts/panel/seed.json';

    /**
     * The seed, decoded.
     *
     * @return array<string, mixed>
     */
    public static function data(): array
    {
        /** @var array<string, mixed> $seed */
        $seed = json_decode((string) file_get_contents(self::FILE), true, flags: JSON_THROW_ON_ERROR);

        return $seed;
    }

    /**
     * The seed's frozen instant.
     */
    public static function now(): DateTimeImmutable
    {
        return self::time((string) self::data()['now']);
    }

    /**
     * Loads every section into the stores, then sets the clock to "now".
     *
     * @param  array<string, mixed>|null  $seed  The seed; the file when null.
     */
    public static function load(?array $seed = null): void
    {
        $seed ??= self::data();

        self::users($seed['users']);
        app(TwoFactorPolicy::class)->put(array_map(Role::from(...), $seed['two_factor_policy']), self::time($seed['now'])->getTimestamp());
        self::rules($seed['rules']);
        self::logs($seed['logs']);
        self::audit($seed['audit']);
        self::apiKeys($seed['api_keys']);
        self::approvals($seed['approvals']);
        self::components($seed['components']);
        self::settings($seed['settings'], $seed['pipeline'], $seed['now']);
        self::edge($seed['edge']);

        if ($seed['logo'] !== null) {
            throw new RuntimeException('The seed has no logo: the panel starts with Shieldon\'s own.');
        }

        Carbon::setTestNow(Carbon::instance(self::time($seed['now'])));
    }

    /**
     * An ISO 8601 time of the seed.
     */
    public static function time(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }

    private static function at(?string $iso): ?int
    {
        return $iso === null ? null : self::time($iso)->getTimestamp();
    }

    private static function clock(string $iso): void
    {
        Carbon::setTestNow(Carbon::instance(self::time($iso)));
    }

    /**
     * @param  list<array<string, mixed>>  $users
     */
    private static function users(array $users): void
    {
        $store = app(AccountStore::class);
        $hasher = app(Hasher::class);
        $box = app(SecretBox::class);

        foreach ($users as $user) {
            $role = Role::from($user['role']);
            $id = $store->insert([
                'username' => $user['username'],
                'name' => $user['name'],
                'password' => $hasher->make($user['password']),
                'role' => $role,
                'permissions' => $role->grant($user['permissions'] === null ? null : Permissions::of($user['permissions'])),
            ], (int) self::at($user['created_at']));

            self::same($user['id'], $id, 'user');

            $twoFactor = $user['two_factor'];

            if ($twoFactor !== null) {
                $store->setTwoFactor($id, [
                    'secret' => $box->seal($twoFactor['secret']),
                    'confirmed_at' => self::at($twoFactor['confirmed_at']),
                    'recovery' => $twoFactor['confirmed_at'] === null ? null : RecoveryCodes::hashAll($twoFactor['recovery_codes']),
                    'last_step' => null,
                ], (int) self::at($user['updated_at']));
            }

            $store->setTwoFactor($id, [], (int) self::at($user['updated_at']));

            if ($user['last_login_at'] !== null) {
                $store->recordLogin($id, (int) self::at($user['last_login_at']), $user['last_login_ip']);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    private static function rules(array $rules): void
    {
        $repository = app(RuleRepository::class);

        foreach ($rules as $rule) {
            $repository->save(new Rule(
                $rule['ip'],
                RuleType::from($rule['type']),
                Reason::from($rule['reason']),
                self::time($rule['created_at']),
                $rule['expires_at'] === null ? null : self::time($rule['expires_at']),
                $rule['attempts'],
                $rule['last_attempt_at'] === null ? null : self::time($rule['last_attempt_at']),
            ));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $logs
     */
    private static function logs(array $logs): void
    {
        $repository = app(LogRepository::class);

        foreach ($logs as $index => $log) {
            self::same($index + 1, $log['id'], 'log entry');

            $repository->append(new LogEntry(
                $log['ip'],
                Action::from($log['action']),
                $log['reason'] === null ? null : Reason::from($log['reason']),
                self::time($log['occurred_at']),
                $log['detail'],
                $log['method'],
                $log['path'],
                $log['user_agent'],
            ));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private static function audit(array $entries): void
    {
        $store = app(AuditStore::class);

        foreach ($entries as $entry) {
            $id = $store->add(
                new AuditActor(AuditActorType::from($entry['actor']['type']), $entry['actor']['id'], $entry['actor']['name']),
                $entry['event'],
                $entry['resource'],
                $entry['target'],
                $entry['before'],
                $entry['after'],
                $entry['ip'],
                $entry['user_agent'],
                (int) self::at($entry['created_at']),
            );

            self::same($entry['id'], $id, 'audit entry');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $keys
     */
    private static function apiKeys(array $keys): void
    {
        $store = app(ApiKeyStore::class);

        foreach ($keys as $key) {
            $stored = $store->insert([
                'key_id' => $key['key_id'],
                'name' => $key['name'],
                'user_id' => $key['user_id'],
                'secret_hash' => hash('sha256', $key['secret']),
                'scopes' => Permissions::of($key['scopes']),
                'allowed_ips' => $key['allowed_ips'],
                'rate_limit' => $key['rate_limit'],
                'expires_at' => self::at($key['expires_at']),
                'requires_approval' => $key['requires_approval'],
                'bans_per_hour' => $key['bans_per_hour'],
            ], (int) self::at($key['created_at']));

            self::same($key['id'], $stored->id, 'API key');

            if ($key['last_used_at'] !== null) {
                $store->touch($stored->id, (int) self::at($key['last_used_at']), $key['last_used_ip']);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $approvals
     */
    private static function approvals(array $approvals): void
    {
        $store = app(ApprovalStore::class);
        $apiKeys = app(ApiKeyStore::class);

        foreach ($approvals as $approval) {
            $key = $apiKeys->find($approval['api_key_id']) ?? throw new RuntimeException('An approval names an API key the seed has not.');
            $created = $store->create(
                $key,
                AgentWrite::from($approval['tool']),
                $approval['arguments'],
                $approval['note'],
                $approval['ip'],
                $approval['user_agent'],
                (int) self::at($approval['created_at']),
                (int) self::at($approval['expires_at']),
            );

            self::same($approval['id'], $created->id, 'approval');

            $status = ApprovalStatus::from($approval['status']);

            if ($status === ApprovalStatus::Pending) {
                continue;
            }

            $decider = $approval['decided_by'];
            $store->decide($created->id, $status, new AuditActor(AuditActorType::Account, $decider['id'], $decider['name']), (int) self::at($approval['decided_at']));

            if ($approval['result'] !== null) {
                $store->finish($created->id, $status, $approval['result']);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $components
     */
    private static function components(array $components): void
    {
        $repository = app(ComponentRepository::class);

        foreach ($components as $component) {
            self::clock($component['created_at']);
            $stored = $repository->add(Component::fromArray($component));

            self::same($component['id'], $stored->id, 'component');
        }
    }

    /**
     * The settings and the pipeline's order and switches, which are settings
     * too; stored as the panel stores them, secrets sealed.
     *
     * @param  array<string, mixed>  $settings
     * @param  array{order: list<string>, enabled: list<string>, disabled: list<string>}  $pipeline
     */
    private static function settings(array $settings, array $pipeline, string $now): void
    {
        self::clock($now);

        app(UpdateSettings::class)([
            ...$settings,
            'pipeline.order' => $pipeline['order'],
            'pipeline.enabled' => $pipeline['enabled'],
            'pipeline.disabled' => $pipeline['disabled'],
        ]);
    }

    /**
     * What the last edge sync recorded; the provider's own list is the
     * fake provider's (PanelCaseRunner).
     *
     * @param  array<string, mixed>  $edge
     */
    private static function edge(array $edge): void
    {
        $repository = app(EdgeStateRepository::class);

        foreach ($edge['syncs'] as $sync) {
            $repository->record(new EdgeSyncResult(
                $sync['name'],
                $sync['provider'],
                false,
                added: $sync['added'],
                removed: $sync['removed'],
                unchanged: $sync['unchanged'],
                excluded: $sync['excluded'],
                overCap: $sync['over_cap'],
                duplicates: $sync['duplicates'],
                error: $sync['error'],
                held: $sync['held'],
            ), self::time($sync['synced_at']));
        }
    }

    private static function same(int $expected, int $actual, string $what): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf('The seed gives a %s id %d, the store gave it %d: ids are in order from 1.', $what, $expected, $actual));
        }
    }
}
