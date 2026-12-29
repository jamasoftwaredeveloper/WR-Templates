<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Illuminate\Support\Facades\DB;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Models\Building;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\Company;
use Wr\Core\Models\Role;
use Wr\Core\Models\Status;

/** Records in use are deactivated; only unused ones are soft deleted. */
final class RetireCatalog
{
    public function handle(CatalogModel $model): RetirementOutcome
    {
        return DB::transaction(function () use ($model): RetirementOutcome {
            $model = $model::query()->lockForUpdate()->findOrFail($model->getKey());

            if ($model instanceof Role && $model->is_system) {
                throw new DomainRuleException('locked_role');
            }

            if ($model instanceof Status && $model->isRequired()) {
                throw new DomainRuleException('required_status');
            }

            if ($model->isInUse()) {
                $model->update(['is_active' => false]);

                return RetirementOutcome::Deactivated;
            }

            match (true) {
                $model instanceof Company => $model->companyTaxes()->get()->each->delete(),
                $model instanceof Building => $model->aliases()->get()->each->delete(),
                $model instanceof Role => $model->permissions()->get()->each->delete(),
                default => null,
            };

            $model->delete();

            return RetirementOutcome::Deleted;
        });
    }
}
