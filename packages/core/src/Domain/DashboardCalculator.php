<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeInterface;
use Wr\Core\Enums\StatusEffect;

final class DashboardCalculator
{
    public function __construct(private readonly InvoiceEvaluator $evaluator = new InvoiceEvaluator) {}

    /**
     * Canceled invoices are always excluded. Date filters use the billing date,
     * falling back to the project start date.
     *
     * @param  iterable<InvoiceFacts>  $invoices
     * @param  int  $overdueAfterDays  An invoice is overdue when its delay exceeds this value.
     */
    public function calculate(
        iterable $invoices,
        DateTimeInterface $today,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
        ?string $companyId = null,
        int $overdueAfterDays = 0,
    ): Dashboard {
        $from = $from ? Days::date($from) : null;
        $to = $to ? Days::date($to) : null;

        $count = $revenue = $tax = $collected = $pending = $pendingCount = $costs = $profit = 0;
        $overdue = [];
        $monthly = [];

        foreach ($invoices as $invoice) {
            if ($invoice->paymentEffect === StatusEffect::Canceled
                || ($companyId !== null && $invoice->companyId !== $companyId)) {
                continue;
            }

            $metrics = $this->evaluator->evaluate($invoice, $today);
            $date = $metrics->referenceDate;

            if (($from || $to) && ($date === null || ($from && $date < $from) || ($to && $date > $to))) {
                continue;
            }

            $income = $invoice->subtotal - $invoice->discount;
            $count++;
            $revenue += $income;
            $tax += $invoice->taxTotal;
            $collected += $invoice->paidAmount;
            $costs += $metrics->costTotal;
            $profit += $metrics->netProfit;

            if (! $metrics->isPaid && $invoice->paymentEffect !== StatusEffect::NotApplicable && $metrics->balance > 0) {
                $pending += $metrics->balance;
                $pendingCount++;
            }

            if ($metrics->delayDays !== null && $metrics->delayDays > $overdueAfterDays) {
                $overdue[] = ['invoice' => $invoice, 'metrics' => $metrics];
            }

            if ($metrics->billingMonth !== null) {
                $month = $monthly[$metrics->billingMonth] ?? ['revenue' => 0, 'netProfit' => 0];
                $monthly[$metrics->billingMonth] = [
                    'revenue' => $month['revenue'] + $income,
                    'netProfit' => $month['netProfit'] + $metrics->netProfit,
                ];
            }
        }

        usort($overdue, fn (array $a, array $b): int => $b['metrics']->delayDays <=> $a['metrics']->delayDays);
        ksort($monthly);

        return new Dashboard($count, $revenue, $tax, $collected, $pending, $pendingCount, $costs, $profit, $overdue, $monthly);
    }
}
