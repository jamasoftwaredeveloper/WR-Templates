<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

final readonly class InvoiceLine
{
    public function __construct(
        public int $unitPrice,
        public int $quantity = Quantity::ONE,
    ) {
        Money::assertValid($unitPrice);
        Quantity::assertValid($quantity);
    }

    public function subtotal(): int
    {
        return Money::assertValid(Decimal::multiply($this->unitPrice, $this->quantity, Quantity::ONE));
    }
}
