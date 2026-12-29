<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

/** Quantities are stored as integer thousandths. */
final class Quantity
{
    public const ONE = 1000;

    public const MAX = 1_000_000_000;

    public static function fromDecimal(string $value): int
    {
        return self::assertValid(Decimal::parse($value, 3));
    }

    public static function toDecimal(int $quantity): string
    {
        return rtrim(rtrim(Decimal::format($quantity, 3), '0'), '.');
    }

    public static function assertValid(int $quantity): int
    {
        if ($quantity <= 0 || $quantity > self::MAX) {
            throw new DomainRuleException('invalid_quantity');
        }

        return $quantity;
    }
}
