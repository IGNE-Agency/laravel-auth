<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\User;

it('returns the authenticated user without a wrapper', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    $token = $this->loginForToken($user);

    $response = $this->withToken($token)->getJson('/api/user');

    $response->assertOk()->assertExactJson([
        'id' => $user->id,
        'email' => 'ada@example.com',
        'confirmation_method' => 'password',
        'two_factor_enabled' => false,
        'two_factor_required' => false,
        'email_verified' => true,
    ])->assertMatchesOpenApi('authentication.user');
});

it('tells whether the user set up two-factor authentication and must have it', function (): void {
    config(['authentication.contexts.default.features.two_factor.required' => true]);
    $user = User::factory()->withTwoFactorAuthentication()->create();

    $response = $this->withToken($user->createToken('test')->plainTextToken)->getJson('/api/user');

    $response->assertOk()->assertJson(['two_factor_enabled' => true, 'two_factor_required' => true])->assertMatchesOpenApi('authentication.user');
});

it('tells how the user confirms their identity', function (Closure $makeUser, ?string $confirmationMethod): void {
    $user = $makeUser();

    $response = $this->withToken($user->createToken('test')->plainTextToken)->getJson('/api/user');

    $response->assertOk()->assertJsonPath('confirmation_method', $confirmationMethod)->assertMatchesOpenApi('authentication.user');
})->with([
    'a user with a password, who may also use codes' => [fn (): User => User::factory()->create(), 'password'],
    'a user without a password, with two-factor authentication' => [fn (): User => User::factory()->withoutPassword()->withTwoFactorAuthentication()->create(), 'totp'],
    'a user without a password' => [fn (): User => User::factory()->withoutPassword()->create(), 'magic_link'],
    'a user with neither' => [fn (): User => User::factory()->withoutPassword()->withoutMagicLinks()->create(), null],
]);

it('answers a guest with a JSON 401, even without an Accept header', function (): void {
    $response = $this->get('/api/user');

    $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.'])->assertMatchesOpenApi('authentication.user');
});

it('answers a failed login with JSON, even without an Accept header', function (): void {
    $user = User::factory()->create();

    $response = $this->post('/api/auth/login', ['email' => $user->email, 'password' => 'wrong']);

    $response->assertUnprocessable()->assertJsonValidationErrorFor('email')->assertMatchesOpenApi('authentication.login');
});

it('keeps every answer of the package out of caches, errors included', function (): void {
    $user = User::factory()->create();

    $login = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);
    $current = $this->withToken((string) $login->json('token'))->getJson('/api/user');
    $this->flushHeaders();
    $failed = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong']);

    foreach ([$login, $current, $failed] as $response) {
        expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
            ->and($response->headers->getCacheControlDirective('private'))->toBeTrue();
    }
});
