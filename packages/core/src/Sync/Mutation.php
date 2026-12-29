<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

/**
 * A change made on a device.
 * Create carries every value in $values; update and restore carry only the fields that changed.
 */
final readonly class Mutation
{
    /** @param array<string, mixed> $values */
    public function __construct(
        public string $mutationId,
        public Entity $entity,
        public string $id,
        public Operation $operation,
        public int $baseVersion = 0,
        public array $values = [],
        public ?string $resolvesConflict = null,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        return new self(
            mutationId: strtolower($payload['mutation_id']),
            entity: Entity::from($payload['entity']),
            id: strtolower($payload['id']),
            operation: Operation::from($payload['operation']),
            baseVersion: (int) ($payload['base_version'] ?? 0),
            values: $payload['values'] ?? [],
            resolvesConflict: isset($payload['resolves_conflict']) ? strtolower($payload['resolves_conflict']) : null,
        );
    }

    public function toArray(): array
    {
        return [
            'mutation_id' => $this->mutationId,
            'entity' => $this->entity->value,
            'id' => $this->id,
            'operation' => $this->operation->value,
            'base_version' => $this->baseVersion,
            'values' => $this->values,
            'resolves_conflict' => $this->resolvesConflict,
        ];
    }

    public function withBaseVersion(int $version): self
    {
        return new self($this->mutationId, $this->entity, $this->id, $this->operation, $version, $this->values, $this->resolvesConflict);
    }

    public function target(): string
    {
        return $this->entity->value.':'.$this->id;
    }

    /**
     * Keeps the client's order, except that a record is created before anything that references it.
     *
     * @param  list<self>  $mutations
     * @return list<self>
     */
    public static function ordered(array $mutations): array
    {
        $creations = [];

        foreach ($mutations as $index => $mutation) {
            if ($mutation->operation === Operation::Create) {
                $creations[$mutation->id] ??= $index;
            }
        }

        $ordered = [];
        $visited = [];
        $visit = function (int $index) use (&$visit, &$ordered, &$visited, $mutations, $creations): void {
            if (isset($visited[$index])) {
                return;
            }

            $visited[$index] = true;
            $mutation = $mutations[$index];

            foreach ($mutation->references() as $reference) {
                if (isset($creations[$reference])) {
                    $visit($creations[$reference]);
                }
            }

            $ordered[] = $mutation;
        };

        foreach (array_keys($mutations) as $index) {
            $visit($index);
        }

        return $ordered;
    }

    /** @return list<string> */
    private function references(): array
    {
        $references = $this->operation === Operation::Create ? [] : [$this->id];

        $values = $this->values;
        array_walk_recursive($values, function (mixed $value, string|int $key) use (&$references): void {
            if (is_string($value) && (str_ends_with((string) $key, '_id') || is_int($key))) {
                $references[] = strtolower($value);
            }
        });

        return $references;
    }
}
