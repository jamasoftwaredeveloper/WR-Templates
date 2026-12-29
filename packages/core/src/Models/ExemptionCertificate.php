<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExemptionCertificate extends SyncModel
{
    protected $fillable = ['invoice_id', 'status_id', 'requested_on', 'received_on', 'reference'];

    protected function casts(): array
    {
        return [...parent::casts(), 'requested_on' => 'immutable_date', 'received_on' => 'immutable_date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }
}
