<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Shieldon\Laravel\Auth\Accounts;
use Throwable;

final class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:install
        {--force : Overwrite files published before}';

    /** @var string */
    protected $description = 'Publish the Shieldon config and panel assets';

    public function handle(Accounts $accounts): int
    {
        // The migrations are not published: "php artisan migrate" runs the
        // package's own, so an upgrade brings its new ones.
        $status = $this->call('vendor:publish', ['--tag' => 'shieldon-config', '--force' => (bool) $this->option('force')]);

        if ($status !== self::SUCCESS) {
            return $status;
        }

        // The panel's built files hold no settings of the app: always bring
        // them up to date, or the panel would run an older build than the
        // API it calls.
        $status = $this->call('vendor:publish', ['--tag' => 'shieldon-assets', '--force' => true]);

        if ($status !== self::SUCCESS) {
            return $status;
        }

        $owner = $this->input->isInteractive() ? $this->offerOwner($accounts) : $this->hasOwner($accounts);

        $this->components->info('Shieldon is published. Next:');
        $this->components->bulletList(array_values(array_filter([
            'Run "php artisan migrate" to create the Shieldon tables. The firewall reads them on every request, so do it before enabling the middleware.',
            $owner === true ? null : 'Create the first Owner of the admin panel: "php artisan shieldon:admin create". No one can sign in until then.',
            'Add the "shieldon" middleware to your routes or the "web" group.',
            'Run "php artisan shieldon:doctor" to check the setup.',
            'Schedule "shieldon:prune" daily, and run a queue worker for the logs and notifications.',
        ])));

        return self::SUCCESS;
    }

    /**
     * Offer to run the migrations and create the first Owner, which only
     * Artisan can do. Whether there is an Owner afterwards; null when the
     * tables are not there.
     */
    private function offerOwner(Accounts $accounts): ?bool
    {
        $owner = $this->hasOwner($accounts);

        if ($owner === null && $this->confirm('Run "php artisan migrate" now to create the Shieldon tables?', true)) {
            $this->call('migrate');
            $owner = $this->hasOwner($accounts);
        }

        if ($owner === false && $this->confirm('Create the first Owner of the admin panel now?', true)) {
            $this->call('shieldon:admin', ['task' => 'create']);
            $owner = $this->hasOwner($accounts);
        }

        return $owner;
    }

    private function hasOwner(Accounts $accounts): ?bool
    {
        try {
            return $accounts->hasOwner();
        } catch (Throwable) {
            return null;
        }
    }
}
