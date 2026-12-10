<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Settings\LegacyConfig;
use Shieldon\Laravel\Shieldon;

/**
 * Moves what a 2.x config.json says into the settings edited at run time
 * (the ones the panel edits), and lists what has to be done by hand.
 *
 * The settings are stored in one change through UpdateSettings, so they are
 * checked together and either all stored or none. Run it again after
 * editing the file: it stores the same values again.
 */
final class MigrateConfigCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:migrate-config
        {path : The 2.x config.json}
        {--dry-run : Show what would change without storing anything}';

    /** @var string */
    protected $description = 'Convert a Shieldon 2.x config.json into 3.x settings';

    public function handle(Shieldon $shieldon, SettingsSchema $schema): int
    {
        $path = $this->argument('path');
        $path = is_string($path) ? $path : '';
        $json = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        if ($json === false) {
            $this->components->error(sprintf('Cannot read "%s".', $path));

            return self::FAILURE;
        }

        try {
            $legacy = LegacyConfig::fromJson($json, $schema);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $settings = $legacy->settings();

        if ($settings === []) {
            $this->components->info('Nothing in the file maps to a 3.x setting.');
        } else {
            $this->table(['Setting', 'Value'], array_map(
                static fn (string $key, mixed $value): array => [$key, (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
                array_keys($settings), $settings,
            ));
        }

        if ($legacy->notes() !== []) {
            $this->components->warn('To do by hand:');
            $this->components->bulletList($legacy->notes());
        }

        if ($settings === []) {
            return self::SUCCESS;
        }

        if ($this->option('dry-run') === true) {
            $this->components->info('Dry run: nothing was stored.');

            return self::SUCCESS;
        }

        try {
            $shieldon->updateSettings($settings);
        } catch (InvalidArgumentException $e) {
            $this->components->error('Nothing was stored. '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Stored %d %s. They replace config/shieldon.php until forgotten in the panel.',
            count($settings), count($settings) === 1 ? 'setting' : 'settings',
        ));

        return self::SUCCESS;
    }
}
