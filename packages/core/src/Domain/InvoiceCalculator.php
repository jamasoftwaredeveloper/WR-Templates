<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use Wr\Core\Enums\CostType;

final class InvoiceCalculator
{
    /**
     * @param  iterable<InvoiceLine>  $lines
     * @param  iterable<TaxDefinition>  $taxes
     */
    public function totals(iterable $lines, int $discount = 0, iterable $taxes = [], bool $applyTaxes = true): InvoiceTotals
    {
        $subtotal = Money::sum(array_map(fn (InvoiceLine $line): int => $line->subtotal(), [...$lines]));

        Money::assertValid($discount);

        if ($discount > $subtotal) {
            throw new DomainRuleException('discount_exceeds_subtotal');
        }

        $base = $subtotal - $discount;
        $applied = [];

        foreach ($taxes as $tax) {
            $applied[] = new AppliedTax(
                name: $tax->name,
                rate: $tax->rate,
                amount: $applyTaxes ? TaxRate::apply($base, $tax->rate) : 0,
                taxId: $tax->taxId,
            );
        }

        $taxTotal = Money::sum(array_map(fn (AppliedTax $tax): int => $tax->amount, $applied));

        return new InvoiceTotals($subtotal, $discount, $applied, $taxTotal, Money::assertValid($base + $taxTotal));
    }

    /** @param iterable<array{type: CostType, amount: int}> $costs */
    public function netProfit(int $subtotal, int $discount, iterable $costs): int
    {
        $employee = 0;
        $operative = 0;

        foreach ($costs as $cost) {
            $amount = Money::assertValid($cost['amount']);

            match ($cost['type']) {
                CostType::Employee => $employee += $amount,
                CostType::Operative => $operative += $amount,
            };
        }

        return Money::assertValid($subtotal) - Money::assertValid($discount) - $employee - $operative;
    }
}
