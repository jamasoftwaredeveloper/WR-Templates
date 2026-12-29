<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

enum Outcome: string
{
    case Applied = 'applied';
    case Merged = 'merged';
    case Conflict = 'conflict';
    case Rejected = 'rejected';

    public function succeeded(): bool
    {
        return $this === self::Applied || $this === self::Merged;
    }
}
