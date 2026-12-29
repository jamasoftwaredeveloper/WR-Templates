<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

final readonly class TaxDefinition
{
    public function __construct(
        public string $name,
        public int $rate,
        public ?string $taxId = null,
    ) {
        TaxRate::assertValid($rate);
    }
}
