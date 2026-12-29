<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wr\Core\Domain\InvoiceLine;
use Wr\Core\Domain\Quantity;

class InvoiceItem extends SyncModel
{
    protected $fillable = [
        'project_id', 'building_id', 'service_type_id', 'description', 'quantity', 'unit_price', 'position',
    ];

    protected $attributes = [
        'version' => 0,
        'quantity' => Quantity::ONE,
    ];

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'subtotal' => 'integer',
            'position' => 'integer',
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

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function toLine(): InvoiceLine
    {
        return new InvoiceLine($this->unit_price, $this->quantity);
    }
}
