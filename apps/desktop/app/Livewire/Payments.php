<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\Company;
use Wr\Core\Models\Payment;
use Wr\Core\Models\PaymentMethod;

class Payments extends Page
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $company = '';

    #[Url]
    public string $method = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    protected function permitted(): ?Permission
    {
        return Permission::OperationsView;
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'company', 'method', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'company', 'method', 'from', 'to');
        $this->resetPage();
    }

    #[On('data-synced')]
    public function refreshData(): void
    {
        //
    }

    public function render()
    {
        $query = Payment::query()
            ->when($this->company, fn (Builder $query, string $id) => $query->whereHas('invoice', fn (Builder $invoice) => $invoice->where('company_id', $id)))
            ->when($this->method, fn (Builder $query, string $id) => $query->where('payment_method_id', $id))
            ->when($this->from, fn (Builder $query, string $date) => $query->whereDate('paid_at', '>=', $date))
            ->when($this->to, fn (Builder $query, string $date) => $query->whereDate('paid_at', '<=', $date))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(fn (Builder $query) => $query
                    ->where('receipt_number', 'like', $term)
                    ->orWhereHas('invoice', fn (Builder $invoice) => $invoice->where('number', 'like', $term)));
            });

        return view('livewire.payments', [
            'sum' => (int) (clone $query)->sum('amount'),
            'records' => $query->with(['invoice.company', 'paymentMethod'])->orderByDesc('paid_at')->orderByDesc('id')->paginate(25),
            'companies' => Options::catalog(Company::class, $this->company),
            'methods' => Options::catalog(PaymentMethod::class, $this->method),
        ])->title(\App\Support\Navigation::label('payments'));
    }
}
