<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Wr\Core\Domain\TaxDefinition;

class Tax extends CatalogModel
{
    protected $fillable = ['name', 'rate', 'is_active'];

    protected function casts(): array
    {
        return [...parent::casts(), 'rate' => 'integer'];
    }

    public function toDefinition(): TaxDefinition
    {
        return new TaxDefinition($this->name, $this->rate, $this->getKey());
    }

    public function usageReferences(): array
    {
        return [
            CompanyTax::class => 'tax_id',
            InvoiceTax::class => 'tax_id',
        ];
    }
}
