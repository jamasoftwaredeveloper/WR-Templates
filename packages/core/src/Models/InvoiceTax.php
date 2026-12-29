<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wr\Core\Domain\TaxDefinition;

/** Snapshot of a tax as it was when applied to the invoice. */
class InvoiceTax extends SyncModel
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [...parent::casts(), 'rate' => 'integer', 'amount' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    public function toDefinition(): TaxDefinition
    {
        return new TaxDefinition($this->name, $this->rate, $this->tax_id);
    }
}
