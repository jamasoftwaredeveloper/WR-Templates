<?php

use Illuminate\Validation\ValidationException;
use Wr\Core\Actions\BuildDashboard;
use Wr\Core\Actions\DeleteRecord;
use Wr\Core\Actions\RecordPayment;
use Wr\Core\Actions\RemovePayment;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Actions\SaveInvoice;
use Wr\Core\Actions\SaveRecord;
use Wr\Core\Database\Seeders\CoreSeeder;
use Wr\Core\Domain\Days;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Company;
use Wr\Core\Models\Cost;
use Wr\Core\Models\ExemptionCertificate;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\Project;
use Wr\Core\Models\Tax;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->invoices = app(SaveInvoice::class);
    $this->records = app(SaveRecord::class);
    $this->company = Company::where('name', 'Avalon')->sole();
    $this->invoiced = status(StatusScope::Payment, 'Invoiced');
    $this->invoice = fn (array $data = []): Invoice => $this->invoices->handle([
        'company_id' => $this->company->id,
        'payment_status_id' => $this->invoiced->id,
        'billing_date' => '2026-12-01',
        'items' => [['unit_price' => 4000]],
        ...$data,
    ]);
    $this->pay = fn (Invoice $invoice, int $amount, string $date = '2026-12-10') => app(RecordPayment::class)
        ->handle(['invoice_id' => $invoice->id, 'paid_at' => $date, 'amount' => $amount]);
    $this->project = fn (string $status = 'Finished', array $data = []): Project => $this->records->handle(Project::class, [
        'company_id' => $this->company->id,
        'status_id' => status(StatusScope::Project, $status)->id,
        ...$data,
    ]);
});

it('inherits company taxes and stores computed totals', function (): void {
    $invoice = ($this->invoice)(['subtotal' => 1, 'total' => 1, 'items' => [
        ['unit_price' => 3000, 'description' => '15M'],
        ['unit_price' => 1000, 'description' => 'PH2B'],
    ]]);

    expect($invoice->charges_tax)->toBeTrue()
        ->and($invoice->subtotal)->toBe(4000)
        ->and($invoice->tax_total)->toBe(355)
        ->and($invoice->total)->toBe(4355)
        ->and($invoice->items)->toHaveCount(2)
        ->and($invoice->taxes->sole()->only(['name', 'rate', 'amount']))
        ->toBe(['name' => 'Sales tax', 'rate' => 8875, 'amount' => 355]);
});

it('keeps tax snapshots when the catalog tax changes', function (): void {
    $invoice = ($this->invoice)();
    app(SaveCatalog::class)->handle(Tax::sole(), ['name' => 'New', 'rate' => 10000]);

    $updated = $this->invoices->handle(['discount' => 1000], $invoice);

    expect($updated->taxes->sole()->rate)->toBe(8875)
        ->and($updated->taxes->sole()->name)->toBe('Sales tax')
        ->and($updated->tax_total)->toBe(266)
        ->and($updated->total)->toBe(3266);
});

it('allows overriding, adding and removing taxes per invoice', function (): void {
    $tax = Tax::sole();
    $invoice = ($this->invoice)(['taxes' => [['tax_id' => $tax->id], ['name' => 'Custom', 'rate' => 5000]]]);
    expect($invoice->tax_total)->toBe(555);

    $none = $this->invoices->handle(['taxes' => []], $invoice);
    expect($none->taxes)->toBeEmpty()->and($none->total)->toBe(4000);
});

it('does not charge taxes when exempt or when the company does not charge', function (): void {
    expect(($this->invoice)(['is_tax_exempt' => true])->total)->toBe(4000);

    $this->company->update(['charges_tax' => false]);
    expect(($this->invoice)()->total)->toBe(4000);
});

it('replaces lines and soft deletes removed ones', function (): void {
    $invoice = ($this->invoice)(['items' => [['unit_price' => 1000], ['unit_price' => 2000]]]);
    [$first, $second] = $invoice->items->all();

    $updated = $this->invoices->handle(['items' => [
        ['id' => $second->id, 'unit_price' => 2500],
        ['unit_price' => 500],
    ]], $invoice);

    expect($updated->subtotal)->toBe(3000)
        ->and($updated->items->first()->id)->toBe($second->id)
        ->and(InvoiceItem::withTrashed()->find($first->id)->trashed())->toBeTrue();
});

it('rejects lines of another invoice and projects of another company', function (): void {
    $one = ($this->invoice)();
    $two = ($this->invoice)();

    expect(fn () => $this->invoices->handle(['items' => [['id' => $one->items->first()->id, 'unit_price' => 1]]], $two))
        ->toThrow(ValidationException::class);

    $other = ($this->project)('Estimate', ['company_id' => Company::where('name', 'Brookfield Properties')->sole()->id]);
    expect(fn () => ($this->invoice)(['items' => [['unit_price' => 1, 'project_id' => $other->id]]]))
        ->toThrow(ValidationException::class);
});

it('enforces unique invoice numbers but allows several drafts', function (): void {
    ($this->invoice)(['number' => '23051']);
    ($this->invoice)(['number' => '']);
    ($this->invoice)();

    expect(Invoice::whereNull('number')->count())->toBe(2)
        ->and(fn () => ($this->invoice)(['number' => ' 23051 ']))->toThrow(ValidationException::class);
});

it('rejects discounts above the subtotal and statuses of another scope', function (): void {
    expect(fn () => ($this->invoice)(['discount' => 4001]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->invoice)(['payment_status_id' => status(StatusScope::Project, 'Finished')->id]))
        ->toThrow(ValidationException::class);
});

it('marks the invoice paid once payments cover the total', function (): void {
    $invoice = ($this->invoice)();

    ($this->pay)($invoice, 4000);
    expect($invoice->fresh()->paymentStatus->name)->toBe('Invoiced');

    $last = ($this->pay)($invoice, 355, '2026-12-12');
    $paid = $invoice->fresh();
    expect($paid->paymentStatus->effect)->toBe(StatusEffect::Paid)
        ->and($paid->metrics(Days::date('2026-12-28'))->daysToPay)->toBe(11);

    $restored = app(RemovePayment::class)->handle($last);
    expect($restored->paymentStatus->id)->toBe($this->invoiced->id);
});

it('reopens a paid invoice whose total grows', function (): void {
    $invoice = ($this->invoice)();
    ($this->pay)($invoice, 4355);

    $updated = $this->invoices->handle(['items' => [['unit_price' => 5000]]], $invoice->fresh());

    expect($updated->paymentStatus->id)->toBe($this->invoiced->id)
        ->and(fn () => $this->invoices->handle(['items' => [['unit_price' => 100]]], $updated))->toThrow(ValidationException::class);
});

it('guards payment rules', function (): void {
    $draft = ($this->invoice)(['billing_date' => null]);
    $invoice = ($this->invoice)();
    $paidStatus = status(StatusScope::Payment, 'Paid');

    expect(fn () => ($this->pay)($draft, 100))->toThrow(ValidationException::class)
        ->and(fn () => ($this->pay)($invoice, 5000))->toThrow(ValidationException::class)
        ->and(fn () => $this->invoices->handle(['payment_status_id' => $paidStatus->id], $invoice))->toThrow(ValidationException::class);

    ($this->pay)($invoice, 100);
    expect(fn () => $this->invoices->handle(['billing_date' => null], $invoice->fresh()))->toThrow(ValidationException::class)
        ->and(fn () => app(DeleteRecord::class)->handle($invoice->fresh()))->toThrow(DomainRuleException::class, 'invoice_has_payments');

    $canceled = ($this->invoice)(['payment_status_id' => status(StatusScope::Payment, 'Canceled')->id]);
    expect(fn () => ($this->pay)($canceled, 100))->toThrow(ValidationException::class);
});

it('evaluates metrics and alerts from stored records', function (): void {
    $project = ($this->project)('Finished', ['start_date' => '2026-11-01', 'end_date' => '2026-11-20']);
    $invoice = ($this->invoice)([
        'discount' => 500,
        'is_tax_exempt' => true,
        'items' => [['unit_price' => 4000, 'project_id' => $project->id]],
    ]);
    $this->records->handle(Cost::class, ['invoice_id' => $invoice->id, 'project_id' => $project->id, 'type' => 'employee', 'amount' => 3000]);
    $this->records->handle(Cost::class, ['invoice_id' => $invoice->id, 'type' => 'operative', 'amount' => 1000]);
    $certificate = $this->records->handle(ExemptionCertificate::class, [
        'invoice_id' => $invoice->id,
        'status_id' => status(StatusScope::Certificate, 'Requested')->id,
    ]);

    $metrics = $invoice->fresh()->metrics(Days::date('2026-12-28'));

    expect($metrics->netProfit)->toBe(-500)
        ->and($metrics->delayDays)->toBe(27)
        ->and($metrics->certificatePendingDays)->toBe(27)
        ->and($metrics->missingInvoiceNumber)->toBeTrue()
        ->and(AlertRule::evaluator()->forInvoice($metrics))->toHaveCount(4);

    $this->records->handle($certificate, ['status_id' => status(StatusScope::Certificate, 'Received')->id, 'received_on' => '2026-12-05']);
    expect($invoice->fresh()->metrics(Days::date('2026-12-28'))->certificatePendingDays)->toBeNull();
});

it('validates projects and follow-ups', function (): void {
    expect(fn () => ($this->project)('Estimate', ['start_date' => '2026-12-10', 'end_date' => '2026-12-01']))
        ->toThrow(ValidationException::class)
        ->and(($this->project)('Estimate', ['end_date' => '2026-12-01'])->end_date->toDateString())->toBe('2026-12-01')
        ->and(fn () => $this->records->handle(FollowUp::class, ['followed_up_on' => '2026-12-01', 'note' => 'Call']))
        ->toThrow(ValidationException::class);

    $project = ($this->project)();
    $followUp = $this->records->handle(FollowUp::class, ['project_id' => $project->id, 'followed_up_on' => '2026-12-01', 'note' => 'Call']);
    app(DeleteRecord::class)->handle($project);
    expect($followUp->fresh()->trashed())->toBeTrue();
});

it('refuses to delete a project linked to an invoice', function (): void {
    $project = ($this->project)();
    $invoice = ($this->invoice)(['items' => [['unit_price' => 100, 'project_id' => $project->id]]]);

    expect(fn () => app(DeleteRecord::class)->handle($project))->toThrow(DomainRuleException::class, 'project_in_use');

    app(DeleteRecord::class)->handle($invoice);
    app(DeleteRecord::class)->handle($project);
    expect($project->fresh()->trashed())->toBeTrue();
});

it('builds the dashboard excluding canceled invoices and applying filters', function (): void {
    $this->travelTo('2026-12-28 12:00:00');
    $records = $this->records;

    $open = ($this->invoice)(['is_tax_exempt' => true]);
    $records->handle(Cost::class, ['invoice_id' => $open->id, 'type' => 'employee', 'amount' => 1000]);
    $paid = ($this->invoice)(['billing_date' => '2026-11-01']);
    ($this->pay)($paid, 4355);
    ($this->invoice)(['payment_status_id' => status(StatusScope::Payment, 'Canceled')->id]);
    ($this->invoice)(['company_id' => Company::where('name', 'Brookfield Properties')->sole()->id, 'items' => [['unit_price' => 10000]]]);

    $all = app(BuildDashboard::class)->handle();
    expect($all->invoiceCount)->toBe(3)
        ->and($all->revenue)->toBe(18000)
        ->and($all->netProfit)->toBe(17000)
        ->and($all->collected)->toBe(4355)
        ->and($all->pendingAmount)->toBe(4000 + 10888)
        ->and($all->pendingCount)->toBe(2)
        ->and($all->overdue)->toHaveCount(2)
        ->and(array_keys($all->monthly))->toBe(['2026-11', '2026-12']);

    $filtered = app(BuildDashboard::class)->handle(Days::date('2026-12-01'), Days::date('2026-12-31'), $this->company->id);
    expect($filtered->invoiceCount)->toBe(1)->and($filtered->netProfit)->toBe(3000);
});
