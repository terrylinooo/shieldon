<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\ServiceProvider;

final class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:install
        {--force : Overwrite files published before}';

    /** @var string */
    protected $description = 'Publish the Shieldon config, migrations and panel assets';

    public function handle(): int
    {
        $tags = ['shieldon-config', 'shieldon-migrations'];

        // The panel's built assets ship from phase 5 on; publish them when present.
        if (ServiceProvider::pathsToPublish(null, 'shieldon-assets') !== []) {
            $tags[] = 'shieldon-assets';
        }

        foreach ($tags as $tag) {
            $status = $this->call('vendor:publish', ['--tag' => $tag, '--force' => (bool) $this->option('force')]);

            if ($status !== self::SUCCESS) {
                return $status;
            }
        }

        $this->components->info('Shieldon is published. Next:');
        $this->components->bulletList([
            'Run "php artisan migrate" to create the Shieldon tables. The firewall reads them on every request, so do it before enabling the middleware.',
            'Add the "shieldon" middleware to your routes or the "web" group.',
            'Run "php artisan shieldon:doctor" to check the setup.',
            'Schedule "shieldon:prune" daily, and run a queue worker for the logs and notifications.',
        ]);

        return self::SUCCESS;
    }
}
