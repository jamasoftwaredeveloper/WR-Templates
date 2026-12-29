<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use DateTimeInterface;
use Wr\Core\Domain\Dashboard;
use Wr\Core\Domain\DashboardCalculator;
use Wr\Core\Models\Invoice;

final readonly class BuildDashboard
{
    public function __construct(private DashboardCalculator $calculator) {}

    public function handle(?DateTimeInterface $from = null, ?DateTimeInterface $to = null, ?string $companyId = null): Dashboard
    {
        $facts = Invoice::query()
            ->with(Invoice::FACT_RELATIONS)
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->lazyById(200)
            ->map(fn (Invoice $invoice) => $invoice->toFacts());

        return $this->calculator->calculate($facts, now(config('wr.timezone')), $from, $to, $companyId);
    }
}
