<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:install
        {--force : Overwrite files published before}';

    /** @var string */
    protected $description = 'Publish the Shieldon config, migrations and panel assets';

    public function handle(): int
    {
        foreach (['shieldon-config', 'shieldon-migrations'] as $tag) {
            $status = $this->call('vendor:publish', ['--tag' => $tag, '--force' => (bool) $this->option('force')]);

            if ($status !== self::SUCCESS) {
                return $status;
            }
        }

        // The panel's built files hold no settings of the app: always bring
        // them up to date, or the panel would run an older build than the
        // API it calls.
        $status = $this->call('vendor:publish', ['--tag' => 'shieldon-assets', '--force' => true]);

        if ($status !== self::SUCCESS) {
            return $status;
        }

        $this->components->info('Shieldon is published. Next:');
        $this->components->bulletList([
            'Run "php artisan migrate" to create the Shieldon tables. The firewall reads them on every request, so do it before enabling the middleware.',
            'Add the "shieldon" middleware to your routes or the "web" group.',
            'Run "php artisan shieldon:doctor" to check the setup.',
            'Schedule "shieldon:prune" daily, and run a queue worker for the logs and notifications.',
            'Define the "viewShieldon" gate to open the admin panel outside the local environment.',
        ]);

        return self::SUCCESS;
    }
}
