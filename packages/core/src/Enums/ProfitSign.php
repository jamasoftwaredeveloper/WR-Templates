<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum ProfitSign: string
{
    use HasLabel;

    case Positive = 'positive';
    case Negative = 'negative';

    public static function of(int $profit): self
    {
        return $profit > 0 ? self::Positive : self::Negative;
    }
}
