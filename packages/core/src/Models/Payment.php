<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends SyncModel
{
    protected $fillable = ['invoice_id', 'paid_at', 'amount', 'payment_method_id', 'receipt_number'];

    protected function casts(): array
    {
        return [...parent::casts(), 'paid_at' => 'immutable_date', 'amount' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
