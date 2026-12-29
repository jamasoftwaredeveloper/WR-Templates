<?php

declare(strict_types=1);

namespace App\Sync;

use Illuminate\Database\Eloquent\Model;
use Wr\Core\Domain\NameNormalizer;
use Wr\Core\Models\Building;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\EntityGroup;
use Wr\Core\Validation\Validate;

/** Finds the existing record behind a failed uniqueness check. */
final class DuplicateFinder
{
    /** @return array{field: string, record: Model}|null */
    public function find(Entity $entity, string $id, array $values): ?array
    {
        $values = Validate::normalize($values);
        $model = $entity->model();
        $text = fn (string $field): ?string => is_string($values[$field] ?? null) ? $values[$field] : null;

        [$field, $record] = match (true) {
            $entity === Entity::BuildingAliases => ['alias', $text('alias') ? Building::findByName($text('alias')) : null],
            $entity === Entity::Buildings => ['name', $text('name') ? Building::findByName($text('name')) : null],
            $entity->group() === EntityGroup::Catalog => ['name', $text('name')
                ? $model::query()->where('normalized_name', NameNormalizer::key($text('name')))
                    ->when($entity === Entity::Statuses, fn ($query) => $query->where('scope', $text('scope')))
                    ->first()
                : null],
            $entity === Entity::Invoices => ['number', $text('number') ? $model::query()->where('number', $text('number'))->first() : null],
            $entity === Entity::ExemptionCertificates => ['invoice_id', $text('invoice_id')
                ? $model::query()->where('invoice_id', $text('invoice_id'))->first()
                : null],
            default => [null, null],
        };

        if ($record === null || $record->getKey() === $id) {
            return null;
        }

        return ['field' => $field, 'record' => $record];
    }
}
