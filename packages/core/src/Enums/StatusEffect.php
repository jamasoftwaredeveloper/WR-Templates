<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

/** Business meaning of a status, independent of its editable name. */
enum StatusEffect: string
{
    use HasLabel;

    case Paid = 'paid';
    case Finished = 'finished';
    case Canceled = 'canceled';
    case InProgress = 'in_progress';
    case NotApplicable = 'not_applicable';
    case None = 'none';
}
