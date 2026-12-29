<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Forms\FormSchema;
use App\Forms\Schemas;
use App\Livewire\Concerns\EditsRecord;
use App\Livewire\Concerns\ManagesListColumns;
use App\Livewire\Concerns\TransfersSheet;
use App\Livewire\Concerns\UsesYearTemplate;
use App\Support\Navigation;
use App\Support\Options;
use App\Support\Templates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\SheetRow;
use Wr\Core\Sync\Entity;

class SheetRows extends Page
{
    use EditsRecord;
    use ManagesListColumns;
    use TransfersSheet;
    use UsesYearTemplate;
    use WithPagination;

    public const TABS = ['all', 'active', 'pending', 'completed'];

    public const METRICS = ['total', 'paid', 'pending', 'progress', 'not_applicable'];

    /** @var list<string> */
    public const COLUMNS = [
        'building', 'status', 'service_type', 'description', 'invoice', 'po_status',
        'po_number', 'submission', 'subtotal', 'tax', 'total', 'follow_up', 'estimate', 'comment',
    ];

    /** @var list<string> */
    public const DEFAULT_COLUMNS = ['building', 'status', 'invoice', 'po_status', 'submission', 'total'];

    /** @var list<string> */
    public const LOCKED_COLUMNS = ['building', 'status'];

    /** @var list<string> */
    public const SECONDARY_COLUMNS = ['service_type', 'description', 'po_number', 'subtotal', 'tax', 'follow_up', 'estimate', 'comment'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $building = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $po = '';

    #[Url]
    public string $tab = 'all';

    #[Url]
    public string $metric = '';

    #[Url]
    public string $sort = 'id';

    #[Url]
    public string $dir = 'desc';

    public string $sheet = 'avalon';

    protected function permitted(): ?Permission
    {
        return Permission::OperationsView;
    }

    public function mount(): void
    {
        $this->sheet = request()->route()?->getName() === 'brookfield' ? 'brookfield' : 'avalon';
        Templates::bind($this->sheet);
        $this->mountListColumns();
    }

    protected function templateSheet(): string
    {
        return $this->sheet;
    }

    protected function schema(): FormSchema
    {
        return Schemas::for(Entity::SheetRows, $this->companyId());
    }

    protected function listColumns(): array
    {
        return self::COLUMNS;
    }

    protected function defaultListColumns(): array
    {
        return self::DEFAULT_COLUMNS;
    }

    protected function lockedListColumns(): array
    {
        return self::LOCKED_COLUMNS;
    }

    protected function columnsSessionKey(): string
    {
        return 'rows.'.$this->sheet.'.columns';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'building', 'status', 'po', 'tab', 'metric', 'sort', 'dir'], true)) {
            $this->resetPage();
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
        $this->resetPage();
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, self::COLUMNS, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->dir = $this->dir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->dir = in_array($column, ['submission', 'follow_up', 'subtotal', 'tax', 'total'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'building', 'status', 'po', 'tab', 'metric');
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
        if (! Templates::current($this->templateSheet())) {
            return view('livewire.partials.templates', $this->templateViewData())
                ->title(Navigation::label($this->templateSheet()));
        }

        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'all';
        $this->metric = in_array($this->metric, self::METRICS, true) ? $this->metric : '';
        $this->refreshListColumns();

        $records = $this->sorted($this->listedQuery())->paginate(25);

        return view('livewire.sheet-rows', [
            'schema' => $this->schema(),
            'records' => $records,
            'metrics' => $this->metrics(),
            'tabCounts' => $this->tabCounts(),
            'columnLabels' => $this->columnLabels(),
            'buildings' => Options::buildings($this->companyId(), $this->building ?: null),
            'statuses' => Options::statuses(StatusScope::Payment, $this->status ?: null),
            'poStatuses' => Options::statuses(StatusScope::PurchaseOrder, $this->po ?: null),
            'record' => $this->editing ? SheetRow::query()->with(['status', 'building', 'serviceType', 'poStatus'])->find($this->editing) : null,
            'filtersActive' => $this->filtersActive(),
            ...$this->templateViewData(),
        ])->title(Navigation::label($this->sheet));
    }

    private function listedQuery(): Builder
    {
        return $this->applyListFilters($this->baseQuery(), true);
    }

    private function baseQuery(): Builder
    {
        return SheetRow::query()->with(['status', 'building', 'serviceType', 'poStatus']);
    }

    private function applyListFilters(Builder $query, bool $includeView): Builder
    {
        $query
            ->when($this->building, fn (Builder $query, string $id) => $query->where('building_id', $id))
            ->when($this->status, fn (Builder $query, string $id) => $query->where('status_id', $id))
            ->when($this->po, fn (Builder $query, string $id) => $query->where('po_status_id', $id))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(fn (Builder $query) => $query
                    ->where('invoice_number', 'like', $term)
                    ->orWhere('po_number', 'like', $term)
                    ->orWhere('estimate_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('comment', 'like', $term)
                    ->orWhereHas('building', fn (Builder $building) => $building
                        ->where('name', 'like', $term)
                        ->orWhereHas('aliases', fn (Builder $alias) => $alias->where('alias', 'like', $term))));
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
            'active' => $query->where(function (Builder $query): void {
                $query->whereNull('status_id')
                    ->orWhereHas('status', fn (Builder $status) => $status->whereNotIn('effect', [
                        StatusEffect::Paid->value,
                        StatusEffect::Canceled->value,
                        StatusEffect::NotApplicable->value,
                    ]));
            }),
            'pending' => $this->unpaid($query),
            'completed' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::Paid->value)),
            default => null,
        };
    }

    private function applyMetric(Builder $query, string $metric): void
    {
        match ($metric) {
            'paid' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::Paid->value)),
            'pending' => $this->unpaid($query),
            'progress' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::InProgress->value)),
            'not_applicable' => $query->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::NotApplicable->value)),
            default => null,
        };
    }

    private function unpaid(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNull('status_id')
                ->orWhereHas('status', fn (Builder $status) => $status->whereNotIn('effect', [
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
            'service_type' => ['service_types', 'service_type_id', 'name'],
            'po_status' => ['statuses', 'po_status_id', 'name'],
        ];

        if (isset($related[$this->sort])) {
            [$table, $foreign, $column] = $related[$this->sort];
            $query->orderBy(
                DB::table($table)->select($column)->whereColumn($table.'.id', 'sheet_rows.'.$foreign)->limit(1),
                $dir,
            );
        } else {
            $column = match ($this->sort) {
                'description' => 'description',
                'invoice' => 'invoice_number',
                'po_number' => 'po_number',
                'submission' => 'submission_date',
                'subtotal' => 'subtotal',
                'tax' => 'tax_value',
                'total' => 'total',
                'follow_up' => 'follow_up_date',
                'estimate' => 'estimate_number',
                'comment' => 'comment',
                default => 'id',
            };
            $query->orderByRaw($column.' is null')->orderBy($column, $dir);
        }

        return $query->orderByDesc('id');
    }

    /** @return array<string, int> */
    private function metrics(): array
    {
        $query = SheetRow::query();

        return [
            'total' => (clone $query)->count(),
            'paid' => (clone $query)->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::Paid->value))->count(),
            'pending' => $this->unpaid(clone $query)->count(),
            'progress' => (clone $query)->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::InProgress->value))->count(),
            'not_applicable' => (clone $query)->whereHas('status', fn (Builder $status) => $status->where('effect', StatusEffect::NotApplicable->value))->count(),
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
            'building' => __('ui.rows.columns.building'),
            'status' => __('ui.fields.status_id'),
            'service_type' => __('ui.fields.service_type_id'),
            'description' => __('ui.fields.description'),
            'invoice' => __('ui.fields.invoice_number'),
            'po_status' => __('ui.fields.po_status_id'),
            'po_number' => __('ui.fields.po_number'),
            'submission' => __('ui.fields.submission_date'),
            'subtotal' => __('ui.subtotal'),
            'tax' => __('ui.fields.tax_value'),
            'total' => __('ui.fields.total'),
            'follow_up' => __('ui.fields.follow_up_date'),
            'estimate' => __('ui.fields.estimate_number'),
            'comment' => __('ui.fields.comment'),
        ];
    }

    private function filtersActive(): bool
    {
        return $this->search !== '' || $this->building !== '' || $this->status !== '' || $this->po !== ''
            || $this->tab !== 'all' || $this->metric !== '';
    }

    private function companyId(): ?string
    {
        return Navigation::companyId($this->sheet === 'avalon' ? 'Avalon' : 'Brookfield Properties');
    }
}
