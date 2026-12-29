<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeInterface;
use Wr\Core\Enums\ProfitSign;
use Wr\Core\Enums\StatusEffect;

final class InvoiceEvaluator
{
    public function __construct(
        private readonly InvoiceCalculator $calculator = new InvoiceCalculator,
        private readonly PaymentRules $payments = new PaymentRules,
    ) {}

    public function evaluate(InvoiceFacts $invoice, DateTimeInterface $today): InvoiceMetrics
    {
        $netProfit = $this->calculator->netProfit($invoice->subtotal, $invoice->discount, $invoice->costs);
        $isCanceled = $invoice->paymentEffect === StatusEffect::Canceled;
        $isPaid = ! $isCanceled && $invoice->paymentEffect === StatusEffect::Paid && $invoice->paymentDates !== [];
        $paidOn = $isPaid ? Days::latest($invoice->paymentDates) : null;

        $referenceDate = $invoice->paymentEffect === StatusEffect::NotApplicable
            ? null
            : ($invoice->billingDate ?? Days::earliest(array_map(fn (ProjectFacts $p) => $p->startDate, $invoice->projects)));

        return new InvoiceMetrics(
            netProfit: $netProfit,
            profitSign: ProfitSign::of($netProfit),
            costTotal: Money::sum(array_column($invoice->costs, 'amount')),
            balance: $isCanceled ? 0 : $this->payments->balance($invoice->total, $invoice->paidAmount),
            isPaid: $isPaid,
            isCanceled: $isCanceled,
            delayDays: $isPaid ? null : $this->delayDays($invoice, $today),
            daysToPay: $paidOn && $invoice->billingDate ? Days::between($invoice->billingDate, $paidOn) : null,
            paidOn: $paidOn,
            billingMonth: $referenceDate?->format('Y-m'),
            referenceDate: $referenceDate,
            certificatePendingDays: $this->certificatePendingDays($invoice, $today),
            missingInvoiceNumber: ! $isCanceled && ! $invoice->hasNumber() && $this->hasFinishedProject($invoice),
        );
    }

    private function delayDays(InvoiceFacts $invoice, DateTimeInterface $today): ?int
    {
        $from = match ($invoice->paymentEffect) {
            StatusEffect::Paid, StatusEffect::Canceled, StatusEffect::NotApplicable => null,
            StatusEffect::InProgress => Days::latest(array_map(fn (ProjectFacts $p) => $p->endDate, $invoice->projects)),
            default => $invoice->billingDate,
        };

        return $from ? Days::between($from, $today) : null;
    }

    private function certificatePendingDays(InvoiceFacts $invoice, DateTimeInterface $today): ?int
    {
        if (! $invoice->isTaxExempt
            || $invoice->billingDate === null
            || $invoice->paymentEffect === StatusEffect::Canceled
            || $invoice->certificateEffect === StatusEffect::Finished) {
            return null;
        }

        return Days::between($invoice->billingDate, $today);
    }

    private function hasFinishedProject(InvoiceFacts $invoice): bool
    {
        foreach ($invoice->projects as $project) {
            if ($project->effect === StatusEffect::Finished) {
                return true;
            }
        }

        return false;
    }
}
