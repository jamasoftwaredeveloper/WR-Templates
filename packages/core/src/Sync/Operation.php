<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

enum Operation: string
{
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    /** Brings back a record deleted elsewhere and applies the given changes. */
    case Restore = 'restore';
}
