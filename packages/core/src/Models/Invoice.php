<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Wr\Core\Domain\Days;
use Wr\Core\Domain\InvoiceEvaluator;
use Wr\Core\Domain\InvoiceFacts;
use Wr\Core\Domain\InvoiceMetrics;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Validation\CatalogScope;

/** Computed totals are written only by the invoice actions. */
class Invoice extends SyncModel
{
    public const FACT_RELATIONS = [
        'paymentStatus', 'items.project.status', 'costs.project.status',
        'payments', 'certificate.status',
    ];

    protected $fillable = [
        'company_id', 'number', 'payment_status_id', 'billing_date', 'submission_date',
        'po_status_id', 'po_number', 'charges_tax', 'is_tax_exempt', 'discount', 'comment', 'template_id',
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
            'billing_date' => 'immutable_date',
            'submission_date' => 'immutable_date',
            'charges_tax' => 'boolean',
            'is_tax_exempt' => 'boolean',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'tax_total' => 'integer',
            'total' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function paymentStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'payment_status_id');
    }

    public function statusBeforePaid(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_before_paid_id');
    }

    public function poStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'po_status_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('position')->orderBy('id');
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(InvoiceTax::class)->orderBy('id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(Cost::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(ExemptionCertificate::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function appliesTaxes(): bool
    {
        return $this->charges_tax && ! $this->is_tax_exempt;
    }

    public function paidAmount(): int
    {
        return (int) $this->payments->sum('amount');
    }

    /** @return Collection<int, Project> */
    public function relatedProjects(): Collection
    {
        return $this->items->pluck('project')
            ->concat($this->costs->pluck('project'))
            ->filter()
            ->unique(fn (Project $project) => $project->getKey())
            ->values();
    }

    public function toFacts(): InvoiceFacts
    {
        $this->loadMissing(self::FACT_RELATIONS);

        return new InvoiceFacts(
            companyId: $this->company_id,
            number: $this->number,
            paymentEffect: $this->paymentStatus?->effect ?? StatusEffect::None,
            billingDate: $this->billing_date ? Days::date($this->billing_date) : null,
            subtotal: $this->subtotal,
            discount: $this->discount,
            taxTotal: $this->tax_total,
            total: $this->total,
            paidAmount: $this->paidAmount(),
            paymentDates: $this->payments->map(fn (Payment $payment) => Days::date($payment->paid_at))->values()->all(),
            costs: $this->costs->map(fn (Cost $cost): array => ['type' => $cost->type, 'amount' => $cost->amount])->values()->all(),
            projects: $this->relatedProjects()->map(fn (Project $project) => $project->toFacts())->all(),
            isTaxExempt: $this->is_tax_exempt,
            certificateEffect: $this->certificate?->status?->effect,
            id: $this->getKey(),
        );
    }

    public function metrics(DateTimeInterface $today): InvoiceMetrics
    {
        return (new InvoiceEvaluator)->evaluate($this->toFacts(), $today);
    }
}
