<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wr\Core\Validation\CatalogScope;

class SheetRow extends SyncModel
{
    protected $table = 'sheet_rows';

    protected $fillable = [
        'status_id', 'building_id', 'service_type_id', 'description', 'invoice_number',
        'po_status_id', 'po_number', 'submission_date', 'subtotal', 'follow_up_date',
        'estimate_number', 'comment', 'template_id',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('template', function (Builder $query): void {
            if ($id = CatalogScope::records()) {
                $query->where($query->getModel()->getTable().'.template_id', $id);
            }
        });

        static::creating(function (self $model): void {
            if ($model->template_id === null && CatalogScope::records()) {
                $model->template_id = CatalogScope::records();
            }
        });
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'submission_date' => 'immutable_date',
            'follow_up_date' => 'immutable_date',
            'subtotal' => 'integer',
            'tax_value' => 'integer',
            'total' => 'integer',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function poStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'po_status_id');
    }
}
