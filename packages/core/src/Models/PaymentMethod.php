<?php

declare(strict_types=1);

namespace Wr\Core\Models;

class PaymentMethod extends CatalogModel
{
    protected $fillable = ['name', 'is_active'];

    public function usageReferences(): array
    {
        return [
            Payment::class => 'payment_method_id',
            Project::class => 'payment_method_id',
        ];
    }
}
