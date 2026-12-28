<?php

declare(strict_types=1);

use Igne\Auth\Feature;
use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\Tests\Support\WithFeatureContexts;
use Illuminate\Support\Facades\Route;

uses(WithFeatureContexts::class);

/**
 * The routes of each feature, by route name without the context prefix.
 *
 * @return array<string, list<string>>
 */
function routesByFeature(): array
{
    return [
        Feature::MagicLink->value => ['magic-link', 'password.confirm.code'],
        Feature::TwoFactor->value => [
            'two-factor.enable', 'two-factor.disable', 'two-factor.confirm', 'two-factor.qr-code', 'two-factor.secret-key',
            'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes', 'devices.index', 'devices.destroy',
        ],
        Feature::PasswordReset->value => ['password.email', 'password.update'],
        Feature::PasswordUpdate->value => ['user-password.update'],
        Feature::Sessions->value => ['sessions.index', 'sessions.destroy', 'sessions.destroy-others'],
        Feature::Registration->value => ['register'],
        Feature::EmailVerification->value => ['verification.verify', 'verification.send'],
        Feature::EmailChange->value => ['email-change.confirm', 'email-change.revert', 'user-email.update'],
        Feature::AccountDeletion->value => ['user.destroy'],
        Feature::NewDeviceNotification->value => [],
    ];
}

/**
 * The routes every context has, whatever it offers.
 *
 * @return list<string>
 */
function routesOfEveryContext(): array
{
    return ['login', 'logout', 'two-factor.challenge', 'user', 'password.confirm.store', 'password.confirmation'];
}

/**
 * @return list<string>
 */
function routeNamesOf(string $context): array
{
    $prefix = "authentication.{$context}.";

    return collect(Route::getRoutes()->getRoutes())
        ->map(static fn (Illuminate\Routing\Route $route): ?string => $route->getName())
        ->filter(static fn (?string $name): bool => is_string($name) && str_starts_with($name, $prefix))
        ->map(static fn (string $name): string => substr($name, strlen($prefix)))
        ->sort()
        ->values()
        ->all();
}

it('registers only the routes every context has when a context offers no feature', function (): void {
    expect(routeNamesOf('only_none'))->toEqualCanonicalizing(routesOfEveryContext());
});

it('registers a feature\'s own routes and no other feature\'s when a context offers only that feature', function (Feature $feature): void {
    expect(routeNamesOf("only_{$feature->value}"))
        ->toEqualCanonicalizing([...routesOfEveryContext(), ...routesByFeature()[$feature->value]]);
})->with(Feature::cases());

it('does not serve a feature\'s routes in a context without it', function (string $method, string $uri, int $status = 404): void {
    $this->json($method, "/api/only/none/{$uri}")->assertStatus($status);
})->with([
    'magic link' => ['POST', 'auth/magic-link'],
    'registration' => ['POST', 'auth/register'],
    'email verification' => ['POST', 'auth/verify-email'],
    'email change link' => ['POST', 'auth/email-change/confirm'],
    'password reset link' => ['POST', 'auth/forgot-password'],
    'password reset' => ['POST', 'auth/reset-password'],
    'two-factor setup' => ['POST', 'user/two-factor-authentication'],
    'trusted devices' => ['GET', 'user/devices'],
    'sessions' => ['GET', 'user/sessions'],
    'password update' => ['PUT', 'user/password'],
    'email change' => ['PATCH', 'user/email'],
    'account deletion, next to GET /user' => ['DELETE', 'user', 405],
    'confirmation code' => ['POST', 'user/confirm-password/code'],
]);

it('asks for a recent identity confirmation on the two-factor routes only when "confirm_password" is on', function (): void {
    $user = User::factory()->create();
    $this->withToken($user->createToken('Phone')->plainTextToken);

    $this->postJson('/api/user/two-factor-authentication')->assertStatus(423);
    $this->postJson('/api/two-factor-without-confirmation/user/two-factor-authentication')->assertOk();
});

it('returns a feature\'s user fields only in a context that offers the feature', function (string $context, array $featureFields): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();

    $response = $this->withToken($user->createToken('Phone')->plainTextToken)->getJson("/api/only/{$context}/user");

    $response->assertOk()->assertMatchesOpenApi('authentication.user');
    expect(array_keys($response->json()))->toEqualCanonicalizing(['id', 'email', 'confirmation_method', ...$featureFields]);
})->with(function (): array {
    $fieldsByFeature = [
        Feature::TwoFactor->value => ['two_factor_enabled', 'two_factor_required'],
        Feature::EmailVerification->value => ['email_verified'],
    ];
    $cases = ['no feature' => ['none', []]];

    foreach (Feature::cases() as $feature) {
        $cases[$feature->value] = [str_replace('_', '-', $feature->value), $fieldsByFeature[$feature->value] ?? []];
    }

    return $cases;
});
