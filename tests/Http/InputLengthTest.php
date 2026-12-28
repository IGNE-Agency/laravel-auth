<?php

declare(strict_types=1);

use Igne\Auth\IdentityConfirmation\ConfirmIdentity;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

it('rejects an over-long credential with 422', function (string $method, string $uri, array $input, string $field, string $routeName): void {
    $response = $this->json($method, $uri, $input);

    $response->assertUnprocessable()->assertJsonValidationErrors([$field => 'must not be greater than'])->assertMatchesOpenApi($routeName);
})->with([
    'login email' => ['POST', '/api/auth/login', ['email' => Str::repeat('a', 250).'@example.com', 'password' => 'password'], 'email', 'authentication.login'],
    'login password' => ['POST', '/api/auth/login', ['email' => 'user@example.com', 'password' => Str::repeat('a', 1025)], 'password', 'authentication.login'],
    'login token' => ['POST', '/api/auth/login', ['token' => Str::repeat('a', 256)], 'token', 'authentication.login'],
    'verification token' => ['POST', '/api/auth/verify-email', ['token' => Str::repeat('a', 256)], 'token', 'authentication.verification.verify'],
    'email change token' => ['POST', '/api/auth/email-change/confirm', ['token' => Str::repeat('a', 256)], 'token', 'authentication.email-change.confirm'],
    'email change revert token' => ['POST', '/api/auth/email-change/revert', ['token' => Str::repeat('a', 256)], 'token', 'authentication.email-change.revert'],
    'forgotten password email' => ['POST', '/api/auth/forgot-password', ['email' => Str::repeat('a', 250).'@example.com'], 'email', 'authentication.password.email'],
    'reset token' => ['POST', '/api/auth/reset-password', ['token' => Str::repeat('a', 256), 'email' => 'user@example.com', 'password' => 'new-password', 'password_confirmation' => 'new-password'], 'token', 'authentication.password.update'],
    'reset password' => ['POST', '/api/auth/reset-password', ['token' => 'token', 'email' => 'user@example.com', 'password' => Str::repeat('a', 1025), 'password_confirmation' => Str::repeat('a', 1025)], 'password', 'authentication.password.update'],
]);

it('rejects an over-long current or new password with 422', function (string $field): void {
    $token = $this->loginForToken(User::factory()->create());
    $longPassword = Str::repeat('a', 1025);

    $response = $this->withToken($token)->putJson('/api/user/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
        $field => $longPassword,
        ...($field === 'password' ? ['password_confirmation' => $longPassword] : []),
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors([$field => 'must not be greater than'])->assertMatchesOpenApi('authentication.user-password.update');
})->with(['current_password', 'password']);

it('rejects an over-long two-factor code with 422', function (string $field): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $challenge = $this->loginForChallenge($user);

    $response = $this->passChallenge($challenge, [$field => Str::repeat('a', 256)]);

    $response->assertUnprocessable()->assertJsonValidationErrors([$field => 'must not be greater than']);
})->with(['code', 'recovery_code']);

it('does not confirm the identity with an over-long password', function (): void {
    $longPassword = Str::repeat('a', 1025);
    $user = User::factory()->create(['password' => Hash::make($longPassword)]);

    expect(app(ConfirmIdentity::class)($user, $longPassword))->toBeFalse();
});
