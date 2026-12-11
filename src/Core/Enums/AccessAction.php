<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What may be done to an AccessResource: the columns of the permission
 * matrix. Export, Sync and Test exist only where the resource has them
 * (logs:export, edge:sync, edge:test).
 */
enum AccessAction: string
{
    case View = 'view';

    case Create = 'create';

    case Update = 'update';

    case Delete = 'delete';

    case Export = 'export';

    case Sync = 'sync';

    case Test = 'test';
}
