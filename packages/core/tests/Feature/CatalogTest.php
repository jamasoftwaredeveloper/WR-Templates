<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Wr\Core\Actions\RetireCatalog;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Actions\SaveRecord;
use Wr\Core\Database\Seeders\CoreSeeder;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;
use Wr\Core\Enums\CostType;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\ProfitSign;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Building;
use Wr\Core\Models\Company;
use Wr\Core\Models\Project;
use Wr\Core\Models\ProjectType;
use Wr\Core\Models\Role;
use Wr\Core\Models\RoleUser;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;
use Wr\Core\Models\User;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->save = app(SaveCatalog::class);
    $this->retire = app(RetireCatalog::class);
});

it('gives every table the sync columns', function (): void {
    $tables = collect(Schema::getTables())->pluck('name')->reject(fn ($t) => $t === 'migrations' || str_starts_with($t, 'sqlite_'));

    expect($tables)->toHaveCount(23);

    foreach ($tables as $table) {
        expect(Schema::hasColumns($table, ['id', 'version', 'created_at', 'updated_at', 'deleted_at']))->toBeTrue($table);
    }
});

it('seeds catalogs once', function (): void {
    $count = Status::count();
    $this->seed(CoreSeeder::class);

    expect(Status::count())->toBe($count)
        ->and(Tax::sole()->rate)->toBe(8875)
        ->and(AlertRule::count())->toBe(6)
        ->and(Company::first()->id[14])->toBe('7');
});

it('resolves user permissions from roles', function (): void {
    $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com']);
    $role = Role::where('key', DefaultRole::Standard->value)->sole();
    RoleUser::create(['role_id' => $role->id, 'user_id' => $user->id]);

    expect($user->hasPermission(Permission::OperationsEdit))->toBeTrue()
        ->and($user->hasPermission(Permission::UsersManage))->toBeFalse();

    $user->update(['is_active' => false]);
    expect($user->hasPermission(Permission::OperationsEdit))->toBeFalse();
});

it('protects the super admin role', function (): void {
    $role = Role::where('key', DefaultRole::SuperAdmin->value)->sole();

    expect(fn () => $this->save->handle($role, ['permissions' => []]))->toThrow(ValidationException::class)
        ->and(fn () => $this->retire->handle($role))->toThrow(DomainRuleException::class);
});

it('rejects duplicate names regardless of case and spacing', function (): void {
    expect(fn () => $this->save->handle(ProjectType::class, ['name' => '  ext. WINDOW   cleaning ']))
        ->toThrow(ValidationException::class);
});

it('finds buildings by alias and prevents alias collisions', function (): void {
    $building = Building::findByName('AVALON CLINTON S');
    $this->save->alias(['building_id' => $building->id, 'alias' => 'Avalon Clinton South']);

    expect(Building::findByName('avalon clinton south')->id)->toBe($building->id)
        ->and(fn () => $this->save->handle(Building::class, ['name' => 'Avalon Clinton South']))->toThrow(ValidationException::class)
        ->and(fn () => $this->save->alias(['building_id' => $building->id, 'alias' => 'lincoln']))->toThrow(ValidationException::class);

    $this->save->handle($building, ['address' => 'NY']);
    expect($building->fresh()->address)->toBe('NY');
});

it('syncs company taxes', function (): void {
    $company = Company::where('name', 'Avalon')->sole();
    $other = $this->save->handle(Tax::class, ['name' => 'Local', 'rate' => 1000]);

    $this->save->handle($company, ['tax_ids' => [$other->id]]);
    $this->save->handle($company->fresh(), ['contact' => 'Office']);

    expect($company->companyTaxes()->pluck('tax_id')->all())->toBe([$other->id]);
});

it('soft deletes unused catalogs and deactivates used ones', function (): void {
    $unused = $this->save->handle(ProjectType::class, ['name' => 'Unused']);
    expect($this->retire->handle($unused))->toBe(RetirementOutcome::Deleted)
        ->and(ProjectType::withTrashed()->find($unused->id)->trashed())->toBeTrue()
        ->and($this->save->handle(ProjectType::class, ['name' => 'Unused'])->exists)->toBeTrue();

    $tax = Tax::sole();
    expect($this->retire->handle($tax))->toBe(RetirementOutcome::Deactivated)
        ->and($tax->fresh()->is_active)->toBeFalse();
});

it('keeps an inactive catalog value already in use but blocks new use', function (): void {
    $company = Company::where('name', 'Avalon')->sole();
    $records = app(SaveRecord::class);
    $type = ProjectType::first();
    $data = ['company_id' => $company->id, 'status_id' => status(StatusScope::Project, 'Estimate')->id, 'project_type_id' => $type->id];
    $project = $records->handle(Project::class, $data);

    $this->retire->handle($type);

    expect($records->handle($project, ['description' => 'Ok'])->description)->toBe('Ok')
        ->and(fn () => $records->handle(Project::class, $data))->toThrow(ValidationException::class);
});

it('limits status effects by scope and keeps required statuses', function (): void {
    expect(fn () => $this->save->handle(Status::class, ['scope' => 'project', 'name' => 'X', 'effect' => 'paid']))
        ->toThrow(ValidationException::class);

    $paid = status(StatusScope::Payment, 'Paid');
    expect(fn () => $this->save->handle($paid, ['effect' => 'none']))->toThrow(ValidationException::class)
        ->and(fn () => $this->retire->handle($paid))->toThrow(DomainRuleException::class);

    $this->save->handle($paid->fresh(), ['name' => 'Collected']);
    expect(Status::withEffect(StatusScope::Payment, StatusEffect::Paid)->name)->toBe('Collected');
});

it('requires a threshold for day-based alerts', function (): void {
    expect(fn () => $this->save->handle(AlertRule::class, [
        'name' => 'Custom', 'kind' => 'payment_delay', 'severity' => 'warning', 'color' => '#000000',
    ]))->toThrow(ValidationException::class);
});

it('translates every enum and error in both languages', function (): void {
    $enums = [AlertKind::class, AlertSeverity::class, CostType::class, DefaultRole::class, Permission::class,
        ProfitSign::class, RetirementOutcome::class, StatusEffect::class, StatusScope::class];

    foreach ($enums as $enum) {
        foreach ($enum::cases() as $case) {
            foreach (['en', 'es'] as $locale) {
                expect($case->label($locale))->not->toStartWith('wr::');
            }
        }
    }

    $en = require __DIR__.'/../../lang/en/errors.php';
    $es = require __DIR__.'/../../lang/es/errors.php';
    expect(array_keys($es))->toEqualCanonicalizing(array_keys($en));

    $used = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        preg_match_all("/(?:DomainRuleException\\('|wr::errors\\.)([a-z_]+)/", file_get_contents($file->getPathname()), $matches);
        $used = [...$used, ...$matches[1]];
    }

    expect($used)->not->toBeEmpty()
        ->and(array_diff($used, array_keys($en)))->toBeEmpty();
});
