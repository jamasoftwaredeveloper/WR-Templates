<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum RetirementOutcome: string
{
    use HasLabel;

    case Deactivated = 'deactivated';
    case Deleted = 'deleted';
}
