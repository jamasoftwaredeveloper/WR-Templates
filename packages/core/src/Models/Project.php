<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Wr\Core\Domain\Days;
use Wr\Core\Domain\ProjectFacts;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Validation\CatalogScope;

class Project extends SyncModel
{
    protected $fillable = [
        'company_id', 'building_id', 'project_type_id', 'service_type_id', 'status_id',
        'payment_status_id', 'description', 'estimate_number', 'start_date', 'end_date',
        'invoice_number', 'billing_date', 'subtotal', 'employer_payment', 'operative_cost',
        'payment_date', 'payment_method_id', 'receipt_number', 'is_tax_exempt',
        'certificate_status_id', 'template_id',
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
            'item_number' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'billing_date' => 'immutable_date',
            'payment_date' => 'immutable_date',
            'subtotal' => 'integer',
            'tax_value' => 'integer',
            'total' => 'integer',
            'employer_payment' => 'integer',
            'operative_cost' => 'integer',
            'net_income' => 'integer',
            'is_tax_exempt' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function projectType(): BelongsTo
    {
        return $this->belongsTo(ProjectType::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function paymentStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'payment_status_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function certificateStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'certificate_status_id');
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function toFacts(): ProjectFacts
    {
        return new ProjectFacts(
            effect: $this->status?->effect ?? StatusEffect::None,
            startDate: $this->start_date ? Days::date($this->start_date) : null,
            endDate: $this->end_date ? Days::date($this->end_date) : null,
            id: $this->getKey(),
        );
    }
}
