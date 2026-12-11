<?php

declare(strict_types=1);

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\Tests\Support\OpenApiDocument;
use Igne\Auth\Tests\Support\WithAdminContext;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

uses(WithAdminContext::class);

it('registers the routes of the features the context offers only', function (): void {
    expect(Route::has('authentication.admin.login'))->toBeTrue()
        ->and(Route::has('authentication.admin.two-factor.challenge'))->toBeTrue()
        ->and(Route::has('authentication.admin.user-password.update'))->toBeTrue()
        ->and(Route::has('authentication.admin.password.email'))->toBeFalse()
        ->and(Route::has('authentication.admin.magic-link'))->toBeFalse()
        ->and(Route::has('authentication.admin.two-factor.enable'))->toBeFalse()
        ->and(Route::has('authentication.admin.sessions.index'))->toBeFalse()
        ->and(Route::has('authentication.password.email'))->toBeTrue();
});

it('documents the context\'s routes only', function (): void {
    $paths = OpenApiDocument::generate()['paths'];

    expect($paths)->toHaveKey('/admin/auth/login')
        ->and($paths['/admin/auth/login']['post']['summary'])->toBe($paths['/auth/login']['post']['summary'])
        ->and($paths)->not->toHaveKey('/admin/auth/forgot-password')
        ->and($paths)->toHaveKey('/auth/forgot-password');
})->skip(! OpenApiDocument::isAvailable(), 'Scramble is not installed.');

it('logs a user in on the context\'s routes', function (): void {
    $user = User::factory()->create();

    $this->postJson('/api/admin/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonStructure(['token']);
});

it('still challenges a user who set two-factor authentication up, in a context without the feature', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();

    $challenge = $this->postJson('/api/admin/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJson(['two_factor' => true])
        ->json('challenge');
    $this->forgetAuthenticatedUsers();

    $this->withHeader('X-Auth-Challenge', (string) $challenge)
        ->postJson('/api/admin/auth/two-factor-challenge', ['code' => $this->twoFactorCode($user)])
        ->assertOk()
        ->assertJsonStructure(['token']);
});

it('does not require two-factor setup in a context without the feature', function (): void {
    config(['authentication.contexts.default.features.two_factor.required' => true]);
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/admin/user')->assertOk();
    $this->forgetAuthenticatedUsers();
    $this->withToken($token)->getJson('/api/user')->assertOk();
    $this->forgetAuthenticatedUsers();
    $this->withToken($token)->putJson('/api/user/password', [])->assertForbidden()->assertJson(['code' => 'two_factor_setup_required']);
});

it('counts login attempts per context', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertTooManyRequests();
    $this->postJson('/api/admin/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
});

it('sets Fortify up for the context on its routes and puts the app\'s config back afterwards', function (): void {
    Route::group([Contexts::ROUTE_ACTION => 'admin'], static function (): void {
        Route::get('admin-probe', static fn (): array => [
            'context' => app(Contexts::class)->current()->name,
            'features' => config('fortify.features'),
        ]);
    });
    Route::get('app-probe', static fn (): array => [
        'context' => app(Contexts::class)->current()->name,
        'features' => config('fortify.features'),
    ]);
    $appFeatures = config('fortify.features');

    $this->getJson('/admin-probe')->assertExactJson([
        'context' => 'admin',
        'features' => [Features::updatePasswords(), Features::twoFactorAuthentication()],
    ]);

    expect(config('fortify.features'))->toBe($appFeatures)
        ->and(app(Contexts::class)->current()->name)->toBe('default');

    $this->getJson('/app-probe')->assertExactJson(['context' => 'default', 'features' => $appFeatures]);
});

it('resets the two-factor authentication of a user in the named context', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();

    $this->artisan('authentication:two-factor:reset', ['user' => $user->email, '--context' => 'admin'])->assertSuccessful();

    expect($user->fresh()?->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('rejects an unknown context in the reset command', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();

    expect(fn () => $this->artisan('authentication:two-factor:reset', ['user' => $user->email, '--context' => 'nope'])->run())
        ->toThrow(InvalidArgumentException::class, 'No authentication context is named [nope].');
});
