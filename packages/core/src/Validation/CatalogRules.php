<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

use Closure;
use Illuminate\Validation\Rule;
use Wr\Core\Domain\NameNormalizer;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Building;
use Wr\Core\Models\BuildingAlias;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\Company;
use Wr\Core\Models\Role;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;
use Wr\Core\Validation\CatalogScope;

final class CatalogRules
{
    /** @return array<string, list<mixed>> */
    public static function simple(string $model, ?CatalogModel $current = null): array
    {
        return Fields::withCatalogDefaults(['name' => Fields::name($model, $current?->getKey())]);
    }

    public static function company(?Company $current = null): array
    {
        $currentTaxes = $current?->companyTaxes()->pluck('tax_id')->all() ?? [];

        return Fields::withCatalogDefaults([
            'name' => Fields::name(Company::class, $current?->getKey()),
            'contact' => Fields::text(),
            'address' => Fields::text(500),
            'charges_tax' => ['required', 'boolean'],
            'tax_ids' => ['present', 'array'],
            'tax_ids.*' => ['required', 'uuid', 'distinct', Fields::exists('taxes')->where(
                fn ($query) => $query->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $currentTaxes)),
            )],
        ]);
    }

    public static function tax(?Tax $current = null): array
    {
        return [...self::simple(Tax::class, $current), 'rate' => ['required', 'integer', 'min:0', 'max:'.TaxRate::FULL]];
    }

    public static function building(?Building $current = null): array
    {
        $name = Fields::name(Building::class, $current?->getKey());
        $name[] = function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            $query = BuildingAlias::query()->where('normalized_alias', NameNormalizer::key((string) $value));

            if (CatalogScope::catalogs() !== null) {
                $query->whereHas('building', fn ($building) => $building->where('template_id', CatalogScope::catalogs()));
            }

            if ($current) {
                $query->where('building_id', '!=', $current->getKey());
            }

            if ($query->exists()) {
                $fail(__('wr::errors.duplicate_name'));
            }
        };

        return Fields::withCatalogDefaults([
            'company_id' => Fields::catalog('companies', false, $current?->company_id),
            'name' => $name,
            'address' => Fields::text(500),
        ]);
    }

    public static function buildingAlias(?BuildingAlias $current = null): array
    {
        $aliases = BuildingAlias::query();

        if (CatalogScope::catalogs() !== null) {
            $aliases->whereHas('building', fn ($query) => $query->where('template_id', CatalogScope::catalogs()));
        }

        if ($current) {
            $aliases->whereKeyNot($current->getKey());
        }

        return [
            'building_id' => Fields::ref('buildings'),
            'alias' => [
                'bail', 'required', 'string', 'max:255',
                new UniqueName($aliases, 'normalized_alias'),
                new UniqueName(Building::query()),
            ],
        ];
    }

    public static function status(array $data, ?Status $current = null): array
    {
        $scope = StatusScope::tryFrom(is_string($data['scope'] ?? null) ? $data['scope'] : '');
        $allowed = $scope?->allowedEffects() ?? StatusEffect::cases();

        return Fields::withCatalogDefaults([
            'scope' => ['required', Rule::enum(StatusScope::class), $current ? Rule::in([$current->scope->value]) : 'string'],
            'name' => Fields::name(Status::class, $current?->getKey(), ['scope' => $scope?->value]),
            'color' => ['nullable', Fields::COLOR],
            'effect' => ['required', Rule::in(array_map(fn (StatusEffect $effect) => $effect->value, $allowed))],
            'position' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    public static function alertRule(array $data, ?AlertRule $current = null): array
    {
        $kind = AlertKind::tryFrom(is_string($data['kind'] ?? null) ? $data['kind'] : '');

        return [
            ...self::simple(AlertRule::class, $current),
            'kind' => ['required', Rule::enum(AlertKind::class)],
            'threshold_days' => [$kind?->usesThreshold() ? 'required' : 'nullable', 'integer', 'min:0', 'max:3650'],
            'color' => ['required', Fields::COLOR],
            'severity' => ['required', Rule::enum(AlertSeverity::class)],
        ];
    }

    public static function role(?Role $current = null): array
    {
        return Fields::withCatalogDefaults([
            'name' => Fields::name(Role::class, $current?->getKey()),
            'key' => [
                'required', 'string', 'max:50', 'alpha_dash',
                Rule::unique('roles', 'key')->ignore($current?->getKey())->whereNull('deleted_at'),
                ...($current?->is_system ? [Rule::in([$current->key])] : []),
            ],
            'rank' => $current?->is_system
                ? ['required', 'integer', Rule::in([$current->rank])]
                : ['required', 'integer', 'min:1', 'max:99'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['required', 'distinct', Rule::enum(Permission::class)],
        ]);
    }
}
