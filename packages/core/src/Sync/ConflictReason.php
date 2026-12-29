<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

enum ConflictReason: string
{
    case SameField = 'same_field';
    case FinancialBlock = 'financial_block';
    case EditedElsewhere = 'edited_elsewhere';
    case DeletedElsewhere = 'deleted_elsewhere';
    case Duplicate = 'duplicate';
    case Overpayment = 'overpayment';
}
