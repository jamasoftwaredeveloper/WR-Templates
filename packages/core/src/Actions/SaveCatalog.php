<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Building;
use Wr\Core\Models\BuildingAlias;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\Company;
use Wr\Core\Models\CompanyTax;
use Wr\Core\Models\PaymentMethod;
use Wr\Core\Models\ProjectType;
use Wr\Core\Models\Role;
use Wr\Core\Models\RolePermission;
use Wr\Core\Models\ServiceType;
use Wr\Core\Models\Status;
use Wr\Core\Models\SyncModel;
use Wr\Core\Models\Tax;
use Wr\Core\Validation\CatalogRules;
use Wr\Core\Validation\Validate;

final class SaveCatalog
{
    private const SIMPLE = [ProjectType::class, ServiceType::class, PaymentMethod::class];

    /** @param class-string<CatalogModel>|CatalogModel $target */
    public function handle(string|CatalogModel $target, array $data, ?string $id = null): CatalogModel
    {
        [$class, $current] = is_string($target) ? [$target, null] : [$target::class, $target];

        if ($current !== null) {
            $data = $this->withLinks($current, $data);
        }

        $valid = match ($class) {
            Company::class => Validate::run($data, CatalogRules::company($current), $current),
            Tax::class => Validate::run($data, CatalogRules::tax($current), $current),
            Building::class => Validate::run($data, CatalogRules::building($current), $current),
            Status::class => Validate::run($data, fn (array $all): array => CatalogRules::status($all, $current), $current),
            AlertRule::class => Validate::run($data, fn (array $all): array => CatalogRules::alertRule($all, $current), $current),
            Role::class => Validate::run($data, CatalogRules::role($current), $current),
            default => in_array($class, self::SIMPLE, true)
                ? Validate::run($data, CatalogRules::simple($class, $current), $current)
                : throw new InvalidArgumentException("Unsupported catalog [{$class}]."),
        };

        if ($current instanceof Status) {
            $this->guardRequiredStatus($current, $valid);
        }

        if ($current instanceof Role && $current->is_system && $current->key === DefaultRole::SuperAdmin->value) {
            Validate::fail('key', __('wr::errors.locked_role'));
        }

        return DB::transaction(function () use ($class, $current, $valid, $id): CatalogModel {
            $model = $current ?? $class::withId($id);
            $model->fill(Arr::except($valid, ['tax_ids', 'permissions']))->save();

            if ($model instanceof Company) {
                $this->syncLinks($model->companyTaxes()->get(), $valid['tax_ids'], fn (CompanyTax $l) => $l->tax_id,
                    fn (string $id) => $model->companyTaxes()->create(['tax_id' => $id]));
            }

            if ($model instanceof Role) {
                $this->syncLinks($model->permissions()->get(), $valid['permissions'], fn (RolePermission $p) => $p->permission->value,
                    fn (string $permission) => $model->permissions()->create(['permission' => $permission]));
            }

            return $model->refresh();
        });
    }

    public function alias(array $data, ?BuildingAlias $current = null, ?string $id = null): BuildingAlias
    {
        $valid = Validate::run($data, CatalogRules::buildingAlias($current), $current);
        $alias = $current ?? BuildingAlias::withId($id);
        $alias->fill($valid)->save();

        return $alias;
    }

    /** Partial updates of companies and roles keep their current links. */
    private function withLinks(CatalogModel $model, array $data): array
    {
        return match (true) {
            $model instanceof Company => ['tax_ids' => $model->companyTaxes()->pluck('tax_id')->all(), ...$data],
            $model instanceof Role => ['permissions' => $model->permissions()->get()->map(fn (RolePermission $p) => $p->permission->value)->all(), ...$data],
            default => $data,
        };
    }

    private function guardRequiredStatus(Status $status, array $valid): void
    {
        $losesEffect = $valid['effect'] !== $status->effect->value || ! (bool) ($valid['is_active'] ?? true);

        if ($losesEffect && $status->isRequired()) {
            Validate::fail('effect', __('wr::errors.required_status'));
        }
    }

    private function syncLinks(iterable $existing, array $wanted, callable $keyOf, callable $create): void
    {
        $wanted = array_flip($wanted);

        /** @var SyncModel $link */
        foreach ($existing as $link) {
            $key = $keyOf($link);

            if (isset($wanted[$key])) {
                unset($wanted[$key]);
            } else {
                $link->delete();
            }
        }

        foreach (array_keys($wanted) as $key) {
            $create((string) $key);
        }
    }
}
