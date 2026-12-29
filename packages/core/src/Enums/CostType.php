<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum CostType: string
{
    use HasLabel;

    case Employee = 'employee';
    case Operative = 'operative';
}
