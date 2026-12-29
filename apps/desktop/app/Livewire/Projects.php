<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Forms\FormSchema;
use App\Forms\Schemas;
use App\Livewire\Concerns\EditsRecord;
use App\Livewire\Concerns\TransfersSheet;
use App\Livewire\Concerns\UsesYearTemplate;
use App\Support\Navigation;
use App\Support\Options;
use App\Support\RecordWriter;
use App\Support\Templates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Building;
use Wr\Core\Models\Company;
use Wr\Core\Models\Project;
use Wr\Core\Models\Status;
use Wr\Core\Sync\Entity;

class Projects extends Page
{
    use EditsRecord;
    use TransfersSheet;
    use UsesYearTemplate;
    use WithPagination;

    public const TABS = ['all', 'active', 'pending', 'completed'];

    public const METRICS = ['total', 'paid', 'pending', 'progress', 'completed'];

    /** @var list<string> */
    public const COLUMNS = [
        'building', 'status', 'payment', 'project_type', 'service_type',
        'estimate', 'start', 'end', 'description', 'invoice', 'billing',
        'subtotal', 'tax', 'total', 'net', 'payment_date',
    ];

    /** @var list<string> */
    public const DEFAULT_COLUMNS = [
        'building', 'status', 'payment', 'project_type', 'service_type', 'estimate', 'start', 'end',
    ];

    /** @var list<string> */
    public const LOCKED_COLUMNS = ['building', 'status', 'payment'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $company = '';

    #[Url]
    public string $building = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $payment = '';

    #[Url]
    public string $tab = 'all';

    #[Url]
    public string $metric = '';

    #[Url]
    public string $sort = 'item_number';

    #[Url]
    public string $dir = 'desc';

    /** @var list<string> */
    public array $columns = self::DEFAULT_COLUMNS;

    public bool $columnsOpen = false;

    public bool $filtersOpen = false;

    protected function permitted(): ?Permission
    {
        return Permission::OperationsView;
    }

    public function mount(): void
    {
        $this->columns = $this->storedColumns();

        if (Templates::current('projects') && ($id = request()->query('open')) && is_string($id) && Project::query()->whereKey($id)->exists()) {
            $this->view($id);
        }
    }

    protected function templateSheet(): string
    {
        return 'projects';
    }

    protected function schema(): FormSchema
    {
        return Schemas::for(Entity::Projects);
    }

    protected function newDefaults(): array
    {
        return array_filter(['company_id' => $this->company, 'building_id' => $this->building, 'status_id' => $this->status]);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'company', 'building', 'status', 'payment', 'tab', 'metric', 'sort', 'dir'], true)) {
            $this->resetPage();
        }
    }

    public function updatedForm(mixed $value, string $key): void
    {
        if ($key === 'company_id' && ! array_key_exists((string) $this->form['building_id'], Options::buildings($value ?: null))) {
            $this->form['building_id'] = '';
        }
    }

    public function changeStatus(string $id, string $statusId): void
    {
        if ($this->write(fn (RecordWriter $writer) => $writer->save(Entity::Projects, ['status_id' => $statusId], $id)) !== null) {
            $this->notify(__('ui.saved'));
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'all';
        $this->metric = '';
        $this->resetPage();
    }

    public function setMetric(string $metric): void
    {
        $this->metric = in_array($metric, self::METRICS, true) ? $metric : '';
        $this->tab = 'all';
        $this->payment = $this->metric === 'paid' ? (string) ($this->paidStatusId() ?? '') : '';
        $this->resetPage();
    }

    public function updatedPayment(): void
    {
        if ($this->metric === 'paid') {
            $this->metric = '';
        }
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, [...self::COLUMNS, 'item_number'], true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->dir = $this->dir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->dir = in_array($column, ['item_number', 'start', 'end', 'billing', 'payment_date'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function toggleColumn(string $column): void
    {
        if (! in_array($column, self::COLUMNS, true) || in_array($column, self::LOCKED_COLUMNS, true)) {
            return;
        }

        $this->columns = in_array($column, $this->columns, true)
            ? array_values(array_filter($this->columns, fn (string $item): bool => $item !== $column))
            : [...$this->columns, $column];

        $this->rememberColumns();
    }

    public function moveColumn(string $column, int $direction): void
    {
        $index = array_search($column, $this->columns, true);

        if ($index === false) {
            return;
        }

        $target = $index + ($direction < 0 ? -1 : 1);

        if (! isset($this->columns[$target])) {
            return;
        }

        [$this->columns[$index], $this->columns[$target]] = [$this->columns[$target], $this->columns[$index]];
        $this->columns = array_values($this->columns);
        $this->rememberColumns();
    }

    public function resetColumns(): void
    {
        $this->columns = self::DEFAULT_COLUMNS;
        $this->rememberColumns();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'company', 'building', 'status', 'payment', 'tab', 'metric');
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
        if (! Templates::current('projects')) {
            return view('livewire.partials.templates', $this->templateViewData())
                ->title(Navigation::label('projects'));
        }

        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'all';
        $this->metric = in_array($this->metric, self::METRICS, true) ? $this->metric : '';
        $this->columns = $this->normalizedColumns($this->columns);

        $records = $this->sorted($this->listedQuery())
            ->paginate(25);

        $evaluator = AlertRule::evaluator();
        $alerts = [];

        foreach ($records as $project) {
            $alerts[$project->id] = blank($project->invoice_number)
                ? $evaluator->forUnbilledProject($project->toFacts())
                : [];
        }

        return view('livewire.projects', [
            'schema' => $this->schema(),
            'records' => $records,
            'alerts' => $alerts,
            'metrics' => $this->metrics(),
            'tabCounts' => $this->tabCounts(),
            'columnLabels' => $this->columnLabels(),
            'companies' => Options::catalog(Company::class, $this->company),
            'buildings' => $this->company ? Options::buildings($this->company, $this->building) : Options::catalog(Building::class, $this->building),
            'statuses' => Options::statuses(StatusScope::Project),
            'payments' => Options::statuses(StatusScope::Payment),
            'project' => $this->editing ? Project::query()->with(['company', 'building', 'projectType', 'serviceType', 'status', 'paymentStatus', 'paymentMethod', 'certificateStatus'])->withCount('invoiceItems')->find($this->editing) : null,
            'filtersActive' => $this->filtersActive(),
            ...$this->templateViewData(),
        ])->title(Navigation::label('projects'));
    }

    private function listedQuery(): Builder
    {
        return $this->applyListFilters($this->baseQuery(), true);
    }

    private function baseQuery(): Builder
    {
        return Project::query()
            ->with(['company', 'building', 'projectType', 'serviceType', 'status', 'paymentStatus', 'paymentMethod', 'certificateStatus'])
            ->withCount('invoiceItems');
    }

    private function applyListFilters(Builder $query, bool $includeView): Builder
    {
        $query
            ->when($this->company, fn (Builder $query, string $id) => $query->where('company_id', $id))
            ->when($this->building, fn (Builder $query, string $id) => $query->where('building_id', $id))
            ->when($this->status, fn (Builder $query, string $id) => $query->where('status_id', $id))
            ->when($this->payment, fn (Builder $query, string $id) => $query->where('payment_status_id', $id))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $search = trim($this->search);
                $term = '%'.$search.'%';
                $query->where(function (Builder $query) use ($search, $term): void {
                    $query->where('description', 'like', $term)
                        ->orWhere('estimate_number', 'like', $term)
                        ->orWhere('invoice_number', 'like', $term)
                        ->orWhere('receipt_number', 'like', $term)
                        ->orWhereHas('building', fn (Builder $building) => $building
                            ->where('name', 'like', $term)
                            ->orWhereHas('aliases', fn (Builder $alias) => $alias->where('alias', 'like', $term)))
                        ->orWhereHas('company', fn (Builder $company) => $company->where('name', 'like', $term))
                        ->orWhereHas('projectType', fn (Builder $type) => $type->where('name', 'like', $term))
                        ->orWhereHas('serviceType', fn (Builder $type) => $type->where('name', 'like', $term))
                        ->when(ctype_digit($search), fn (Builder $query) => $query->orWhere('item_number', (int) $search));
                });
            });

        if ($includeView) {
            $this->applyTab($query, $this->tab);
            $this->applyMetric($query, $this->metric);
        }

        return $query;
    }

    private function applyTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'active' => $query->whereHas('status', fn (Builder $status) => $status->whereNotIn('effect', [StatusEffect::Finished->value, StatusEffect::Canceled->value])),
            'pending' => $this->unpaid($query),
            'completed' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::Finished->value)),
            default => null,
        };
    }

    private function applyMetric(Builder $query, string $metric): void
    {
        match ($metric) {
            'paid' => $query->whereHas('paymentStatus', fn (Builder $status) => $status->where('effect', StatusEffect::Paid->value)),
            'pending' => $this->unpaid($query),
            'progress' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::InProgress->value)),
            'completed' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::Finished->value)),
            default => null,
        };
    }

    private function unpaid(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNull('payment_status_id')
                ->orWhereHas('paymentStatus', fn (Builder $status) => $status->whereNotIn('effect', [
                    StatusEffect::Paid->value,
                    StatusEffect::NotApplicable->value,
                    StatusEffect::Canceled->value,
                ]));
        });
    }

    private function sorted(Builder $query): Builder
    {
        $dir = $this->dir === 'asc' ? 'asc' : 'desc';
        $related = [
            'building' => ['buildings', 'building_id', 'name'],
            'status' => ['statuses', 'status_id', 'name'],
            'payment' => ['statuses', 'payment_status_id', 'name'],
            'project_type' => ['project_types', 'project_type_id', 'name'],
            'service_type' => ['service_types', 'service_type_id', 'name'],
        ];

        if (isset($related[$this->sort])) {
            [$table, $foreign, $column] = $related[$this->sort];
            $query->orderBy(
                DB::table($table)->select($column)->whereColumn($table.'.id', 'projects.'.$foreign)->limit(1),
                $dir,
            );
        } else {
            $column = match ($this->sort) {
                'estimate' => 'estimate_number',
                'start' => 'start_date',
                'end' => 'end_date',
                'invoice' => 'invoice_number',
                'billing' => 'billing_date',
                'tax' => 'tax_value',
                'net' => 'net_income',
                'payment_date' => 'payment_date',
                'description' => 'description',
                'subtotal' => 'subtotal',
                'total' => 'total',
                default => 'item_number',
            };
            $query->orderByRaw($column.' is null')->orderBy($column, $dir);
        }

        return $query->orderByDesc('id');
    }

    /** @return array<string, int> */
    private function metrics(): array
    {
        $query = Project::query();

        return [
            'total' => (clone $query)->count(),
            'paid' => (clone $query)->whereHas('paymentStatus', fn (Builder $status) => $status->where('effect', StatusEffect::Paid->value))->count(),
            'pending' => $this->unpaid(clone $query)->count(),
            'progress' => (clone $query)->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::InProgress->value))->count(),
            'completed' => (clone $query)->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::Finished->value))->count(),
        ];
    }

    /** @return array<string, int> */
    private function tabCounts(): array
    {
        $base = $this->applyListFilters($this->baseQuery(), false);

        return [
            'all' => (clone $base)->count(),
            'active' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'active'))->count(),
            'pending' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'pending'))->count(),
            'completed' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'completed'))->count(),
        ];
    }

    /** @return array<string, string> */
    private function columnLabels(): array
    {
        return [
            'building' => __('ui.projects.columns.building'),
            'status' => __('ui.projects.columns.status'),
            'payment' => __('ui.fields.payment_status_id'),
            'project_type' => __('ui.fields.project_type_id'),
            'service_type' => __('ui.fields.service_type_id'),
            'estimate' => __('ui.fields.estimate_number'),
            'start' => __('ui.fields.start_date'),
            'end' => __('ui.fields.end_date'),
            'description' => __('ui.fields.description'),
            'invoice' => __('ui.fields.invoice_number'),
            'billing' => __('ui.fields.billing_date'),
            'subtotal' => __('ui.subtotal'),
            'tax' => __('ui.fields.tax_value'),
            'total' => __('ui.fields.total'),
            'net' => __('ui.fields.net_income'),
            'payment_date' => __('ui.fields.payment_date'),
        ];
    }

    private function filtersActive(): bool
    {
        return $this->search !== '' || $this->company !== '' || $this->building !== '' || $this->status !== ''
            || $this->payment !== '' || $this->tab !== 'all' || $this->metric !== '';
    }

    private function paidStatusId(): ?string
    {
        return Status::query()->within(StatusScope::Payment)->where('effect', StatusEffect::Paid->value)->value('id');
    }

    /** @return list<string> */
    private function storedColumns(): array
    {
        $stored = session('projects.columns');

        return $this->normalizedColumns(is_array($stored) ? $stored : self::DEFAULT_COLUMNS);
    }

    /** @param  list<mixed>  $columns
     * @return list<string>
     */
    private function normalizedColumns(array $columns): array
    {
        $valid = array_values(array_unique(array_filter($columns, fn ($column): bool => is_string($column) && in_array($column, self::COLUMNS, true))));

        foreach (self::LOCKED_COLUMNS as $index => $locked) {
            if (in_array($locked, $valid, true)) {
                continue;
            }

            $before = array_slice(self::LOCKED_COLUMNS, 0, $index);
            $insertAt = 0;

            foreach ($valid as $position => $column) {
                if (in_array($column, $before, true)) {
                    $insertAt = $position + 1;
                }
            }

            array_splice($valid, $insertAt, 0, [$locked]);
        }

        return $valid !== [] ? $valid : self::DEFAULT_COLUMNS;
    }

    private function rememberColumns(): void
    {
        $this->columns = $this->normalizedColumns($this->columns);
        session(['projects.columns' => $this->columns]);
    }
}
