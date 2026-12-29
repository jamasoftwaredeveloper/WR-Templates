<?php

declare(strict_types=1);

namespace App\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Validation\CatalogScope;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Building;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\Project;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;

/** Select lists that offer active entries plus the ones a record already uses. */
final class Options
{
    /** @param class-string<CatalogModel> $model */
    public static function catalog(string $model, string|array|null $current = null): array
    {
        return self::query($model, $current)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function statuses(StatusScope $scope, ?string $current = null): array
    {
        return self::query(Status::class, $current)->where('scope', $scope->value)
            ->orderBy('position')->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function taxes(array $current = []): array
    {
        return self::query(Tax::class, $current)->orderBy('name')->get()
            ->mapWithKeys(fn (Tax $tax): array => [$tax->id => $tax->name.' ('.TaxRate::toPercent($tax->rate).'%)'])
            ->all();
    }

    public static function buildings(?string $companyId, string|array|null $current = null): array
    {
        $current = array_filter((array) $current);

        return self::query(Building::class, $current)
            ->when($companyId, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('company_id', $companyId)
                ->orWhereNull('company_id')
                ->orWhereIn('id', $current)))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function projects(?string $companyId): array
    {
        if (! $companyId) {
            return [];
        }

        return Project::query()->with('building')->where('company_id', $companyId)
            ->when(CatalogScope::records(), fn ($query, string $id) => $query->where('template_id', $id))
            ->orderByDesc('item_number')->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (Project $project): array => [$project->id => self::projectLabel($project)])
            ->all();
    }

    public static function projectLabel(Project $project): string
    {
        $parts = array_filter([
            '#'.($project->item_number ?? __('ui.provisional')),
            $project->building?->name,
            $project->description ? mb_strimwidth($project->description, 0, 40, '…') : null,
        ]);

        return implode(' · ', $parts);
    }

    /** @param list<BackedEnum> $cases */
    public static function enum(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public static function firstStatus(StatusScope $scope): ?string
    {
        return DB::table('statuses')->where(['scope' => $scope->value, 'is_active' => true])
            ->when(CatalogScope::catalogs(), fn ($query, string $id) => $query->where('template_id', $id))
            ->whereNull('deleted_at')->orderBy('position')->orderBy('name')->value('id');
    }

    private static function query(string $model, string|array|null $current): Builder
    {
        $current = array_filter((array) $current);

        return $model::query()->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $current));
    }
}
