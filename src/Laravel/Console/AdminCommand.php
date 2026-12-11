<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Audit\AuditedValues;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\AccountException;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Enums\AuditEvent;
use Symfony\Component\Console\Input\StreamableInputInterface;

/**
 * The panel's accounts from the command line: the only way to create the
 * first Owner, and the way back in after a lost password or phone.
 *
 * Passwords are asked for without echo, or read from standard input with
 * --password-stdin (for scripts); they are never shown or logged. Each
 * change goes into the audit log, by "artisan shieldon:admin".
 */
final class AdminCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:admin
        {task : create, password, delete, list or reset-2fa}
        {username? : The account\'s username}
        {--name= : The display name (create)}
        {--role=owner : owner, admin, operator or viewer (create)}
        {--password-stdin : Read the password from standard input instead of asking}
        {--force : Delete without asking}';

    /** @var string */
    protected $description = 'Manage the admin panel\'s accounts: create, password, delete, list or reset-2fa';

    private AuditTrail $audit;

    public function handle(Accounts $accounts, TwoFactor $twoFactor, AuditTrail $audit): int
    {
        $this->audit = $audit;
        $task = $this->argument('task');
        $task = is_string($task) ? $task : '';

        try {
            return match ($task) {
                'create' => $this->create($accounts),
                'password' => $this->password($accounts),
                'delete' => $this->delete($accounts),
                'list' => $this->list($accounts),
                'reset-2fa' => $this->resetTwoFactor($accounts, $twoFactor),
                default => $this->refuse(sprintf('Unknown task "%s": use create, password, delete, list or reset-2fa.', $task)),
            };
        } catch (AccountException $e) {
            return $this->refuse($e->getMessage());
        }
    }

    private function create(Accounts $accounts): int
    {
        $role = $this->option('role');
        $role = Role::tryFrom(is_string($role) ? $role : '');

        if ($role === null) {
            return $this->refuse('--role must be owner, admin, operator or viewer.');
        }

        $username = $this->username();

        if ($username === null) {
            return $this->refuse('Give a username.');
        }

        $password = $this->newPassword();

        if ($password === null) {
            return self::FAILURE;
        }

        $name = $this->option('name');
        $account = $accounts->create($username, is_string($name) ? $name : '', $password, $role);
        $this->record(AuditEvent::UserCreated, $account, after: AuditedValues::account($account));

        $this->components->info(sprintf('The %s "%s" is created. Sign in at the panel\'s /login page.', $role->name, $account->username));

        return self::SUCCESS;
    }

    private function password(Accounts $accounts): int
    {
        $account = $this->find($accounts);

        if ($account === null) {
            return self::FAILURE;
        }

        $password = $this->newPassword();

        if ($password === null) {
            return self::FAILURE;
        }

        $accounts->setPassword($account, $password);
        $this->record(AuditEvent::UserPasswordSet, $account);
        $this->components->info(sprintf('The password of "%s" is changed; its sessions have ended.', $account->username));

        return self::SUCCESS;
    }

    private function delete(Accounts $accounts): int
    {
        $account = $this->find($accounts);

        if ($account === null) {
            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm(sprintf('Delete the account "%s"?', $account->username))) {
            $this->components->warn('Nothing was deleted.');

            return self::FAILURE;
        }

        $revoked = $accounts->delete($account);
        $this->record(AuditEvent::UserDeleted, $account, before: AuditedValues::account($account));

        foreach ($revoked as $key) {
            $this->audit->console('shieldon:admin', AuditEvent::ApiKeyRevoked, $key->prefix(), AuditedValues::apiKey($key));
        }

        $this->components->info($revoked === []
            ? sprintf('The account "%s" is deleted.', $account->username)
            : sprintf('The account "%s" is deleted, and its %d API key(s) revoked.', $account->username, count($revoked)));

        return self::SUCCESS;
    }

    private function list(Accounts $accounts): int
    {
        $rows = [];
        $zone = new DateTimeZone(date_default_timezone_get());

        foreach ($accounts->all() as $account) {
            $rows[] = [
                $account->username,
                $account->name,
                $account->role->name.($account->isCustom() ? ' (custom)' : ''),
                $account->twoFactor ? 'on' : 'off',
                $account->lastLoginAt === null
                    ? 'never'
                    : (new DateTimeImmutable)->setTimestamp($account->lastLoginAt)->setTimezone($zone)->format('Y-m-d H:i T').' from '.$account->lastLoginIp,
            ];
        }

        if ($rows === []) {
            $this->components->warn('No accounts yet. Create the first Owner: php artisan shieldon:admin create');

            return self::SUCCESS;
        }

        $this->table(['Username', 'Name', 'Role', '2FA', 'Last sign-in'], $rows);

        return self::SUCCESS;
    }

    private function resetTwoFactor(Accounts $accounts, TwoFactor $twoFactor): int
    {
        $account = $this->find($accounts);

        if ($account === null) {
            return self::FAILURE;
        }

        $twoFactor->disable($account);
        $this->record(AuditEvent::UserTwoFactorReset, $account, ['two_factor' => $account->twoFactor], ['two_factor' => false]);
        $this->components->info(sprintf('Two-factor authentication of "%s" is off; it can sign in with its password and set it up again.', $account->username));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function record(AuditEvent $event, Account $account, ?array $before = null, ?array $after = null): void
    {
        $this->audit->console('shieldon:admin', $event, $account->username, $before, $after);
    }

    private function find(Accounts $accounts): ?Account
    {
        $username = $this->username();
        $account = $username === null ? null : $accounts->findByUsername($username);

        if ($account === null) {
            $this->components->error($username === null ? 'Give a username.' : sprintf('There is no account "%s".', $username));
        }

        return $account;
    }

    private function username(): ?string
    {
        $username = $this->argument('username');

        if (! is_string($username) || trim($username) === '') {
            $username = $this->input->isInteractive() ? $this->ask('Username') : null;
        }

        return is_string($username) && trim($username) !== '' ? trim($username) : null;
    }

    /**
     * The new password, from standard input or asked twice without echo.
     */
    private function newPassword(): ?string
    {
        if ($this->option('password-stdin')) {
            $stream = $this->input instanceof StreamableInputInterface ? $this->input->getStream() : null;
            $line = fgets($stream ?? STDIN);
            $password = $line === false ? '' : rtrim($line, "\r\n");
        } else {
            $password = (string) $this->secret(sprintf('Password (at least %d characters)', Accounts::MIN_PASSWORD));

            if ($password !== '' && $password !== (string) $this->secret('Password again')) {
                $this->components->error('The two passwords differ.');

                return null;
            }
        }

        try {
            Accounts::assertPassword($password);
        } catch (AccountException $e) {
            $this->components->error($e->getMessage());

            return null;
        }

        return $password;
    }

    private function refuse(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
