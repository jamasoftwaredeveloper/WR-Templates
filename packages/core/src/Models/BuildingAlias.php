<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wr\Core\Domain\NameNormalizer;

class BuildingAlias extends SyncModel
{
    protected $fillable = ['building_id', 'alias'];

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            if ($model->isDirty('alias')) {
                $model->alias = NameNormalizer::clean((string) $model->alias);
                $model->normalized_alias = NameNormalizer::key($model->alias);
            }
        });
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }
}
