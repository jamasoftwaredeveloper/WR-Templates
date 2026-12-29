<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Wr\Core\Domain\Money;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Role;

final class Fields
{
    public const DATE = 'date_format:Y-m-d';

    public const COLOR = 'regex:/^#[0-9a-fA-F]{6}$/';

    /** @return list<mixed> */
    public static function name(string $model, ?string $ignoreId = null, array $where = []): array
    {
        $query = $model::query()->where($where);

        if (CatalogScope::catalogs() !== null && $model !== Role::class) {
            $query->where('template_id', CatalogScope::catalogs());
        }

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        return ['bail', 'required', 'string', 'max:255', new UniqueName($query)];
    }

    /** @return list<string> */
    public static function money(int $min = 0): array
    {
        return ['required', 'integer', "min:{$min}", 'max:'.Money::MAX];
    }

    /** @return list<mixed> */
    public static function amount(): array
    {
        return ['nullable', 'integer', 'min:0', 'max:'.Money::MAX];
    }

    /** @return list<mixed> */
    public static function ref(string $table, bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'uuid', self::exists($table)];
    }

    /**
     * Inactive catalog entries stay valid only when the record already uses them.
     *
     * @return list<mixed>
     */
    public static function catalog(string $table, bool $required = true, ?string $currentId = null): array
    {
        $rule = self::exists($table)->where(function ($query) use ($currentId): void {
            $query->where(function ($query) use ($currentId): void {
                $query->where('is_active', true);

                if ($currentId !== null) {
                    $query->orWhere('id', $currentId);
                }
            });
        });

        return [$required ? 'required' : 'nullable', 'uuid', $rule];
    }

    /** @return list<mixed> */
    public static function status(StatusScope $scope, bool $required = true, ?string $currentId = null): array
    {
        [$presence, $uuid, $exists] = self::catalog('statuses', $required, $currentId);

        return [$presence, $uuid, $exists->where('scope', $scope->value)];
    }

    public static function exists(string $table): Exists
    {
        $rule = Rule::exists($table, 'id')->whereNull('deleted_at');

        if (CatalogScope::catalogs() !== null && in_array($table, [
            'companies', 'taxes', 'buildings', 'project_types', 'service_types',
            'payment_methods', 'statuses', 'alert_rules',
        ], true)) {
            $rule->where('template_id', CatalogScope::catalogs());
        }

        if (CatalogScope::records() !== null && in_array($table, ['projects', 'invoices', 'sheet_rows'], true)) {
            $rule->where('template_id', CatalogScope::records());
        }

        return $rule;
    }

    /** @return list<mixed> */
    public static function text(int $max = 255, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
    }

    /** Date that cannot fall before another optional date of the same payload. */
    public static function dateFrom(array $data, string $start): array
    {
        $from = $data[$start] ?? null;

        return [
            'bail', 'nullable', self::DATE,
            function (string $attribute, mixed $value, Closure $fail) use ($from): void {
                if (is_string($from) && $value < $from) {
                    $fail(__('wr::errors.end_before_start'));
                }
            },
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function withCatalogDefaults(array $rules): array
    {
        return [...$rules, 'is_active' => ['sometimes', 'boolean']];
    }
}
