<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Wr\Core\Domain\NameNormalizer;

class Building extends CatalogModel
{
    protected $fillable = ['company_id', 'name', 'address', 'is_active'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(BuildingAlias::class);
    }

    public static function findByName(string $name): ?self
    {
        $key = NameNormalizer::key($name);

        return self::query()->where('normalized_name', $key)->first()
            ?? BuildingAlias::query()->where('normalized_alias', $key)->first()?->building;
    }

    public function usageReferences(): array
    {
        return [
            Project::class => 'building_id',
            SheetRow::class => 'building_id',
            InvoiceItem::class => 'building_id',
        ];
    }
}
