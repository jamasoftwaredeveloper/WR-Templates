<?php

declare(strict_types=1);

namespace Wr\Core\Models;

class ServiceType extends CatalogModel
{
    protected $fillable = ['name', 'is_active'];

    public function usageReferences(): array
    {
        return [
            Project::class => 'service_type_id',
            SheetRow::class => 'service_type_id',
            InvoiceItem::class => 'service_type_id',
        ];
    }
}
