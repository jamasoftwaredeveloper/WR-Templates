<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Illuminate\Support\Facades\DB;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\PaymentRules;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Payment;
use Wr\Core\Validation\OperationRules;
use Wr\Core\Validation\Validate;

final readonly class RecordPayment
{
    public function __construct(
        private PaymentRules $rules,
        private SettleInvoice $settle,
    ) {}

    /** Records a payment, or edits an existing one when $current is given. */
    public function handle(array $data, ?Payment $current = null, ?string $id = null): Payment
    {
        $valid = Validate::run($data, OperationRules::payment($current), $current);

        return DB::transaction(function () use ($valid, $current, $id): Payment {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($valid['invoice_id']);

            if ($invoice->paymentStatus->effect === StatusEffect::Canceled) {
                Validate::fail('invoice_id', __('wr::errors.canceled_invoice'));
            }

            try {
                $this->rules->assertCanPay(
                    $invoice->billing_date,
                    $invoice->total,
                    (int) $invoice->payments()->when($current, fn ($query) => $query->whereKeyNot($current->getKey()))->sum('amount'),
                    (int) $valid['amount'],
                );
            } catch (DomainRuleException $exception) {
                Validate::fail($exception->key === 'payment_requires_billing_date' ? 'invoice_id' : 'amount', $exception->translated());
            }

            $payment = $current ?? Payment::withId($id);
            $payment->fill($valid)->save();
            $this->settle->handle($invoice);

            return $payment;
        });
    }
}
