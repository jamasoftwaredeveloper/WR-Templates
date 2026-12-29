<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

/** Tax rates are integer thousandths of a percent: 8.875% is 8875. */
final class TaxRate
{
    public const FULL = 100_000;

    public static function fromPercent(string $percent): int
    {
        return self::assertValid(Decimal::parse($percent, 3));
    }

    public static function toPercent(int $rate): string
    {
        return rtrim(rtrim(Decimal::format($rate, 3), '0'), '.');
    }

    public static function assertValid(int $rate): int
    {
        if ($rate < 0 || $rate > self::FULL) {
            throw new DomainRuleException('invalid_tax_rate');
        }

        return $rate;
    }

    public static function apply(int $base, int $rate): int
    {
        return Decimal::multiply(Money::assertValid($base), self::assertValid($rate), self::FULL);
    }
}
