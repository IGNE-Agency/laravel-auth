<?php

declare(strict_types=1);

use Igne\Auth\Http\Middleware\AcceptJson;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Sessions\Http\Middleware\StartHeaderSession;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware([AcceptJson::class, 'api', StartHeaderSession::class, 'auth:sanctum', 'password.confirm'])
        ->get('confirmed-area', fn (): array => ['confirmed' => true]);
});

it('confirms the password of a bearer client through its header session', function (): void {
    $token = $this->loginForToken(User::factory()->create());
    $this->letIdentityConfirmationLapse();
    $this->withToken($token);

    $before = $this->getJson('/confirmed-area');
    $confirmation = $this->postJson('/api/user/confirm-password', ['password' => 'password']);
    $after = $this->getJson('/confirmed-area');

    $before->assertStatus(423);
    $confirmation->assertCreated()->assertMatchesOpenApi('authentication.password.confirm.store');
    $after->assertOk();
});

it('reports the confirmation status of a bearer client', function (): void {
    $token = $this->loginForToken(User::factory()->create());
    $this->letIdentityConfirmationLapse();
    $this->withToken($token);

    $before = $this->getJson('/api/user/confirmed-password-status');
    $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated()->assertMatchesOpenApi('authentication.password.confirm.store');
    $after = $this->getJson('/api/user/confirmed-password-status');

    $before->assertOk()->assertExactJson(['confirmed' => false])->assertMatchesOpenApi('authentication.password.confirmation');
    $after->assertOk()->assertExactJson(['confirmed' => true])->assertMatchesOpenApi('authentication.password.confirmation');
});

it('rejects a wrong password with 422', function (): void {
    $token = $this->loginForToken(User::factory()->create());
    $this->letIdentityConfirmationLapse();

    $response = $this->withToken($token)->postJson('/api/user/confirm-password', ['password' => 'wrong']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['password' => 'The provided password was incorrect.'])->assertMatchesOpenApi('authentication.password.confirm.store');
    $this->getJson('/confirmed-area')->assertStatus(423);
});

it('does not share a confirmation between tokens', function (): void {
    $user = User::factory()->create();
    $confirmedToken = $this->loginForToken($user);
    $otherToken = $this->loginForToken($user);
    $this->letIdentityConfirmationLapse();
    $this->withToken($confirmedToken)->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated()->assertMatchesOpenApi('authentication.password.confirm.store');
    $this->forgetAuthenticatedUsers();

    $response = $this->withToken($otherToken)->getJson('/confirmed-area');

    $response->assertStatus(423);
});

it('limits password confirmations to five a minute per user', function (): void {
    $token = $this->loginForToken(User::factory()->create());
    $this->letIdentityConfirmationLapse();
    $this->withToken($token);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/user/confirm-password', ['password' => 'wrong'])->assertUnprocessable();
    }
    $response = $this->postJson('/api/user/confirm-password', ['password' => 'password']);

    $response->assertTooManyRequests()->assertHeader('Retry-After')->assertMatchesOpenApi('authentication.password.confirm.store');
    $this->getJson('/confirmed-area')->assertStatus(423);
});

describe('the lockout', function (): void {
    beforeEach(function (): void {
        config([
            'authentication.lockout.max_failures' => 2,
            'authentication.rate_limiting.password_confirmation.per_user.max' => 100,
        ]);
    });

    it('rejects even the right password once wrong passwords locked it', function (): void {
        $user = User::factory()->create();
        $token = $this->loginForToken($user);
        $this->letIdentityConfirmationLapse();
        $this->withToken($token);

        $this->postJson('/api/user/confirm-password', ['password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/user/confirm-password', ['password' => 'wrong'])->assertUnprocessable();
        $response = $this->postJson('/api/user/confirm-password', ['password' => 'password']);

        $response->assertUnprocessable()->assertMatchesOpenApi('authentication.password.confirm.store');
        expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::Password))->not->toBeNull();
    });

    it('rejects even the right authenticator code once wrong codes locked it', function (): void {
        $user = User::factory()->withoutPassword()->withTwoFactorAuthentication()->create();
        $this->actingAs($user, 'sanctum');
        $this->letIdentityConfirmationLapse();

        $this->postJson('/api/user/confirm-password', ['password' => '000000'])->assertUnprocessable();
        $this->postJson('/api/user/confirm-password', ['password' => '000000'])->assertUnprocessable();
        $response = $this->postJson('/api/user/confirm-password', ['password' => $this->twoFactorCode($user)]);

        $response->assertUnprocessable()->assertMatchesOpenApi('authentication.password.confirm.store');
        expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::TwoFactor))->not->toBeNull();
    });

    it('starts the code count over after a right authenticator code', function (): void {
        $user = User::factory()->withoutPassword()->withTwoFactorAuthentication()->create();
        $this->actingAs($user, 'sanctum');
        $this->letIdentityConfirmationLapse();

        $this->postJson('/api/user/confirm-password', ['password' => '000000'])->assertUnprocessable();
        $this->postJson('/api/user/confirm-password', ['password' => $this->twoFactorCode($user)])->assertCreated();
        $this->letIdentityConfirmationLapse();
        $this->postJson('/api/user/confirm-password', ['password' => '000000'])->assertUnprocessable();

        expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::TwoFactor))->toBeNull();
    });
});
