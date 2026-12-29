<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Wr\Core\Domain\PaymentRules;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Status;

/** Keeps the payment status aligned with the payments actually recorded. */
final readonly class SettleInvoice
{
    public function __construct(private PaymentRules $payments) {}

    public function handle(Invoice $invoice): void
    {
        $status = Status::query()->findOrFail($invoice->payment_status_id);
        $paid = (int) $invoice->payments()->sum('amount');
        $settled = $this->payments->isSettled((int) $invoice->total, $paid);

        if ($status->effect === StatusEffect::Canceled) {
            return;
        }

        if ($settled && $status->effect !== StatusEffect::Paid) {
            $invoice->forceFill([
                'status_before_paid_id' => $status->getKey(),
                'payment_status_id' => Status::withEffect(StatusScope::Payment, StatusEffect::Paid)->getKey(),
            ]);
        } elseif (! $settled && $status->effect === StatusEffect::Paid) {
            $invoice->forceFill([
                'payment_status_id' => $this->previousStatus($invoice)->getKey(),
                'status_before_paid_id' => null,
            ]);
        }

        if ($invoice->isDirty()) {
            $invoice->save();
        }
    }

    private function previousStatus(Invoice $invoice): Status
    {
        $previous = $invoice->status_before_paid_id
            ? Status::query()->active()->find($invoice->status_before_paid_id)
            : null;

        return $previous ?? Status::withEffect(StatusScope::Payment, StatusEffect::None);
    }
}
