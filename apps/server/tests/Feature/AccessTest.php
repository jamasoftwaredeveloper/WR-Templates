<?php

use App\Models\User;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Models\Role;

function roleId(DefaultRole $role): string
{
    return Role::query()->where('key', $role->value)->value('id');
}

function newUser(DefaultRole $role = DefaultRole::Standard): array
{
    return ['name' => 'New', 'email' => 'New@Example.test', 'password' => TEST_PASSWORD, 'role_ids' => [roleId($role)]];
}

it('lets an admin manage standard users', function (): void {
    $admin = tokenFor(account(DefaultRole::Admin));

    $user = $this->api($admin, 'POST', 'users', newUser())->assertCreated()->json('data');
    expect($user['email'])->toBe('new@example.test')->and($user['version'])->toBe(1)->and($user)->not->toHaveKey('password');

    $token = tokenFor(User::query()->findOrFail($user['id']));
    $this->api($admin, 'PATCH', "users/{$user['id']}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->api($token, 'GET', 'auth/me')->assertUnauthorized();

    $this->api($admin, 'GET', 'users?search=New')->assertOk()->assertJsonPath('total', 1);
    $this->api($admin, 'DELETE', "users/{$user['id']}")->assertOk()->assertJsonPath('outcome', 'deleted');
    expect(User::query()->find($user['id']))->toBeNull();
});

it('stops admins from managing admins and super admins', function (): void {
    $admin = tokenFor(account(DefaultRole::Admin));
    $other = account(DefaultRole::Admin);
    $super = account(DefaultRole::SuperAdmin);

    $this->api($admin, 'POST', 'users', newUser(DefaultRole::Admin))->assertForbidden();
    $this->api($admin, 'PATCH', "users/{$other->id}", ['name' => 'X'])->assertForbidden();
    $this->api($admin, 'DELETE', "users/{$super->id}")->assertForbidden();

    $standard = account();
    $this->api($admin, 'PATCH', "users/{$standard->id}", ['role_ids' => [roleId(DefaultRole::SuperAdmin)]])->assertForbidden();

    $this->api(tokenFor($super), 'POST', 'users', newUser(DefaultRole::Admin))->assertCreated();
});

it('keeps at least one super admin and protects the caller account', function (): void {
    $super = account(DefaultRole::SuperAdmin);
    $token = tokenFor($super);

    $this->api($token, 'DELETE', "users/{$super->id}")->assertUnprocessable();
    $this->api($token, 'PATCH', "users/{$super->id}", ['role_ids' => [roleId(DefaultRole::Admin)]])
        ->assertUnprocessable()->assertJsonValidationErrors('role_ids');
});

it('validates user input', function (): void {
    $admin = tokenFor(account(DefaultRole::Admin));

    $this->api($admin, 'POST', 'users', [...newUser(), 'password' => 'short'])->assertJsonValidationErrors('password');
    $this->api($admin, 'POST', 'users', newUser())->assertCreated();
    $this->api($admin, 'POST', 'users', newUser())->assertJsonValidationErrors('email');
});

it('restricts role management to super admins', function (): void {
    $admin = tokenFor(account(DefaultRole::Admin));
    $super = tokenFor(account(DefaultRole::SuperAdmin));
    $role = ['name' => 'Viewer', 'key' => 'viewer', 'rank' => 5, 'permissions' => ['operations.view']];

    $this->api($admin, 'GET', 'roles')->assertOk()->assertJsonCount(3, 'data');
    $this->api($admin, 'POST', 'roles', $role)->assertForbidden();

    $created = $this->api($super, 'POST', 'roles', $role)->assertCreated()->json('data');
    $this->api($super, 'PATCH', "roles/{$created['id']}", ['permissions' => ['operations.view', 'catalogs.view']])
        ->assertOk()->assertJsonCount(2, 'data.permissions');
    $this->api($super, 'PATCH', "roles/{$created['id']}", ['permissions' => ['admins.manage']])->assertUnprocessable();

    account(Role::query()->findOrFail($created['id']));
    $this->api($super, 'DELETE', "roles/{$created['id']}")->assertOk()->assertJsonPath('outcome', 'deactivated');
    $this->api($super, 'DELETE', 'roles/'.roleId(DefaultRole::Standard))->assertUnprocessable()->assertJsonPath('code', 'locked_role');
});
