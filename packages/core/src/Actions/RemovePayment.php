<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Illuminate\Support\Facades\DB;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Payment;

final readonly class RemovePayment
{
    public function __construct(private SettleInvoice $settle) {}

    public function handle(Payment $payment): Invoice
    {
        return DB::transaction(function () use ($payment): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $payment->delete();
            $this->settle->handle($invoice);

            return $invoice->fresh('paymentStatus');
        });
    }
}
