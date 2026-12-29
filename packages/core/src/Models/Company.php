<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends CatalogModel
{
    protected $fillable = ['name', 'contact', 'address', 'charges_tax', 'is_active'];

    protected function casts(): array
    {
        return [...parent::casts(), 'charges_tax' => 'boolean'];
    }

    public function companyTaxes(): HasMany
    {
        return $this->hasMany(CompanyTax::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    public function usageReferences(): array
    {
        return [
            Project::class => 'company_id',
            Invoice::class => 'company_id',
            Building::class => 'company_id',
        ];
    }
}
