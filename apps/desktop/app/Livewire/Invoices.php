<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\UsesYearTemplate;
use App\Support\Format;
use App\Support\Navigation;
use App\Support\Options;
use App\Support\Templates;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Company;
use Wr\Core\Models\Invoice;

class Invoices extends Page
{
    use UsesYearTemplate;
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $company = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public bool $pending = false;

    public string $sheet = 'avalon';

    protected function permitted(): ?Permission
    {
        return Permission::OperationsView;
    }

    public function mount(): void
    {
        $this->sheet = match (request()->route()?->getName()) {
            'brookfield' => 'brookfield',
            default => 'avalon',
        };

        Templates::bind($this->sheet);

        if ($this->company === '') {
            $this->company = Navigation::companyId($this->sheet === 'avalon' ? 'Avalon' : 'Brookfield Properties') ?? '';
        }
    }

    protected function templateSheet(): string
    {
        return request()->route()?->getName() === 'brookfield' || $this->sheet === 'brookfield' ? 'brookfield' : 'avalon';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'company', 'status', 'from', 'to', 'pending'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'from', 'to');
        $this->company = Navigation::companyId($this->sheet === 'avalon' ? 'Avalon' : 'Brookfield Properties') ?? '';
        $this->pending = false;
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

        $query = Invoice::query()
            ->when($this->company, fn (Builder $query, string $id) => $query->where('company_id', $id))
            ->when($this->status, fn (Builder $query, string $id) => $query->where('payment_status_id', $id))
            ->when($this->pending, function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->whereNull('payment_status_id')
                        ->orWhereHas('paymentStatus', fn (Builder $status) => $status->whereNotIn('effect', [
                            StatusEffect::Paid->value,
                            StatusEffect::Canceled->value,
                            StatusEffect::NotApplicable->value,
                        ]));
                });
            })
            ->when($this->from, fn (Builder $query, string $date) => $query->whereDate('billing_date', '>=', $date))
            ->when($this->to, fn (Builder $query, string $date) => $query->whereDate('billing_date', '<=', $date))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(fn (Builder $query) => $query
                    ->where('number', 'like', $term)
                    ->orWhere('po_number', 'like', $term)
                    ->orWhere('comment', 'like', $term)
                    ->orWhereHas('items', fn (Builder $items) => $items->where('description', 'like', $term)));
            });

        $sum = (int) (clone $query)->sum('total');

        $records = $query->with([...Invoice::FACT_RELATIONS, 'company', 'poStatus'])
            ->orderByRaw('billing_date is not null')
            ->orderByDesc('billing_date')
            ->orderByDesc('id')
            ->paginate(25);

        $today = Format::today();
        $evaluator = AlertRule::evaluator();
        $metrics = [];
        $alerts = [];

        foreach ($records as $invoice) {
            $metrics[$invoice->id] = $invoice->metrics($today);
            $alerts[$invoice->id] = $evaluator->forInvoice($metrics[$invoice->id]);
        }

        return view('livewire.invoices', [
            'records' => $records,
            'metrics' => $metrics,
            'alerts' => $alerts,
            'sum' => $sum,
            'companies' => Options::catalog(Company::class, $this->company),
            'statuses' => Options::statuses(StatusScope::Payment, $this->status ?: null),
            ...$this->templateViewData(),
        ])->title(Navigation::label($this->sheet));
    }
}
