<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\Tokens\Events\AccessTokenRevoked;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;

describe('session mode', function (): void {
    it('logs the SPA into the session without issuing a token', function (): void {
        $user = User::factory()->create();

        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertOk()->assertExactJson(['two_factor' => false])->assertMatchesOpenApi('authentication.login');
        $this->assertAuthenticatedAs($user, 'web');
        expect(PersonalAccessToken::count())->toBe(0);
    });

    it('rejects a wrong password with 422', function (): void {
        $user = User::factory()->create();

        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => 'These credentials do not match our records.'])->assertMatchesOpenApi('authentication.login');
        $this->assertGuest('web');
    });

    it('locks the login out with 429 after five failed attempts', function (?string $fortifyLoginLimiter): void {
        config()->set('fortify.limiters.login', $fortifyLoginLimiter);
        Event::fake([Lockout::class]);
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable()->assertMatchesOpenApi('authentication.login');
        }
        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertTooManyRequests()->assertHeader('Retry-After')->assertMatchesOpenApi('authentication.login');
        Event::assertDispatchedTimes(Lockout::class, 1);
        $this->assertGuest('web');
    })->with([
        'Fortify\'s published config' => 'login',
        'no Fortify login limiter' => null,
    ]);

    it('takes the login limit from the config', function (): void {
        config(['authentication.rate_limiting.login.per_email_and_ip' => ['max' => 2, 'per_seconds' => 60]]);
        $user = User::factory()->create();

        foreach (range(1, 2) as $attempt) {
            $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        }
        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertTooManyRequests()->assertMatchesOpenApi('authentication.login');
    });

    it('limits the login per email address, not per IP address alone', function (): void {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        }
        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $otherUser->email, 'password' => 'password']);

        $response->assertOk()->assertMatchesOpenApi('authentication.login');
    });

    it('invalidates the session on logout', function (): void {
        $user = User::factory()->create();
        $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertMatchesOpenApi('authentication.login');

        $response = $this->fromSpa()->postJson('/api/auth/logout');

        $response->assertNoContent()->assertMatchesOpenApi('authentication.logout');
        $this->forgetAuthenticatedUsers();
        $this->fromSpa()->getJson('/api/user')->assertUnauthorized()->assertMatchesOpenApi('authentication.user');
    });
});

describe('token mode', function (): void {
    it('returns an access token with its expiry instead of a session', function (): void {
        $this->freezeTime();
        $user = User::factory()->create();

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertOk()
            ->assertJson(['two_factor' => false, 'expires_at' => now()->addDays(30)->toJSON()])
            ->assertJsonStructure(['two_factor', 'token', 'expires_at'])
            ->assertMatchesOpenApi('authentication.login');
        expect($response->headers->getCookies())->toBe([])
            ->and($user->tokens()->count())->toBe(1);
    });

    it('ignores remember', function (): void {
        $user = User::factory()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])->assertOk()->assertMatchesOpenApi('authentication.login');

        expect($user->fresh()->getAttribute('remember_token'))->toBeNull();
    });

    it('names the token after the device name, or else the user agent', function (): void {
        $user = User::factory()->create();

        $this->loginForToken($user, input: ['device_name' => 'Ada’s phone']);
        $this->withHeader('User-Agent', 'TestBrowser/1.0')->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertMatchesOpenApi('authentication.login');

        expect($user->tokens()->orderBy('id')->pluck('name')->all())->toBe(['Ada’s phone', 'TestBrowser/1.0']);
    });

    it('authenticates a later request with the access token, never with a session', function (): void {
        $user = User::factory()->create();
        $token = $this->loginForToken($user);

        $this->getJson('/api/user')->assertUnauthorized()->assertMatchesOpenApi('authentication.user');
        $this->forgetAuthenticatedUsers();
        $response = $this->withToken($token)->getJson('/api/user');

        $response->assertOk()->assertJson(['id' => $user->id])->assertMatchesOpenApi('authentication.user');
        expect(auth('sanctum')->user()->currentAccessToken())->toBeInstanceOf(PersonalAccessToken::class);
    });

    it('revokes only the current token on logout', function (): void {
        Event::fake([AccessTokenRevoked::class]);
        $user = User::factory()->create();
        $currentToken = $this->loginForToken($user);
        $otherToken = $this->loginForToken($user);

        $response = $this->withToken($currentToken)->postJson('/api/auth/logout');

        $response->assertNoContent()->assertMatchesOpenApi('authentication.logout');
        $this->forgetAuthenticatedUsers();
        $this->withToken($currentToken)->getJson('/api/user')->assertUnauthorized()->assertMatchesOpenApi('authentication.user');
        $this->forgetAuthenticatedUsers();
        $this->withToken($otherToken)->getJson('/api/user')->assertOk()->assertMatchesOpenApi('authentication.user');
        Event::assertDispatched(AccessTokenRevoked::class, fn (AccessTokenRevoked $event): bool => $event->user->is($user) && $event->reason === 'logout');
    });
});

it('does not log in a user without a password, whatever password is sent', function (string $password, string $invalidField): void {
    $user = User::factory()->withoutPassword()->create();

    $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password]);

    $response->assertUnprocessable()->assertJsonValidationErrorFor($invalidField)->assertMatchesOpenApi('authentication.login');
    expect($user->tokens()->count())->toBe(0);
})->with([
    'any password' => ['password', 'email'],
    'an empty password' => ['', 'password'],
]);
