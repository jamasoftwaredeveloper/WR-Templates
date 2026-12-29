<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Forms\FormSchema;
use App\Forms\Schemas;
use App\Livewire\Concerns\EditsRecord;
use App\Livewire\Concerns\ManagesListColumns;
use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Wr\Core\Domain\NameNormalizer;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Company;
use Wr\Core\Sync\Entity;

class Catalogs extends Page
{
    use EditsRecord;
    use ManagesListColumns;
    use WithPagination;

    public const TABS = ['all', 'active', 'inactive'];

    public const METRICS = ['total', 'active', 'inactive'];

    #[Locked]
    public string $catalog = 'companies';

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    #[Url]
    public string $scope = '';

    #[Url]
    public string $company = '';

    #[Url]
    public string $tab = 'all';

    #[Url]
    public string $metric = '';

    #[Url]
    public string $sort = 'name';

    #[Url]
    public string $dir = 'asc';

    protected function permitted(): ?Permission
    {
        return Permission::CatalogsView;
    }

    public function mount(string $catalog = 'companies'): void
    {
        abort_unless(array_key_exists($catalog, Schemas::catalogs()), 404);
        $this->catalog = $catalog;
        $this->mountListColumns();
    }

    protected function entity(): Entity
    {
        return Schemas::catalogs()[$this->catalog];
    }

    protected function schema(): FormSchema
    {
        return Schemas::for($this->entity());
    }

    protected function listColumns(): array
    {
        return $this->columnsFor($this->entity());
    }

    protected function defaultListColumns(): array
    {
        return match ($this->entity()) {
            Entity::Companies => ['name', 'contact', 'charges_tax', 'is_active'],
            Entity::Buildings => ['name', 'company_id', 'alias', 'is_active'],
            Entity::Taxes => ['name', 'rate', 'is_active'],
            Entity::Statuses => ['name', 'scope', 'effect', 'is_active'],
            Entity::AlertRules => ['name', 'kind', 'severity', 'is_active'],
            default => ['name', 'is_active'],
        };
    }

    protected function lockedListColumns(): array
    {
        return ['name'];
    }

    protected function columnsSessionKey(): string
    {
        return 'catalogs.'.$this->catalog.'.columns';
    }

    protected function newDefaults(): array
    {
        return $this->entity() === Entity::Statuses && StatusScope::tryFrom($this->scope) ? ['scope' => $this->scope] : [];
    }

    protected function prepare(array $data): array
    {
        if ($this->entity() === Entity::AlertRules && ! AlertKind::tryFrom((string) $data['kind'])?->usesThreshold()) {
            $data['threshold_days'] = null;
        }

        return $data;
    }

    public function updatedForm(mixed $value, string $key): void
    {
        if ($key === 'scope' && ($scope = StatusScope::tryFrom((string) $value))
            && ! in_array(StatusEffect::tryFrom((string) ($this->form['effect'] ?? '')), $scope->allowedEffects(), true)) {
            $this->form['effect'] = StatusEffect::None->value;
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'state', 'scope', 'company', 'tab', 'metric', 'sort', 'dir'], true)) {
            $this->resetPage();
        }
    }

    public function updatedState(): void
    {
        $this->metric = '';
        $this->tab = $this->state !== '' ? $this->state : 'all';
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'all';
        $this->metric = '';
        $this->state = $this->tab === 'all' ? '' : $this->tab;
        $this->resetPage();
    }

    public function setMetric(string $metric): void
    {
        $this->metric = in_array($metric, self::METRICS, true) ? $metric : '';
        $this->tab = 'all';
        $this->state = match ($this->metric) {
            'active' => 'active',
            'inactive' => 'inactive',
            default => '',
        };
        $this->resetPage();
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, $this->listColumns(), true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->dir = $this->dir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->dir = in_array($column, ['rate', 'position', 'threshold_days'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'state', 'scope', 'company', 'tab', 'metric');
        $this->tab = 'all';
        $this->resetPage();
    }

    #[On('data-synced')]
    public function refreshData(): void
    {
        //
    }

    public function render()
    {
        $entity = $this->entity();
        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'all';
        $this->metric = in_array($this->metric, self::METRICS, true) ? $this->metric : '';
        $this->refreshListColumns();

        $query = $this->sorted($this->listedQuery());

        return view('livewire.catalogs', [
            'entity' => $entity,
            'schema' => $this->schema(),
            'records' => $query->paginate(25),
            'building' => $entity === Entity::Buildings && $this->editing ? $entity->model()::find($this->editing) : null,
            'metrics' => $this->metrics(),
            'tabCounts' => $this->tabCounts(),
            'columnLabels' => $this->columnLabels(),
            'companies' => Options::catalog(Company::class, $this->company),
            'filtersActive' => $this->filtersActive(),
            'secondaryColumns' => $this->secondaryColumns(),
        ])->title(__('ui.entities.'.$entity->value));
    }

    private function listedQuery(): Builder
    {
        return $this->applyListFilters($this->baseQuery(), true);
    }

    private function baseQuery(): Builder
    {
        $entity = $this->entity();
        $query = $entity->model()::query();

        match ($entity) {
            Entity::Companies => $query->with('companyTaxes.tax'),
            Entity::Buildings => $query->with('company', 'aliases'),
            default => null,
        };

        return $query;
    }

    private function applyListFilters(Builder $query, bool $includeView): Builder
    {
        $entity = $this->entity();

        $query
            ->when($this->search !== '', function (Builder $query) use ($entity): void {
                $search = trim($this->search);
                $key = '%'.addcslashes(NameNormalizer::key($search), '%_\\').'%';
                $term = '%'.$search.'%';
                $query->where(function (Builder $query) use ($key, $term, $entity): void {
                    $query->where('normalized_name', 'like', $key)
                        ->orWhere('name', 'like', $term);

                    if ($entity === Entity::Buildings) {
                        $query->orWhere('address', 'like', $term)
                            ->orWhereHas('aliases', fn (Builder $alias) => $alias->where('normalized_alias', 'like', $key)->orWhere('alias', 'like', $term))
                            ->orWhereHas('company', fn (Builder $company) => $company->where('name', 'like', $term));
                    }

                    if ($entity === Entity::Companies) {
                        $query->orWhere('contact', 'like', $term)->orWhere('address', 'like', $term);
                    }
                });
            })
            ->when($this->company !== '' && $entity === Entity::Buildings, fn (Builder $query) => $query->where('company_id', $this->company))
            ->when($entity === Entity::Statuses && $this->scope !== '', fn (Builder $query) => $query->where('scope', $this->scope));

        if ($includeView) {
            $query->when($this->state !== '', fn (Builder $query) => $query->where('is_active', $this->state === 'active'));
            $this->applyTab($query, $this->tab);
            $this->applyMetric($query, $this->metric);
        }

        return $query;
    }

    private function applyTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };
    }

    private function applyMetric(Builder $query, string $metric): void
    {
        match ($metric) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };
    }

    private function sorted(Builder $query): Builder
    {
        $dir = $this->dir === 'asc' ? 'asc' : 'desc';
        $table = $query->getModel()->getTable();

        if ($this->sort === 'company_id') {
            $query->orderBy(
                DB::table('companies')->select('name')->whereColumn('companies.id', $table.'.company_id')->limit(1),
                $dir,
            );
        } else {
            $column = match ($this->sort) {
                'contact' => 'contact',
                'address' => 'address',
                'charges_tax' => 'charges_tax',
                'rate' => 'rate',
                'scope' => 'scope',
                'effect' => 'effect',
                'position' => 'position',
                'kind' => 'kind',
                'threshold_days' => 'threshold_days',
                'severity' => 'severity',
                'is_active' => 'is_active',
                'alias' => 'name',
                'tax_ids' => 'name',
                'color' => 'color',
                default => 'name',
            };
            $query->orderBy($column, $dir);
        }

        return $query->orderBy('name');
    }

    /** @return array<string, int> */
    private function metrics(): array
    {
        $query = $this->entity()->model()::query();

        return [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('is_active', true)->count(),
            'inactive' => (clone $query)->where('is_active', false)->count(),
        ];
    }

    /** @return array<string, int> */
    private function tabCounts(): array
    {
        $base = $this->applyListFilters($this->baseQuery(), false);

        return [
            'all' => (clone $base)->count(),
            'active' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'active'))->count(),
            'inactive' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'inactive'))->count(),
        ];
    }

    /** @return list<string> */
    private function columnsFor(Entity $entity): array
    {
        return match ($entity) {
            Entity::Companies => ['name', 'contact', 'charges_tax', 'tax_ids', 'address', 'is_active'],
            Entity::Buildings => ['name', 'company_id', 'alias', 'address', 'is_active'],
            Entity::Taxes => ['name', 'rate', 'is_active'],
            Entity::Statuses => ['name', 'scope', 'effect', 'position', 'color', 'is_active'],
            Entity::AlertRules => ['name', 'kind', 'threshold_days', 'severity', 'color', 'is_active'],
            default => ['name', 'is_active'],
        };
    }

    /** @return list<string> */
    private function secondaryColumns(): array
    {
        return match ($this->entity()) {
            Entity::Companies => ['charges_tax', 'tax_ids', 'address'],
            Entity::Buildings => ['alias', 'address'],
            Entity::Statuses => ['position', 'color'],
            Entity::AlertRules => ['threshold_days', 'color'],
            default => [],
        };
    }

    /** @return array<string, string> */
    private function columnLabels(): array
    {
        $labels = [];

        foreach ($this->listColumns() as $column) {
            $labels[$column] = $column === 'alias' ? __('ui.entities.building_aliases') : __('ui.fields.'.$column);
        }

        return $labels;
    }

    private function filtersActive(): bool
    {
        return $this->search !== '' || $this->state !== '' || $this->scope !== '' || $this->company !== ''
            || $this->tab !== 'all' || $this->metric !== '';
    }

    public static function cellValue(mixed $record, string $column, Entity $entity): string
    {
        return match ($column) {
            'charges_tax' => __($record->charges_tax ? 'ui.yes' : 'ui.no'),
            'tax_ids' => $record->companyTaxes->pluck('tax.name')->filter()->implode(', ') ?: '—',
            'company_id' => $record->company?->name ?? '—',
            'alias' => $record->aliases->pluck('alias')->implode(', ') ?: '—',
            'rate' => TaxRate::toPercent($record->rate).'%',
            'scope', 'effect', 'kind', 'severity' => $record->{$column}->label(),
            'is_active' => $record->is_active ? __('ui.is_active') : __('ui.is_inactive'),
            'threshold_days' => $record->threshold_days === null ? '—' : (string) $record->threshold_days,
            'position' => (string) $record->position,
            default => (string) ($record->{$column} ?? '—') ?: '—',
        };
    }
}
