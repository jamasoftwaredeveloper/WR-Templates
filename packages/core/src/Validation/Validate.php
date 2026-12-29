<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class Validate
{
    /**
     * @param  array<string, mixed>|callable(array<string, mixed>): array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public static function run(array $data, array|callable $rules, ?Model $current = null): array
    {
        $data = self::normalize([...self::snapshot($current), ...$data]);
        $rules = is_array($rules) ? $rules : $rules($data);

        return Validator::make($data, $rules)->validate();
    }

    /** Current values of a record in the shape the rules expect. */
    public static function snapshot(?Model $model): array
    {
        if ($model === null) {
            return [];
        }

        $values = [];

        foreach ($model->getFillable() as $attribute) {
            $values[$attribute] = $model->getAttribute($attribute);
        }

        return self::normalize($values);
    }

    public static function normalize(array $data): array
    {
        array_walk_recursive($data, function (mixed &$value): void {
            $value = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                is_string($value) && trim($value) === '' => null,
                is_string($value) => trim($value),
                default => $value,
            };
        });

        return $data;
    }

    /** Adapts a domain error into a field-level validation error. */
    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
