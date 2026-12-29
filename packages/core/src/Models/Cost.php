<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wr\Core\Enums\CostType;

class Cost extends SyncModel
{
    protected $fillable = ['invoice_id', 'project_id', 'type', 'amount', 'description', 'incurred_on'];

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'type' => CostType::class,
            'amount' => 'integer',
            'incurred_on' => 'immutable_date',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
