<?php

declare(strict_types=1);

namespace App\Forms;

use Illuminate\Validation\ValidationException;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\Money;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Models\SyncModel;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\RecordSerializer;

/**
 * Describes a form and converts between what the user types and what the domain stores.
 * Field: ['name', 'type', 'options'?, 'required'?, 'default'?, 'live'?, 'wide'?, 'locked'?]
 */
final readonly class FormSchema
{
    /** @param list<array<string, mixed>> $fields */
    public function __construct(public Entity $entity, public array $fields) {}

    public function defaults(): array
    {
        $values = [];

        foreach ($this->fields as $field) {
            $values[$field['name']] = $field['default'] ?? match ($field['type']) {
                'checkbox' => false,
                'multi' => [],
                default => '',
            };
        }

        return $values;
    }

    public function fill(SyncModel $model): array
    {
        $stored = RecordSerializer::aggregate($this->entity, $model);
        $values = [];

        foreach ($this->fields as $field) {
            $value = $stored[$field['name']] ?? null;

            $values[$field['name']] = match ($field['type']) {
                'money' => $value === null || $value === '' ? '' : Money::toDecimal((int) $value),
                'percent' => TaxRate::toPercent((int) $value),
                'checkbox' => (bool) $value,
                'multi' => array_values($value ?? []),
                default => (string) ($value ?? ''),
            };
        }

        return $values;
    }

    /** @return array<string, mixed> */
    public function toDomain(array $input, bool $editing = false): array
    {
        $data = [];
        $errors = [];

        foreach ($this->fields as $field) {
            $name = $field['name'];

            if ($editing && ($field['locked'] ?? false)) {
                continue;
            }

            $value = $input[$name] ?? null;

            try {
                $data[$name] = match ($field['type']) {
                    'money' => self::blank($value) ? null : Money::fromDecimal((string) $value),
                    'percent' => self::blank($value) ? null : TaxRate::fromPercent((string) $value),
                    'checkbox' => (bool) $value,
                    'multi' => array_values(array_unique((array) $value)),
                    'number' => self::blank($value) ? ($field['default'] ?? null) : trim((string) $value),
                    default => self::blank($value) ? null : trim((string) $value),
                };
            } catch (DomainRuleException $exception) {
                $errors[$name] = $exception->translated();
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** @return array<string, string> */
    public function options(array $field, array $values, array $original = []): array
    {
        $options = $field['options'] ?? [];

        return is_callable($options) ? $options($values, $original) : $options;
    }

    public function visible(array $field, array $values): bool
    {
        return ! isset($field['when']) || ($field['when'])($values);
    }

    private static function blank(mixed $value): bool
    {
        return ! is_scalar($value) || trim((string) $value) === '';
    }
}
