<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Notification;

it('lets a user set up two-factor authentication right after logging in with an emailed code', function (): void {
    Notification::fake();
    $user = User::factory()->withoutPassword()->create();
    $this->postJson('/api/auth/magic-link', ['email' => $user->email])->assertAccepted()->assertMatchesOpenApi('authentication.magic-link');
    $token = $this->loginForToken($user, $this->lastMagicLinkNotification($user)->code);

    $response = $this->withToken($token)->postJson('/api/user/two-factor-authentication');

    $response->assertOk()->assertMatchesOpenApi('authentication.two-factor.enable');
    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

it('lets an SPA set up two-factor authentication right after logging in', function (): void {
    $user = User::factory()->create();
    $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertMatchesOpenApi('authentication.login');

    $response = $this->fromSpa()->postJson('/api/user/two-factor-authentication');

    $response->assertOk()->assertMatchesOpenApi('authentication.two-factor.enable');
});

it('answers 423 identity_confirmation_required to a token client once its login is longer ago than the window', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $challenge = $this->loginForChallenge($user);
    $token = $this->passChallenge($challenge, ['code' => $this->twoFactorCode($user)])->assertOk()->json('token');
    $this->letIdentityConfirmationLapse();

    $response = $this->withToken($token)->deleteJson('/api/user/two-factor-authentication');

    $response->assertStatus(423)
        ->assertExactJson(['message' => 'Confirm your identity to continue.', 'code' => 'identity_confirmation_required'])
        ->assertMatchesOpenApi('authentication.two-factor.disable');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('answers 423 identity_confirmation_required to an SPA once its login is longer ago than the window', function (): void {
    $user = User::factory()->create();
    $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertMatchesOpenApi('authentication.login');
    $this->letIdentityConfirmationLapse();

    $response = $this->fromSpa()->postJson('/api/user/two-factor-authentication');

    $response->assertStatus(423)->assertJsonPath('code', 'identity_confirmation_required')->assertMatchesOpenApi('authentication.two-factor.enable');
    expect($user->fresh()->two_factor_secret)->toBeNull();
});

it('counts a passed two-factor challenge at login as a confirmation', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $challenge = $this->loginForChallenge($user);
    $token = $this->passChallenge($challenge, ['code' => $this->twoFactorCode($user)])->assertOk()->json('token');

    $response = $this->withToken($token)->deleteJson('/api/user/two-factor-authentication');

    $response->assertOk()->assertMatchesOpenApi('authentication.two-factor.disable');
});

it('counts a step-up as a confirmation', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $token = $user->createToken('phone')->plainTextToken;
    $this->withToken($token)->postJson('/api/auth/two-factor-challenge', ['code' => $this->twoFactorCode($user)])->assertOk()->assertMatchesOpenApi('authentication.two-factor.challenge');
    $this->forgetAuthenticatedUsers();

    $response = $this->withToken($token)->deleteJson('/api/user/two-factor-authentication');

    $response->assertOk()->assertMatchesOpenApi('authentication.two-factor.disable');
});

it('does not count a session restored from a remember-me cookie as a confirmation', function (): void {
    $user = User::factory()->create(['remember_token' => 'remember-token']);
    $recaller = $user->getAuthIdentifier().'|remember-token|'.$user->getAuthPassword();
    $recallerName = auth('web')->getRecallerName();
    $this->forgetAuthenticatedUsers();

    $response = $this->fromSpa()
        ->withCredentials()
        ->withCookie($recallerName, $recaller)
        ->postJson('/api/user/two-factor-authentication');

    $response->assertStatus(423)->assertJsonPath('code', 'identity_confirmation_required')->assertMatchesOpenApi('authentication.two-factor.enable');
    $this->assertAuthenticatedAs($user, 'web');
});

it('accepts a confirmation from the confirm-password route', function (): void {
    $user = User::factory()->create();
    $token = $this->loginForToken($user);
    $this->letIdentityConfirmationLapse();
    $this->withToken($token)->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated()->assertMatchesOpenApi('authentication.password.confirm.store');

    $response = $this->withToken($token)->postJson('/api/user/two-factor-authentication');

    $response->assertOk()->assertMatchesOpenApi('authentication.two-factor.enable');
});
