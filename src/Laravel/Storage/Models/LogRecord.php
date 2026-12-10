<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the logs table. Only EloquentLogRepository uses it; the
 * repository returns Shieldon\Core\Logs\LogEntry objects, never this model.
 *
 * @property int $id
 * @property string $ip
 * @property string $action
 * @property string|null $reason
 * @property string|null $detail
 * @property string $method
 * @property string $path
 * @property string $user_agent
 * @property int $occurred_at
 */
final class LogRecord extends Model
{
    public $timestamps = false;

    protected $table = 'shieldon_logs';

    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'occurred_at' => 'integer',
    ];
}
