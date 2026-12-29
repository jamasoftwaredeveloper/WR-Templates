<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeImmutable;
use Wr\Core\Enums\CostType;
use Wr\Core\Enums\StatusEffect;

/** Everything the domain needs to evaluate an invoice. */
final readonly class InvoiceFacts
{
    /**
     * @param  list<array{type: CostType, amount: int}>  $costs
     * @param  list<ProjectFacts>  $projects
     * @param  list<DateTimeImmutable>  $paymentDates
     */
    public function __construct(
        public ?string $companyId = null,
        public ?string $number = null,
        public StatusEffect $paymentEffect = StatusEffect::None,
        public ?DateTimeImmutable $billingDate = null,
        public int $subtotal = 0,
        public int $discount = 0,
        public int $taxTotal = 0,
        public int $total = 0,
        public int $paidAmount = 0,
        public array $paymentDates = [],
        public array $costs = [],
        public array $projects = [],
        public bool $isTaxExempt = false,
        public ?StatusEffect $certificateEffect = null,
        public ?string $id = null,
    ) {}

    public function hasNumber(): bool
    {
        return $this->number !== null && trim($this->number) !== '';
    }
}
