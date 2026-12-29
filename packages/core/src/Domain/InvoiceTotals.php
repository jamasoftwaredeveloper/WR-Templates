<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

final readonly class InvoiceTotals
{
    /** @param list<AppliedTax> $taxes */
    public function __construct(
        public int $subtotal,
        public int $discount,
        public array $taxes,
        public int $taxTotal,
        public int $total,
    ) {}

    public function taxableBase(): int
    {
        return $this->subtotal - $this->discount;
    }
}
