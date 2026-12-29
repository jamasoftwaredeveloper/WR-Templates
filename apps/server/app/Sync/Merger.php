<?php

declare(strict_types=1);

namespace App\Sync;

use Wr\Core\Domain\Quantity;
use Wr\Core\Sync\Entity;
use Wr\Core\Validation\Validate;

/** Decides which client changes can be combined with newer server changes. */
final class Merger
{
    /**
     * @param  array<string, mixed>  $server  Current aggregate of the record.
     * @param  array<string, mixed>  $values  Fields the client changed.
     * @param  list<string>  $changedElsewhere  Units changed on the server since the client's base version.
     * @return array{values: array<string, mixed>, conflicts: list<string>}
     */
    public function merge(Entity $entity, array $server, array $values, array $changedElsewhere): array
    {
        $values = Validate::normalize($values);
        $apply = [];
        $conflicts = [];

        foreach ($values as $field => $value) {
            $unit = $entity->conflictUnit($field);
            $same = $this->canonical($field, $value) === $this->canonical($field, $server[$field] ?? null);

            if ($same) {
                continue;
            }

            if (in_array($unit, $changedElsewhere, true)) {
                $conflicts[$unit] = $unit;
            }

            $apply[$field] = $value;
        }

        return ['values' => $apply, 'conflicts' => array_values($conflicts)];
    }

    private function canonical(string $field, mixed $value): string
    {
        $value = match ($field) {
            'tax_ids' => is_array($value) ? $this->sorted($value) : $value,
            'items' => is_array($value) ? array_map($this->item(...), array_values($value)) : $value,
            'taxes' => is_array($value) ? $this->taxes($value) : $value,
            'discount' => $value ?? 0,
            default => $value,
        };

        return json_encode($this->scalarize($value), JSON_THROW_ON_ERROR);
    }

    private function item(mixed $item): mixed
    {
        if (! is_array($item)) {
            return $item;
        }

        return [
            'id' => $item['id'] ?? null,
            'project_id' => $item['project_id'] ?? null,
            'building_id' => $item['building_id'] ?? null,
            'service_type_id' => $item['service_type_id'] ?? null,
            'description' => $item['description'] ?? null,
            'quantity' => $item['quantity'] ?? Quantity::ONE,
            'unit_price' => $item['unit_price'] ?? null,
        ];
    }

    private function taxes(array $taxes): array
    {
        $normalized = array_map(function (mixed $tax): array {
            if (! is_array($tax)) {
                return ['invalid' => $tax];
            }

            // Catalog taxes are snapshotted by the server, so only the choice matters.
            return isset($tax['tax_id'])
                ? ['tax_id' => $tax['tax_id']]
                : ['name' => $tax['name'] ?? null, 'rate' => $tax['rate'] ?? null];
        }, array_values($taxes));

        usort($normalized, fn (array $a, array $b): int => json_encode($this->scalarize($a)) <=> json_encode($this->scalarize($b)));

        return $normalized;
    }

    private function sorted(array $values): array
    {
        sort($values);

        return array_values($values);
    }

    private function scalarize(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map($this->scalarize(...), $value),
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            default => $value,
        };
    }
}
