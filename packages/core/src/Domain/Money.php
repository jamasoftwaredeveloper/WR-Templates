<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

/** Money is always handled as integer cents. */
final class Money
{
    public const SCALE = 2;

    /** One trillion dollars keeps every multiplication inside a 64-bit integer. */
    public const MAX = 100_000_000_000_000;

    public static function fromDecimal(string $value): int
    {
        return Decimal::parse($value, self::SCALE);
    }

    public static function toDecimal(int $cents): string
    {
        return Decimal::format($cents, self::SCALE);
    }

    public static function assertValid(int $cents): int
    {
        if ($cents < 0) {
            throw new DomainRuleException('negative_amount');
        }

        if ($cents > self::MAX) {
            throw new DomainRuleException('amount_out_of_range');
        }

        return $cents;
    }

    /** @param iterable<int> $amounts */
    public static function sum(iterable $amounts): int
    {
        $total = 0;

        foreach ($amounts as $amount) {
            $total = self::assertValid($total + self::assertValid($amount));
        }

        return $total;
    }
}
