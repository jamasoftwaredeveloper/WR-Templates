<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;

class Status extends CatalogModel
{
    protected $fillable = ['scope', 'name', 'color', 'effect', 'position', 'is_active'];

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'scope' => StatusScope::class,
            'effect' => StatusEffect::class,
            'position' => 'integer',
        ];
    }

    public function scopeWithin(Builder $query, StatusScope $scope): void
    {
        $query->where('scope', $scope->value);
    }

    public static function withEffect(StatusScope $scope, StatusEffect $effect): self
    {
        return self::query()->active()->within($scope)->where('effect', $effect->value)
            ->orderBy('position')->orderBy('id')->first()
            ?? throw new DomainRuleException('missing_status', ['scope' => $scope->value, 'effect' => $effect->value]);
    }

    public function isLastOfEffect(): bool
    {
        return ! self::query()->active()->within($this->scope)
            ->where('effect', $this->effect->value)
            ->whereKeyNot($this->getKey())
            ->exists();
    }

    public function isRequired(): bool
    {
        return $this->scope === StatusScope::Payment
            && in_array($this->effect, [StatusEffect::Paid, StatusEffect::None], true)
            && $this->isLastOfEffect();
    }

    public function usageReferences(): array
    {
        return [
            Project::class => 'status_id',
            Invoice::class => 'payment_status_id',
            ExemptionCertificate::class => 'status_id',
            SheetRow::class => 'status_id',
        ];
    }

    public function isInUse(): bool
    {
        return parent::isInUse()
            || Project::query()->where(fn (Builder $query) => $query
                ->where('payment_status_id', $this->getKey())
                ->orWhere('certificate_status_id', $this->getKey()))->exists()
            || SheetRow::query()->where('po_status_id', $this->getKey())->exists()
            || Invoice::query()
                ->where(fn (Builder $query) => $query
                    ->where('po_status_id', $this->getKey())
                    ->orWhere('status_before_paid_id', $this->getKey()))
                ->exists();
    }
}
