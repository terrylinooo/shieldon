<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the settings table: a key and its JSON value. Only
 * EloquentSettingsRepository uses it.
 *
 * @property string $name
 * @property string $value
 */
final class SettingRecord extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'shieldon_settings';

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    protected $guarded = [];
}
