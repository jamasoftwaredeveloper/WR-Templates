<?php

use App\Models\DeviceSession;
use App\Models\User;
use Wr\Core\Enums\DefaultRole;

function login($test, $user, string $password = TEST_PASSWORD)
{
    return $test->api(null, 'POST', 'auth/login', ['email' => $user->email, 'password' => $password, 'device_name' => 'office']);
}

it('signs in and reports the profile without secrets', function (): void {
    $user = account(DefaultRole::Standard);

    $session = login($this, $user)->assertOk()->json();
    $me = $this->api($session['access_token'], 'GET', 'auth/me')->assertOk()->json('data');

    expect($me['id'])->toBe($user->id)
        ->and($me['permissions'])->toContain('operations.edit')->not->toContain('users.manage')
        ->and($me)->not->toHaveKey('password')
        ->and(DeviceSession::query()->sole()->refresh_token_hash)->not->toBe($session['refresh_token']);
});

it('rejects wrong credentials and inactive accounts', function (): void {
    $user = account();
    login($this, $user, 'wrong')->assertUnprocessable()->assertJsonValidationErrors('email');

    $inactive = account(attributes: ['is_active' => false]);
    login($this, $inactive)->assertUnprocessable();

    $this->api(null, 'GET', 'auth/me')->assertUnauthorized();
});

it('rotates tokens on refresh and refuses reuse', function (): void {
    $session = login($this, account())->json();

    $next = $this->api(null, 'POST', 'auth/refresh', ['refresh_token' => $session['refresh_token']])->assertOk()->json();

    $this->api($session['access_token'], 'GET', 'auth/me')->assertUnauthorized();
    $this->api($next['access_token'], 'GET', 'auth/me')->assertOk();
    $this->api(null, 'POST', 'auth/refresh', ['refresh_token' => $session['refresh_token']])->assertUnauthorized();

    $this->travel(61)->minutes();
    $this->api($next['access_token'], 'GET', 'auth/me')->assertUnauthorized();
    $renewed = $this->api(null, 'POST', 'auth/refresh', ['refresh_token' => $next['refresh_token']])->assertOk()->json();

    $this->travel(31)->days();
    $this->api(null, 'POST', 'auth/refresh', ['refresh_token' => $renewed['refresh_token']])->assertUnauthorized();
});

it('revokes the device session on logout', function (): void {
    $session = login($this, account())->json();

    $this->api($session['access_token'], 'POST', 'auth/logout')->assertNoContent();
    $this->api($session['access_token'], 'GET', 'auth/me')->assertUnauthorized();
    $this->api(null, 'POST', 'auth/refresh', ['refresh_token' => $session['refresh_token']])->assertUnauthorized();
});

it('changes the password and closes other devices', function (): void {
    $user = account();
    $session = login($this, $user)->json();
    $other = $this->api(null, 'POST', 'auth/login', ['email' => $user->email, 'password' => TEST_PASSWORD, 'device_name' => 'phone'])->json();

    $this->api($session['access_token'], 'PUT', 'auth/password', ['current_password' => TEST_PASSWORD, 'password' => 'Another12345'])
        ->assertNoContent();

    $this->api($session['access_token'], 'GET', 'auth/me')->assertOk();
    $this->api($other['access_token'], 'GET', 'auth/me')->assertUnauthorized();
});

it('answers in the requested language', function (): void {
    $user = account(attributes: ['locale' => 'es']);

    $this->api(null, 'GET', 'auth/me', [], ['X-Locale' => 'es'])->assertJsonPath('message', 'Tu sesión no es válida. Inicia sesión de nuevo.');
    $this->api(tokenFor($user), 'GET', 'users')->assertForbidden()->assertJsonPath('message', 'No tienes permiso para hacer esto.');
});

it('limits repeated sign-in attempts', function (): void {
    $user = account();

    foreach (range(1, 5) as $attempt) {
        login($this, $user, 'wrong')->assertUnprocessable();
    }

    login($this, $user, 'wrong')->assertTooManyRequests();
});

it('creates the first super admin from the console', function (): void {
    $this->artisan('wr:create-super-admin', ['email' => 'Boss@Example.test', 'name' => 'Boss'])
        ->expectsQuestion('Password', TEST_PASSWORD)
        ->assertSuccessful();

    expect(User::query()->where('email', 'boss@example.test')->sole()->accessPolicy()->isSuperAdmin())->toBeTrue();
});
