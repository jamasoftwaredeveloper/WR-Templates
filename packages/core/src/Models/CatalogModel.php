<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Wr\Core\Domain\NameNormalizer;
use Wr\Core\Validation\CatalogScope;

abstract class CatalogModel extends SyncModel
{
    protected $attributes = [
        'version' => 0,
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        if (static::class !== Role::class) {
            static::addGlobalScope('template', function (Builder $query): void {
                if ($id = CatalogScope::catalogs()) {
                    $query->where($query->getModel()->getTable().'.template_id', $id);
                }
            });

            static::creating(function (self $model): void {
                if ($model->getAttribute('template_id') === null && CatalogScope::catalogs()) {
                    $model->setAttribute('template_id', CatalogScope::catalogs());
                }
            });
        }

        static::saving(function (self $model): void {
            if ($model->isDirty('name')) {
                $model->name = NameNormalizer::clean((string) $model->name);
                $model->normalized_name = NameNormalizer::key($model->name);
            }
        });
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * References that keep this record from being deleted.
     *
     * @return array<class-string<SyncModel>, string>
     */
    abstract public function usageReferences(): array;

    public function isInUse(): bool
    {
        foreach ($this->usageReferences() as $model => $column) {
            if ($model::query()->where($column, $this->getKey())->exists()) {
                return true;
            }
        }

        return false;
    }
}
