<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

final readonly class Dashboard
{
    /**
     * @param  array<string, array{revenue: int, netProfit: int}>  $monthly
     * @param  list<array{invoice: InvoiceFacts, metrics: InvoiceMetrics}>  $overdue
     */
    public function __construct(
        public int $invoiceCount,
        public int $revenue,
        public int $taxTotal,
        public int $collected,
        public int $pendingAmount,
        public int $pendingCount,
        public int $costTotal,
        public int $netProfit,
        public array $overdue,
        public array $monthly,
    ) {}
}
