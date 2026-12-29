<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeImmutable;
use Wr\Core\Enums\ProfitSign;

final readonly class InvoiceMetrics
{
    public function __construct(
        public int $netProfit,
        public ProfitSign $profitSign,
        public int $costTotal,
        public int $balance,
        public bool $isPaid,
        public bool $isCanceled,
        public ?int $delayDays,
        public ?int $daysToPay,
        public ?DateTimeImmutable $paidOn,
        public ?string $billingMonth,
        public ?DateTimeImmutable $referenceDate,
        public ?int $certificatePendingDays,
        public bool $missingInvoiceNumber,
    ) {}
}
