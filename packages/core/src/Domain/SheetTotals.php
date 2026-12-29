<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

/** Totals that the Excel sheets calculate from the typed amounts. */
final class SheetTotals
{
    public const TAX_RATE = 8875;

    /** @return array{tax_value: ?int, total: ?int, net_income: ?int} */
    public static function forProject(?int $subtotal, bool $taxExempt, int $employerPayment, int $operativeCost): array
    {
        if ($subtotal === null) {
            return ['tax_value' => null, 'total' => null, 'net_income' => null];
        }

        $tax = $taxExempt ? 0 : TaxRate::apply($subtotal, self::TAX_RATE);

        return [
            'tax_value' => $tax,
            'total' => $subtotal + $tax,
            'net_income' => $subtotal - $employerPayment - $operativeCost,
        ];
    }

    /** @return array{tax_value: ?int, total: ?int} */
    public static function forRow(?int $subtotal): array
    {
        if ($subtotal === null) {
            return ['tax_value' => null, 'total' => null];
        }

        $tax = TaxRate::apply($subtotal, self::TAX_RATE);

        return ['tax_value' => $tax, 'total' => $subtotal + $tax];
    }
}
