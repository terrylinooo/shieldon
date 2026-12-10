<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the rules table. Only EloquentRuleRepository uses it; the
 * repository returns Shieldon\Core\Rules\Rule objects, never this model.
 *
 * @property string $ip
 * @property string $type
 * @property string $reason
 * @property int $created_at
 * @property int|null $expires_at
 * @property int $attempts
 * @property int|null $last_attempt_at
 */
final class RuleRecord extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'shieldon_rules';

    protected $primaryKey = 'ip';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'created_at' => 'integer',
        'expires_at' => 'integer',
        'attempts' => 'integer',
        'last_attempt_at' => 'integer',
    ];
}
