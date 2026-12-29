<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Format;
use App\Support\Navigation;
use App\Support\Options;
use App\Support\Templates;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use App\Support\RecordWriter;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\InvoiceCalculator;
use Wr\Core\Domain\InvoiceLine;
use Wr\Core\Domain\InvoiceTotals;
use Wr\Core\Domain\Money;
use Wr\Core\Domain\Quantity;
use Wr\Core\Domain\TaxDefinition;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Company;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\InvoiceTax;
use Wr\Core\Models\Project;
use Wr\Core\Models\ServiceType;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;
use Wr\Core\Sync\RecordSerializer;

class InvoiceEditor extends Page
{
    private const HEADER = [
        'company_id', 'number', 'payment_status_id', 'billing_date', 'submission_date',
        'po_status_id', 'po_number', 'charges_tax', 'is_tax_exempt', 'discount', 'comment',
    ];

    #[Locked]
    public ?string $invoiceId = null;

    #[Locked]
    public array $original = [];

    public array $form = [];

    public string $tab = 'payments';

    protected function permitted(): ?Permission
    {
        return Permission::OperationsView;
    }

    public function mount(?string $invoice = null): void
    {
        if ($invoice !== null) {
            Templates::bindInvoice($invoice);
            $this->load(Invoice::query()->findOrFail($invoice));

            return;
        }

        $sheet = request()->query('sheet', session('invoice_sheet', 'projects'));
        $sheet = in_array($sheet, ['projects', 'avalon', 'brookfield'], true) ? $sheet : 'projects';
        session(['invoice_sheet' => $sheet, 'active_sheet' => $sheet]);
        Templates::bind($sheet);
        abort_unless(Templates::current($sheet), 404);

        abort_unless($this->canWrite(Entity::Invoices, Operation::Create), 403, __('wr::client.forbidden'));

        $this->form = [
            'company_id' => '',
            'number' => '',
            'payment_status_id' => Options::firstStatus(StatusScope::Payment) ?? '',
            'billing_date' => Format::todayString(),
            'submission_date' => '',
            'po_status_id' => '',
            'po_number' => '',
            'charges_tax' => false,
            'is_tax_exempt' => false,
            'discount' => '',
            'comment' => '',
            'items' => [$this->blankItem()],
            'taxes' => [],
        ];

        $projectId = request()->query('project');
        $project = is_string($projectId) ? Project::query()->find($projectId) : null;

        if ($project) {
            $this->form['company_id'] = $project->company_id;
            $this->inheritTaxes($project->company_id);
            $this->form['items'][0]['project_id'] = $project->id;
            $this->fillFromProject(0);
        } elseif (in_array($sheet, ['avalon', 'brookfield'], true)) {
            $companyId = Navigation::companyId($sheet === 'avalon' ? 'Avalon' : 'Brookfield Properties');

            if ($companyId) {
                $this->form['company_id'] = $companyId;
                $this->inheritTaxes($companyId);
            }
        }
    }

    public function backRoute(): string
    {
        return match (session('invoice_sheet', 'projects')) {
            'avalon' => route('avalon'),
            'brookfield' => route('brookfield'),
            default => route('projects'),
        };
    }

    private function load(Invoice $invoice): void
    {
        $invoice->load(['items', 'taxes']);
        $this->invoiceId = $invoice->id;
        $stored = RecordSerializer::aggregate(Entity::Invoices, $invoice);

        $form = [];

        foreach (self::HEADER as $field) {
            $form[$field] = match ($field) {
                'charges_tax', 'is_tax_exempt' => (bool) $stored[$field],
                'discount' => $invoice->discount ? Money::toDecimal($invoice->discount) : '',
                default => (string) ($stored[$field] ?? ''),
            };
        }

        $form['items'] = $invoice->items->map(fn (InvoiceItem $item): array => [
            'id' => $item->id,
            'project_id' => (string) $item->project_id,
            'building_id' => (string) $item->building_id,
            'service_type_id' => (string) $item->service_type_id,
            'description' => (string) $item->description,
            'quantity' => Quantity::toDecimal($item->quantity),
            'unit_price' => Money::toDecimal($item->unit_price),
        ])->all();

        $form['taxes'] = $invoice->taxes->map(fn (InvoiceTax $tax): array => [
            'id' => $tax->id,
            'tax_id' => $tax->tax_id,
            'name' => $tax->name,
            'rate' => TaxRate::toPercent($tax->rate),
        ])->all();

        $this->form = $this->original = $form;
    }

    private function blankItem(): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'project_id' => '',
            'building_id' => '',
            'service_type_id' => '',
            'description' => '',
            'quantity' => '1',
            'unit_price' => '',
        ];
    }

    private function inheritTaxes(string $companyId): void
    {
        $company = Company::query()->find($companyId);
        $this->form['charges_tax'] = (bool) $company?->charges_tax;

        $this->form['taxes'] = $company === null ? [] : Tax::query()->active()
            ->whereIn('id', $company->companyTaxes()->pluck('tax_id'))
            ->orderBy('id')->get()
            ->map(fn (Tax $tax): array => $this->taxFrom($tax))
            ->all();
    }

    private function taxFrom(Tax $tax): array
    {
        $previous = collect($this->original['taxes'] ?? [])->firstWhere('tax_id', $tax->id);

        return $previous ?? ['id' => (string) Str::uuid7(), 'tax_id' => $tax->id, 'name' => $tax->name, 'rate' => TaxRate::toPercent($tax->rate)];
    }

    private function fillFromProject(int $index): void
    {
        $project = Project::query()->find($this->form['items'][$index]['project_id']);

        if ($project === null) {
            return;
        }

        foreach (['building_id', 'service_type_id', 'description'] as $field) {
            if (($this->form['items'][$index][$field] ?? '') === '') {
                $this->form['items'][$index][$field] = (string) $project->{$field};
            }
        }
    }

    public function updatedForm(mixed $value, string $key): void
    {
        if ($key === 'company_id') {
            $this->inheritTaxes((string) $value);

            foreach (array_keys($this->form['items']) as $index) {
                $this->form['items'][$index]['project_id'] = '';
                $this->form['items'][$index]['building_id'] = '';
            }
        }

        if (preg_match('/^items\.(\d+)\.project_id$/', $key, $match) && $value) {
            $this->fillFromProject((int) $match[1]);
        }
    }

    public function addItem(): void
    {
        $this->form['items'][] = $this->blankItem();
    }

    public function duplicateItem(int $index): void
    {
        if (isset($this->form['items'][$index])) {
            $copy = [...$this->form['items'][$index], 'id' => (string) Str::uuid7()];
            array_splice($this->form['items'], $index + 1, 0, [$copy]);
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->form['items'][$index]);
        $this->form['items'] = array_values($this->form['items']);
    }

    public function toggleTax(string $taxId): void
    {
        $taxes = collect($this->form['taxes']);

        if ($taxes->contains('tax_id', $taxId)) {
            $this->form['taxes'] = $taxes->reject(fn (array $tax): bool => $tax['tax_id'] === $taxId)->values()->all();

            return;
        }

        if ($tax = Tax::withTrashed()->find($taxId)) {
            $this->form['taxes'][] = $this->taxFrom($tax);
        }
    }

    public function addCustomTax(): void
    {
        $this->form['taxes'][] = ['id' => (string) Str::uuid7(), 'tax_id' => null, 'name' => '', 'rate' => ''];
    }

    public function removeTax(int $index): void
    {
        unset($this->form['taxes'][$index]);
        $this->form['taxes'] = array_values($this->form['taxes']);
    }

    #[On('related-updated')]
    public function refreshSettlement(): void
    {
        $invoice = $this->invoiceId ? Invoice::query()->find($this->invoiceId) : null;

        if ($invoice === null) {
            return;
        }

        $this->form['payment_status_id'] = $this->original['payment_status_id'] = $invoice->payment_status_id;
    }

    public function save(): void
    {
        $saved = $this->write(function (RecordWriter $writer): Invoice {
            $data = $this->toDomain();

            if ($this->invoiceId !== null) {
                foreach ([...self::HEADER, 'items', 'taxes'] as $field) {
                    if (($this->form[$field] ?? null) == ($this->original[$field] ?? null)) {
                        unset($data[$field]);
                    }
                }

                if ($data === []) {
                    return Invoice::query()->findOrFail($this->invoiceId);
                }
            }

            return $writer->save(Entity::Invoices, $data, $this->invoiceId);
        });

        if ($saved === null) {
            return;
        }

        if ($this->invoiceId === null) {
            session()->flash('notify', __('ui.saved'));
            $this->redirectRoute('invoices.edit', ['invoice' => $saved->id]);

            return;
        }

        $this->load($saved->fresh());
        $this->dispatch('invoice-saved');
        $this->notify(__('ui.saved'));
    }

    public function delete(): void
    {
        if ($this->invoiceId && $this->write(fn (RecordWriter $writer) => $writer->remove(Entity::Invoices, $this->invoiceId)) !== null) {
            session()->flash('notify', __('ui.deleted'));
            $this->redirect($this->backRoute());
        }
    }

    private function toDomain(): array
    {
        $errors = [];
        $number = function (string $field, mixed $value, callable $parse, ?int $blank = null) use (&$errors): ?int {
            if (! is_scalar($value) || trim((string) $value) === '') {
                return $blank;
            }

            try {
                return $parse((string) $value);
            } catch (DomainRuleException $exception) {
                $errors[$field] = $exception->translated();

                return null;
            }
        };
        $text = fn (mixed $value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;

        $data = Arr::only($this->form, self::HEADER);

        foreach ($data as $field => $value) {
            $data[$field] = match ($field) {
                'charges_tax', 'is_tax_exempt' => (bool) $value,
                'discount' => $number('discount', $value, Money::fromDecimal(...), 0),
                default => $text($value),
            };
        }

        $data['items'] = [];

        foreach (array_values($this->form['items'] ?? []) as $index => $item) {
            $data['items'][] = [
                'id' => $item['id'] ?? null,
                'project_id' => $text($item['project_id'] ?? null),
                'building_id' => $text($item['building_id'] ?? null),
                'service_type_id' => $text($item['service_type_id'] ?? null),
                'description' => $text($item['description'] ?? null),
                'quantity' => $number("items.{$index}.quantity", $item['quantity'] ?? null, Quantity::fromDecimal(...), Quantity::ONE),
                'unit_price' => $number("items.{$index}.unit_price", $item['unit_price'] ?? null, Money::fromDecimal(...)),
            ];
        }

        $data['taxes'] = [];

        foreach (array_values($this->form['taxes'] ?? []) as $index => $tax) {
            $data['taxes'][] = empty($tax['tax_id'])
                ? [
                    'id' => $tax['id'] ?? null,
                    'name' => $text($tax['name'] ?? null),
                    'rate' => $number("taxes.{$index}.rate", $tax['rate'] ?? null, TaxRate::fromPercent(...)),
                ]
                : ['id' => $tax['id'] ?? null, 'tax_id' => $tax['tax_id']];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** Live preview of the totals; invalid input shows no preview until it is fixed. */
    private function preview(): ?InvoiceTotals
    {
        try {
            $data = $this->toDomain();

            $lines = array_map(fn (array $item): InvoiceLine => new InvoiceLine(
                Money::assertValid((int) $item['unit_price']),
                (int) $item['quantity'],
            ), $data['items']);

            $snapshot = collect($this->original['taxes'] ?? [])->keyBy('id');
            $catalog = Tax::withTrashed()->whereKey(array_filter(array_column($data['taxes'], 'tax_id')))->get()->keyBy('id');
            $taxes = [];

            foreach ($data['taxes'] as $tax) {
                if (isset($tax['tax_id'])) {
                    $previous = $snapshot->get($tax['id'] ?? '');
                    $definition = $previous && $previous['tax_id'] === $tax['tax_id']
                        ? new TaxDefinition($previous['name'], TaxRate::fromPercent($previous['rate']), $tax['tax_id'])
                        : $catalog->get($tax['tax_id'])?->toDefinition();

                    if ($definition) {
                        $taxes[] = $definition;
                    }
                } elseif ($tax['name'] !== null && $tax['rate'] !== null) {
                    $taxes[] = new TaxDefinition($tax['name'], $tax['rate']);
                }
            }

            return (new InvoiceCalculator)->totals($lines, (int) $data['discount'], $taxes, $data['charges_tax'] && ! $data['is_tax_exempt']);
        } catch (ValidationException|DomainRuleException) {
            return null;
        }
    }

    public function render()
    {
        $invoice = $this->invoiceId
            ? Invoice::with([...Invoice::FACT_RELATIONS, 'company', 'taxes', 'followUps'])->find($this->invoiceId)
            : null;
        $totals = $this->preview();
        $metrics = null;

        // Reflect unsaved amounts in the summary without touching the loaded record.
        if ($invoice) {
            $draft = clone $invoice;

            if ($totals) {
                $draft->forceFill([
                    'subtotal' => $totals->subtotal,
                    'discount' => $totals->discount,
                    'tax_total' => $totals->taxTotal,
                    'total' => $totals->total,
                ]);
            }

            $metrics = $draft->metrics(Format::today());
        }
        $items = $this->form['items'] ?? [];
        $companyId = ($this->form['company_id'] ?? '') ?: null;

        $statuses = Options::statuses(StatusScope::Payment, ($this->original['payment_status_id'] ?? '') ?: null);
        $paidIds = Status::query()->within(StatusScope::Payment)->where('effect', StatusEffect::Paid->value)->pluck('id')->all();
        $statuses = array_filter(
            $statuses,
            fn ($name, string $id): bool => ! in_array($id, $paidIds, true) || $id === ($this->original['payment_status_id'] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );

        return view('livewire.invoice-editor', [
            'invoice' => $invoice,
            'metrics' => $metrics,
            'alerts' => $metrics ? AlertRule::evaluator()->forInvoice($metrics) : [],
            'totals' => $totals,
            'companies' => Options::catalog(Company::class, $this->original['company_id'] ?? null),
            'statuses' => $statuses,
            'poStatuses' => Options::statuses(StatusScope::PurchaseOrder, ($this->original['po_status_id'] ?? '') ?: null),
            'projects' => Options::projects($companyId),
            'buildings' => Options::buildings($companyId, array_column($this->original['items'] ?? $items, 'building_id')),
            'services' => Options::catalog(ServiceType::class, array_column($this->original['items'] ?? [], 'service_type_id')),
            'taxOptions' => Options::taxes(array_filter(array_column($this->original['taxes'] ?? [], 'tax_id'))),
            'editable' => $this->canWrite(Entity::Invoices),
        ])->title($invoice?->number ? __('ui.invoices.invoice', ['number' => $invoice->number]) : __('ui.invoices.new'));
    }
}
