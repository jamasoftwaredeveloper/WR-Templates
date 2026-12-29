<?php

use App\Forms\Schemas;
use App\Livewire;
use App\Models\Template;
use App\Support\RecordWriter;
use App\Support\Templates;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Livewire\Livewire as Page;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Building;
use Wr\Core\Models\BuildingAlias;
use Wr\Core\Models\Company;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;
use Wr\Core\Models\Tax;
use Wr\Core\Sync\Entity;

function project(): Project
{
    Templates::bind('projects');

    return app(RecordWriter::class)->save(Entity::Projects, [
        'company_id' => Company::query()->where('name', 'Avalon')->value('id'),
        'status_id' => status(StatusScope::Project, 'Finished')->id,
        'description' => 'Lobby windows',
        'start_date' => '2026-11-01',
    ]);
}

function sheetRow(): SheetRow
{
    Templates::bind('avalon');

    return app(RecordWriter::class)->save(Entity::SheetRows, [
        'status_id' => status(StatusScope::Payment, 'Invoiced')->id,
        'description' => 'Apt 15M',
        'invoice_number' => '23051',
        'subtotal' => 5700,
    ]);
}

it('requires signing in', function (): void {
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('projects'))->assertRedirect(route('login'));
    $this->get(route('login'))->assertOk();
});

it('signs in', function (): void {
    signedIn();
    auth()->logout();

    Page::test(Livewire\Login::class)
        ->set('email', 'tester@wr.test')
        ->set('password', TEST_PASSWORD)
        ->call('signIn')
        ->assertRedirect(route('dashboard'));

    expect(auth()->user()?->email)->toBe('tester@wr.test');
});

it('renders every page', function (): void {
    signedIn();
    $project = project();
    $row = sheetRow();

    foreach (['dashboard', 'projects', 'avalon', 'brookfield', 'catalogs', 'menus', 'users', 'roles', 'account'] as $route) {
        $this->get(route($route))->assertOk();
    }

    foreach (['invoices', 'invoices/new', 'pending-payment', 'payments', 'follow-ups'] as $route) {
        $this->get('/'.$route)->assertRedirect('/projects');
    }

    foreach (array_keys(Schemas::catalogs()) as $catalog) {
        $this->get(route('catalogs', $catalog))->assertOk();
    }

    $this->get(route('avalon'))->assertSee('23051')->assertDontSee(__('ui.invoices.new'));
    $this->get(route('projects'))->assertDontSee(__('ui.invoices.new'))->assertSee(__('ui.view'))->assertSee(__('ui.edit'))->assertSee(__('ui.delete'));
    Page::test(Livewire\Projects::class)->call('edit', $project->id)->assertSee('Lobby windows');
    Page::test(Livewire\SheetRows::class)->call('edit', $row->id)->assertSee('Apt 15M');
});

it('filters and summarizes project records without losing details', function (): void {
    signedIn();
    $project = project();
    $project->update(['estimate_number' => 'EST-88', 'building_id' => Building::query()->where('name', 'AVA Fort Greene')->value('id')]);

    $this->get(route('projects'))
        ->assertSee(__('ui.projects.metrics.total'))
        ->assertSee(__('ui.projects.tabs.all'))
        ->assertSee('Lobby windows')
        ->assertSee(__('ui.fields.employer_payment'))
        ->assertSee(__('ui.fields.operative_cost'))
        ->assertSee(__('ui.fields.payment_status_id'))
        ->assertSee(__('ui.fields.project_status_id'))
        ->assertSee(__('ui.view'));

    Page::test(Livewire\Projects::class)
        ->set('search', 'Fort Greene')
        ->assertSee('Lobby windows')
        ->call('setTab', 'active')
        ->assertDontSee('Lobby windows')
        ->call('setTab', 'completed')
        ->assertSee('Lobby windows')
        ->call('setTab', 'all')
        ->call('sortBy', 'estimate')
        ->assertSet('sort', 'estimate')
        ->call('toggleColumn', 'description')
        ->assertSee('Lobby windows');
});

it('filters and summarizes sheet, catalog, user and role lists', function (): void {
    signedIn();
    $row = sheetRow();

    $this->get(route('avalon'))
        ->assertSee(__('ui.list.metrics.total'))
        ->assertSee(__('ui.list.tabs.all'))
        ->assertSee('23051')
        ->assertSee(__('ui.view'));

    Page::test(Livewire\SheetRows::class)
        ->set('search', '23051')
        ->assertSee('Apt 15M')
        ->call('setTab', 'completed')
        ->assertDontSee('Apt 15M')
        ->call('setTab', 'pending')
        ->assertSee('Apt 15M')
        ->call('sortBy', 'invoice')
        ->assertSet('sort', 'invoice')
        ->call('toggleColumn', 'description')
        ->assertSee('Apt 15M');

    $this->get(route('brookfield'))->assertSee(__('ui.list.metrics.total'));
    $this->get(route('catalogs'))
        ->assertSee(__('ui.list.metrics.active'))
        ->assertSee('Avalon');

    Page::test(Livewire\Catalogs::class, ['catalog' => 'companies'])
        ->set('search', 'Avalon')
        ->assertSee('Avalon')
        ->call('setTab', 'inactive')
        ->assertDontSee('Avalon')
        ->call('setTab', 'active')
        ->assertSee('Avalon');

    $this->get(route('users'))->assertSee(__('ui.list.metrics.total'))->assertSee('Tester');
    $this->get(route('roles'))->assertSee(__('ui.list.metrics.system'))->assertSee('Super admin');

    expect($row->invoice_number)->toBe('23051');
});

it('views and logically deletes sheet records', function (): void {
    signedIn();
    $project = project();
    $row = sheetRow();

    Page::test(Livewire\Projects::class)
        ->call('view', $project->id)
        ->assertSet('viewing', true)
        ->assertSee('Lobby windows')
        ->call('save')
        ->assertSet('open', true);

    Page::test(Livewire\Projects::class)->call('delete', $project->id);
    expect(Project::query()->whereKey($project->id)->exists())->toBeFalse()
        ->and(Project::withTrashed()->whereKey($project->id)->exists())->toBeTrue();

    Page::test(Livewire\SheetRows::class)->call('delete', $row->id);
    expect(SheetRow::query()->whereKey($row->id)->exists())->toBeFalse()
        ->and(SheetRow::withTrashed()->whereKey($row->id)->exists())->toBeTrue();

    $this->get(route('projects'))->assertDontSee('Lobby windows');
    $this->get(route('avalon'))->assertDontSee('23051');
});

it('creates, edits and retires catalog entries', function (): void {
    signedIn();

    Page::test(Livewire\Catalogs::class, ['catalog' => 'taxes'])
        ->call('create')
        ->set('form.name', 'City tax')
        ->set('form.rate', '2.5')
        ->call('save')
        ->assertHasNoErrors();

    $tax = Tax::query()->where('name', 'City tax')->sole();
    expect($tax->rate)->toBe(2500);

    Page::test(Livewire\Catalogs::class, ['catalog' => 'taxes'])
        ->call('edit', $tax->id)
        ->set('form.rate', 'abc')
        ->call('save')
        ->assertHasErrors('form.rate')
        ->call('delete', $tax->id);

    expect(Tax::query()->where('name', 'City tax')->exists())->toBeFalse();
});

it('manages company taxes and building aliases', function (): void {
    signedIn();
    $tax = Tax::query()->first();

    Page::test(Livewire\Catalogs::class, ['catalog' => 'companies'])
        ->call('create')
        ->set('form.name', 'Acme')
        ->set('form.tax_ids', [$tax->id])
        ->call('save')
        ->assertHasNoErrors();

    expect(Company::query()->where('name', 'Acme')->sole()->companyTaxes()->count())->toBe(1);

    $building = Building::query()->first();
    Page::test(Livewire\Catalogs::class, ['catalog' => 'buildings'])->call('edit', $building->id)->assertSee('Aliases');
    Page::test(Livewire\Related::class, ['entity' => 'building_aliases', 'parentKey' => 'building_id', 'parentId' => $building->id])
        ->call('create')->set('form.alias', 'Tower A')->call('save')->assertHasNoErrors();

    expect(BuildingAlias::query()->count())->toBe(1);
});

it('creates projects and changes their status', function (): void {
    signedIn();
    $company = Company::query()->first();

    Page::test(Livewire\Projects::class)
        ->call('create')
        ->set('form.company_id', $company->id)
        ->set('form.description', 'New job')
        ->call('save')
        ->assertHasNoErrors();

    $project = Project::query()->sole();
    $approved = status(StatusScope::Project, 'Approved');

    Page::test(Livewire\Projects::class)->call('changeStatus', $project->id, $approved->id);
    expect($project->fresh()->status_id)->toBe($approved->id);
});

it('records the invoice number and sheet amounts without creating an invoice', function (): void {
    signedIn();
    $company = Company::query()->where('name', 'Avalon')->value('id');

    Page::test(Livewire\Projects::class)
        ->call('create')
        ->set('form.company_id', $company)
        ->set('form.invoice_number', '2222')
        ->set('form.subtotal', '40')
        ->set('form.employer_payment', '10')
        ->set('form.operative_cost', '5')
        ->call('save')
        ->assertHasNoErrors();

    $project = Project::query()->where('invoice_number', '2222')->sole();
    expect($project->tax_value)->toBe(355)
        ->and($project->total)->toBe(4355)
        ->and($project->net_income)->toBe(2500);

    Page::test(Livewire\SheetRows::class)
        ->call('create')
        ->set('form.description', 'Apt 15M')
        ->set('form.invoice_number', '23051')
        ->set('form.subtotal', '57')
        ->call('save')
        ->assertHasNoErrors();

    $row = SheetRow::query()->sole();
    expect($row->invoice_number)->toBe('23051')
        ->and($row->tax_value)->toBe(506)
        ->and($row->total)->toBe(6206);

    $this->get(route('projects'))->assertSee('2222')->assertDontSee('Nueva factura');
    $this->get(route('avalon'))->assertSee('23051')->assertDontSee('Nueva factura');
});

it('blocks forbidden actions for standard users', function (): void {
    signedIn(DefaultRole::Standard);

    $this->get(route('users'))->assertForbidden();
    $this->get(route('menus'))->assertForbidden();
    Page::test(Livewire\Catalogs::class, ['catalog' => 'taxes'])->call('create')->assertSet('open', false)->assertHasErrors('general');

    $project = project();
    Page::test(Livewire\Projects::class)->call('delete', $project->id)->assertHasErrors('general');
    expect(Project::query()->count())->toBe(1);
});

it('switches languages', function (): void {
    signedIn();
    Page::test(Livewire\Account::class)->call('setLocale', 'es');

    $this->get(route('projects'))->assertSee('WR GENERAL');
});

it('uses Excel sheet names and lets them be renamed', function (): void {
    signedIn();

    $this->get(route('projects'))
        ->assertSee('WR GENERAL')
        ->assertSee('Avalon')
        ->assertSee('Brookfield Properties')
        ->assertSee('MASTER LIST')
        ->assertSee('INDICATORS')
        ->assertDontSee('GESTION')
        ->assertDontSee('INV PEND PAYMENT');

    Page::test(Livewire\Menus::class)
        ->set('labels.projects', 'Trabajos WR')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('projects'))->assertSee('Trabajos WR');

    Page::test(Livewire\Menus::class)
        ->set('labels.projects', '')
        ->call('save')
        ->assertHasErrors('labels.projects');

    Page::test(Livewire\Menus::class)->call('restore');
    $this->get(route('projects'))->assertSee('WR GENERAL');
});

it('has the same translations in both languages', function (): void {
    $keys = fn (string $locale): array => array_keys(Arr::dot(require lang_path("{$locale}/ui.php")));

    expect($keys('es'))->toEqualCanonicalizing($keys('en'));
});

it('lists yearly templates with year filter and pagination', function (): void {
    signedIn();
    Templates::leave('projects');

    foreach (range(2015, 2025) as $year) {
        Templates::create('projects', $year);
    }

    $this->get(route('projects'))
        ->assertSee(__('ui.templates.search'))
        ->assertSee(__('ui.templates.year'))
        ->assertSee('WR GENERAL 2026')
        ->assertSee(__('ui.next'));

    Page::test(Livewire\Projects::class)
        ->assertSee('WR GENERAL 2026')
        ->assertDontSee('WR GENERAL 2015')
        ->call('nextPage')
        ->assertSee('WR GENERAL 2015')
        ->assertSee('WR GENERAL 2016')
        ->set('templateYearFilter', '2020')
        ->assertSee('WR GENERAL 2020')
        ->assertDontSee('WR GENERAL 2025')
        ->set('templateSearch', '2015')
        ->assertDontSee('WR GENERAL 2020')
        ->call('clearTemplateFilters')
        ->set('templateSearch', '2015')
        ->assertSee('WR GENERAL 2015')
        ->assertDontSee('WR GENERAL 2020');

    Templates::leave('avalon');
    $this->get(route('avalon'))->assertSee(__('ui.templates.search'))->assertSee('Avalon 2026');

    Templates::leave('brookfield');
    $this->get(route('brookfield'))->assertSee(__('ui.templates.search'))->assertSee('Brookfield Properties 2026');
});

it('keeps yearly templates isolated', function (): void {
    signedIn();
    Templates::leave('projects');

    $this->get(route('projects'))->assertSee(__('ui.templates.create'))->assertDontSee('Lobby windows');

    Page::test(Livewire\Projects::class)
        ->set('templateYear', '2027')
        ->set('templateLabel', 'WR GENERAL 2027')
        ->call('createTemplate')
        ->assertHasNoErrors();

    $project = project();
    expect($project->fresh()->template_id)->toBe(Template::query()->where('sheet', 'projects')->where('year', 2027)->value('id'));

    $this->get(route('projects'))->assertSee('Lobby windows')->assertSee('WR GENERAL 2027');

    Page::test(Livewire\Projects::class)->call('leaveTemplate');
    Templates::select(Template::query()->where('sheet', 'projects')->where('year', 2026)->firstOrFail());
    $this->get(route('projects'))->assertDontSee('Lobby windows');
});

it('keeps MASTER LIST shared across years', function (): void {
    signedIn();

    $this->get(route('catalogs'))
        ->assertSee('Avalon')
        ->assertDontSee(__('ui.templates.create'));

    expect(Template::query()->where('sheet', 'catalogs')->exists())->toBeFalse();

    Templates::leave('projects');
    Page::test(Livewire\Projects::class)
        ->set('templateYear', '2027')
        ->call('createTemplate')
        ->assertHasNoErrors();

    expect(Company::query()->where('name', 'Avalon')->count())->toBe(1)
        ->and(Template::query()->where('sheet', 'catalogs')->exists())->toBeFalse();

    Page::test(Livewire\Projects::class)->call('create')->assertSee('Avalon');
    $this->get(route('catalogs'))->assertSee('Avalon')->assertDontSee('MASTER LIST 2027');
});

it('logically deletes a yearly template and its rows', function (): void {
    signedIn();
    $project = project();
    $template = Template::query()->where('sheet', 'projects')->where('year', 2026)->firstOrFail();

    Page::test(Livewire\Projects::class)
        ->call('deleteTemplate', $template->id)
        ->assertRedirect(route('projects'));

    expect(Template::query()->whereKey($template->id)->exists())->toBeFalse()
        ->and(Template::withTrashed()->whereKey($template->id)->exists())->toBeTrue()
        ->and(Project::withTrashed()->whereKey($project->id)->value('deleted_at'))->not->toBeNull();
});

it('downloads import templates and exports the yearly sheet', function (): void {
    signedIn();
    project();
    sheetRow();

    $this->get(route('sheets.template', 'projects'))
        ->assertOk()
        ->assertDownload();

    $this->get(route('sheets.export', 'projects'))
        ->assertOk()
        ->assertDownload();

    $this->get(route('projects'))
        ->assertSee(__('ui.transfer.template'))
        ->assertSee(__('ui.transfer.export'))
        ->assertSee(__('ui.transfer.import'));

    $this->get(route('avalon'))->assertSee(__('ui.transfer.export'));
    $this->get(route('brookfield'))->assertSee(__('ui.transfer.template'));
});

it('imports a yearly workbook and shows collections on the dashboard', function (): void {
    signedIn();
    Templates::bind('projects');

    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wr-general-import.xlsx';
    Xlsx::write($path, [
        'WR GENERAL' => [
            ['WR GENERAL CONTRACTOR - 2026'],
            [],
            ['# ITEM', 'Payment Status', 'Project Status', 'Building', 'Project', 'Type of service', 'DESCRIPTION', '# Estimate', 'Start Date', 'Final Date', '# Invoice', 'Billing date', 'Sub Total Invoice Value', 'Tax Value', 'Total Invoice Value', 'Employer payment', 'Operative cost', 'Apply Tax value', 'Net Income', 'Payment Date', 'Type of Payment', 'Payment receipt #', 'Tax exception', 'Tax Exception Certificate Status'],
            [1, 'Invoiced', 'Finished', '303 East 83Rd', 'Ext. Window Clenaing', 'EX WC', 'Lobby windows', 1111, null, null, 2222, 46367, 40, 3.55, 43.55, 10, 5, null, null, null, null, null, 'No Apply', null],
            [2],
        ],
    ]);

    Page::test(Livewire\Projects::class)
        ->call('openImport')
        ->set('importFile', UploadedFile::fake()->createWithContent('records.xlsx', (string) file_get_contents($path)))
        ->call('importYear')
        ->assertHasNoErrors()
        ->assertSet('importResult.created', 1);

    $imported = Project::query()->where('invoice_number', '2222')->sole();
    expect($imported->item_number)->toBe(1)
        ->and($imported->tax_value)->toBe(355)
        ->and($imported->total)->toBe(4355)
        ->and($imported->net_income)->toBe(2500)
        ->and($imported->billing_date?->format('Y-m-d'))->toBe('2026-12-11');

    Templates::bind('avalon');
    $avalon = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wr-avalon-import.xlsx';
    Xlsx::write($avalon, [
        'Avalon' => [
            ['Status', 'Building', 'Type of service', 'Description', '#invoice', 'PO Status', 'PO#', 'Submission Date', 'Subtotal', 'Tax Value', 'Total Invoice Value', 'Follow up Date', 'Estimate', 'Comment'],
            ['Paid', 'Avalon clinton S', 'Unit Window Cleaning', '15M', 20160, 'Done', null, null, 57, null, null, null, null, null],
            ['Follow - up', 'Ava White plains', 'Unit Window Cleaning', '1015', 19916, 'NOT SYSTEM', null, '2026-11-01', 554.8, null, null, '2026-12-01', null, null],
        ],
    ]);

    Page::test(Livewire\SheetRows::class)
        ->call('openImport')
        ->set('importFile', UploadedFile::fake()->createWithContent('avalon.xlsx', (string) file_get_contents($avalon)))
        ->call('importYear')
        ->assertHasNoErrors()
        ->assertSet('importResult.created', 2);

    expect(SheetRow::query()->where('invoice_number', '19916')->sole()->total)->toBe(60404);

    $this->get(route('dashboard'))
        ->assertSee(__('ui.dashboard.pending'))
        ->assertSee(__('ui.profit'))
        ->assertSee(__('ui.dashboard.monthly'))
        ->assertSee(__('ui.list.filters'))
        ->assertSee(__('ui.dashboard.report_excel'))
        ->assertSee(__('ui.dashboard.report_pdf'))
        ->assertSee('303 East 83Rd')
        ->assertSee('19916');

    Page::test(Livewire\Dashboard::class)
        ->assertSee('303 East 83Rd')
        ->assertSee('19916')
        ->set('sheet', 'projects')
        ->assertSee('303 East 83Rd')
        ->assertDontSee('19916')
        ->set('sheet', 'avalon')
        ->assertSee('19916')
        ->assertDontSee('303 East 83Rd')
        ->set('collection', 'paid')
        ->assertDontSee('19916')
        ->call('clearFilters')
        ->assertSee('303 East 83Rd')
        ->assertSee('19916');

    $excel = $this->get(route('dashboard.excel', ['year' => 2026]))
        ->assertOk()
        ->assertDownload('indicadores-2026.xlsx');
    $workbook = Xlsx::read($excel->getFile()->getPathname());
    expect($workbook)->toHaveKeys([
        __('ui.dashboard.report_sheet_summary'),
        __('ui.dashboard.report_sheet_monthly'),
        __('ui.dashboard.report_sheet_receivables'),
    ]);
    $receivables = collect($workbook[__('ui.dashboard.report_sheet_receivables')])->pluck('cells')->flatten()->implode(' ');
    expect($receivables)->toContain('303 East 83Rd')->toContain('19916');
    $zip = new ZipArchive;
    expect($zip->open($excel->getFile()->getPathname()))->toBeTrue();
    expect($zip->locateName('xl/charts/chart1.xml'))->not->toBeFalse()
        ->and($zip->getFromName('xl/charts/chart1.xml'))->toContain('<c:chart')
        ->and($zip->getFromName('xl/styles.xml'))->toContain('FF1F4B99');
    $zip->close();

    $filtered = $this->get(route('dashboard.excel', ['year' => 2026, 'sheet' => 'projects']))
        ->assertOk()
        ->assertDownload();
    $filteredRows = collect(Xlsx::read($filtered->getFile()->getPathname())[__('ui.dashboard.report_sheet_receivables')])->pluck('cells')->flatten()->implode(' ');
    expect($filteredRows)->toContain('303 East 83Rd')->not->toContain('19916');

    $pdf = $this->get(route('dashboard.pdf', ['year' => 2026]))
        ->assertOk()
        ->assertDownload('indicadores-2026.pdf');
    $pdfBinary = (string) file_get_contents($pdf->getFile()->getPathname());
    expect(substr($pdfBinary, 0, 4))->toBe('%PDF')
        ->and($pdfBinary)->toContain('/Image');

    @unlink($path);
    @unlink($avalon);
});
