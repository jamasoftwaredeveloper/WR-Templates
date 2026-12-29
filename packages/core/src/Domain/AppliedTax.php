<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

final readonly class AppliedTax
{
    public function __construct(
        public string $name,
        public int $rate,
        public int $amount,
        public ?string $taxId = null,
    ) {}
}
