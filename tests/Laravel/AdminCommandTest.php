<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Auth\Totp;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Console\AdminCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Run shieldon:admin with $stdin as its standard input.
 *
 * @param  array<string, mixed>  $arguments
 * @return array{int, string}
 */
function adminWithStdin(array $arguments, string $stdin): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $stdin);
    rewind($stream);

    $command = app(AdminCommand::class);
    $command->setLaravel(app());
    $input = new ArrayInput($arguments, $command->getDefinition());
    $input->setStream($stream);
    $input->setInteractive(false);
    $output = new BufferedOutput;

    return [$command->run($input, $output), $output->fetch()];
}

it('creates the first Owner with a password asked twice without echo', function () {
    $this->artisan('shieldon:admin', ['task' => 'create'])
        ->expectsQuestion('Username', 'admin')
        ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
        ->expectsQuestion('Password again', 'correct horse battery')
        ->expectsOutputToContain('The Owner "admin" is created.')
        ->doesntExpectOutputToContain('correct horse battery')
        ->assertSuccessful();

    expect($this->accounts->attempt('admin', 'correct horse battery')?->role)->toBe(Role::Owner);
});

it('refuses passwords that differ or are too short, and a username taken', function () {
    $this->artisan('shieldon:admin', ['task' => 'create', 'username' => 'admin'])
        ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
        ->expectsQuestion('Password again', 'another horse battery')
        ->expectsOutputToContain('The two passwords differ.')
        ->assertFailed();

    $this->artisan('shieldon:admin', ['task' => 'create', 'username' => 'admin'])
        ->expectsQuestion('Password (at least 12 characters)', 'short')
        ->expectsQuestion('Password again', 'short')
        ->expectsOutputToContain('A password has at least 12 characters.')
        ->assertFailed();

    $this->accounts->create('admin', '', 'correct horse battery', Role::Owner);

    $this->artisan('shieldon:admin', ['task' => 'create', 'username' => 'Admin'])
        ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
        ->expectsQuestion('Password again', 'correct horse battery')
        ->expectsOutputToContain('This username is taken.')
        ->assertFailed();

    expect($this->accounts->all())->toHaveCount(1);
});

it('reads the password from standard input for scripts', function () {
    [$status, $output] = adminWithStdin(['task' => 'create', 'username' => 'ops', '--role' => 'operator', '--name' => 'Ops team', '--password-stdin' => true], "a scripted password\n");

    expect($status)->toBe(Command::SUCCESS)
        ->and($output)->toContain('The Operator "ops" is created.')->not->toContain('a scripted password')
        ->and($this->accounts->attempt('ops', 'a scripted password')?->name)->toBe('Ops team');

    [$status, $output] = adminWithStdin(['task' => 'password', 'username' => 'ops', '--password-stdin' => true], '');

    expect($status)->toBe(Command::FAILURE)
        ->and($output)->toContain('A password has at least 12 characters.');
});

it('refuses a role, a task or a username it does not know', function (array $arguments, string $message) {
    $this->artisan('shieldon:admin', [...$arguments, '--no-interaction' => true])
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    [['task' => 'create', 'username' => 'x1', '--role' => 'root'], '--role must be owner, admin, operator or viewer.'],
    [['task' => 'promote'], 'Unknown task "promote"'],
    [['task' => 'create'], 'Give a username.'],
    [['task' => 'password'], 'Give a username.'],
    [['task' => 'delete', 'username' => 'nobody'], 'There is no account "nobody".'],
    [['task' => 'reset-2fa', 'username' => 'nobody'], 'There is no account "nobody".'],
]);

it('changes a password, which ends the account\'s sessions', function () {
    $this->accounts->create('admin', '', 'correct horse battery', Role::Owner);

    $this->artisan('shieldon:admin', ['task' => 'password', 'username' => 'admin'])
        ->expectsQuestion('Password (at least 12 characters)', 'a brand new password')
        ->expectsQuestion('Password again', 'a brand new password')
        ->expectsOutputToContain('The password of "admin" is changed')
        ->assertSuccessful();

    expect($this->accounts->attempt('admin', 'a brand new password'))->not->toBeNull();

    $this->artisan('shieldon:admin', ['task' => 'password', 'username' => 'admin'])
        ->expectsQuestion('Password (at least 12 characters)', 'a brand new password')
        ->expectsQuestion('Password again', 'not the same one')
        ->assertFailed();
});

it('deletes an account once asked, but never the last Owner', function () {
    $this->accounts->create('admin', '', 'correct horse battery', Role::Owner);
    $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);
    $ops = $this->accounts->create('ops', '', 'ops long password!', Role::Operator);
    [$key] = app(ApiKeys::class)->create($ops, 'ops key', Permissions::of(['rules:view']), 30);

    $this->artisan('shieldon:admin', ['task' => 'delete', 'username' => 'ops', '--force' => true])
        ->expectsOutputToContain('The account "ops" is deleted, and its 1 API key(s) revoked.')
        ->assertSuccessful();

    expect(DB::table('shieldon_api_keys')->count())->toBe(0)
        ->and(DB::table('shieldon_audit')->where('event', 'api_keys.delete')->value('target'))->toBe($key->prefix());

    $this->artisan('shieldon:admin', ['task' => 'delete', 'username' => 'viewer'])
        ->expectsConfirmation('Delete the account "viewer"?', 'no')
        ->expectsOutputToContain('Nothing was deleted.')
        ->assertFailed();

    $this->artisan('shieldon:admin', ['task' => 'delete', 'username' => 'viewer'])
        ->expectsConfirmation('Delete the account "viewer"?', 'yes')
        ->expectsOutputToContain('The account "viewer" is deleted.')
        ->assertSuccessful();

    $this->artisan('shieldon:admin', ['task' => 'delete', 'username' => 'admin', '--force' => true])
        ->expectsOutputToContain('The last Owner cannot be deleted')
        ->assertFailed();
});

it('lists the accounts, or says there are none yet', function () {
    $this->artisan('shieldon:admin', ['task' => 'list'])
        ->expectsOutputToContain('No accounts yet. Create the first Owner: php artisan shieldon:admin create')
        ->assertSuccessful();

    $admin = $this->accounts->create('admin', 'Ada', 'correct horse battery', Role::Owner);
    $this->accounts->create('ops', '', 'operator long password', Role::Operator, Role::Viewer->preset());
    $this->accounts->recordLogin($admin, '192.0.2.10');

    $this->artisan('shieldon:admin', ['task' => 'list'])
        ->expectsTable(['Username', 'Name', 'Role', '2FA', 'Last sign-in'], [
            ['admin', 'Ada', 'Owner', 'off', '2023-11-14 22:13 UTC from 192.0.2.10'],
            ['ops', 'ops', 'Operator (custom)', 'off', 'never'],
        ])
        ->assertSuccessful();
});

it('turns off the second factor of an account locked out', function () {
    $admin = $this->accounts->create('admin', '', 'correct horse battery', Role::Owner);
    $twoFactor = app(TwoFactor::class);
    $secret = $twoFactor->begin($admin)['secret'];
    $twoFactor->confirm($admin, Totp::code($secret, Carbon::now()->getTimestamp()));

    $this->artisan('shieldon:admin', ['task' => 'reset-2fa', 'username' => 'admin'])
        ->expectsOutputToContain('Two-factor authentication of "admin" is off')
        ->assertSuccessful();

    expect($this->accounts->find($admin->id)?->twoFactor)->toBeFalse();
});

describe('install', function () {
    beforeEach(function () {
        // Publishing is tested in CommandsTest; here it does nothing.
        Artisan::registerCommand(new class extends Command
        {
            /** @var string */
            protected $signature = 'vendor:publish {--tag=} {--force}';

            public function handle(): int
            {
                return self::SUCCESS;
            }
        });
    });

    it('offers to create the first Owner', function () {
        $this->artisan('shieldon:install')
            ->expectsConfirmation('Create the first Owner of the admin panel now?', 'yes')
            ->expectsQuestion('Username', 'admin')
            ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
            ->expectsQuestion('Password again', 'correct horse battery')
            ->doesntExpectOutputToContain('php artisan shieldon:admin create')
            ->assertSuccessful();

        expect($this->accounts->hasOwner())->toBeTrue();

        $this->artisan('shieldon:install')->doesntExpectOutputToContain('Create the first Owner')->assertSuccessful();
    });

    it('offers to run the migrations first', function () {
        Schema::drop('shieldon_users');
        Artisan::registerCommand(new class extends Command
        {
            /** @var string */
            protected $signature = 'migrate';

            public function handle(): int
            {
                Schema::create('shieldon_users', function (Blueprint $table): void {
                    $table->id();
                    $table->string('role');
                });

                return self::SUCCESS;
            }
        });

        $this->artisan('shieldon:install')
            ->expectsConfirmation('Run "php artisan migrate" now to create the Shieldon tables?', 'yes')
            ->expectsConfirmation('Create the first Owner of the admin panel now?', 'no')
            ->expectsOutputToContain('php artisan shieldon:admin create')
            ->assertSuccessful();
    });

    it('leaves the migrations to the user when asked to', function () {
        Schema::drop('shieldon_users');

        $this->artisan('shieldon:install')
            ->expectsConfirmation('Run "php artisan migrate" now to create the Shieldon tables?', 'no')
            ->expectsOutputToContain('php artisan shieldon:admin create')
            ->assertSuccessful();
    });
});
