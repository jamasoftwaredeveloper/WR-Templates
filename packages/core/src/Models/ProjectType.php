<?php

declare(strict_types=1);

namespace Wr\Core\Models;

class ProjectType extends CatalogModel
{
    protected $fillable = ['name', 'is_active'];

    public function usageReferences(): array
    {
        return [Project::class => 'project_type_id'];
    }
}
