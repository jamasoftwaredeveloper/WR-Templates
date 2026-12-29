<?php

use App\Models\Template;
use App\Models\User;
use App\Services\PasswordService;
use App\Support\Templates;
use Tests\TestCase;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Database\Seeders\CoreSeeder;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Role;
use Wr\Core\Models\Status;

pest()->extend(TestCase::class)->in('Feature');

const TEST_PASSWORD = 'Secret12345';

function signedIn(DefaultRole $role = DefaultRole::SuperAdmin): User
{
    app(CoreSeeder::class)->run(app(SaveCatalog::class));
    withYearTemplates();

    $account = User::query()->create([
        'name' => 'Tester',
        'email' => 'tester@wr.test',
        'locale' => 'en',
        'is_active' => true,
    ]);
    $account->roleAssignments()->create([
        'role_id' => Role::query()->where('key', $role->value)->value('id'),
    ]);
    app(PasswordService::class)->set($account, TEST_PASSWORD);

    test()->actingAs($account);
    session(['locale' => 'en']);
    app()->setLocale('en');

    return $account;
}

function status(StatusScope $scope, string $name): Status
{
    return Status::query()->within($scope)->where('name', $name)->firstOrFail();
}

function withYearTemplates(int $year = 2026, bool $select = true): void
{
    foreach (Templates::sheets() as $sheet) {
        if (! Template::query()->where('sheet', $sheet)->where('year', $year)->exists()) {
            Templates::create($sheet, $year);
        }
    }

    if (! $select) {
        return;
    }

    foreach (Templates::sheets() as $sheet) {
        $template = Template::query()->where('sheet', $sheet)->where('year', $year)->first();

        if ($template) {
            Templates::select($template);
        }
    }
}
