<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

it('changes the password of a bearer client', function (): void {
    $user = User::factory()->create();
    $token = $this->loginForToken($user);

    $response = $this->withToken($token)->putJson('/api/user/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertOk()->assertMatchesOpenApi('authentication.user-password.update');
    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

it('checks the current password of a bearer client', function (): void {
    $user = User::factory()->create();
    $token = $this->loginForToken($user);

    $response = $this->withToken($token)->putJson('/api/user/password', [
        'current_password' => 'wrong',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password' => 'The password is incorrect.'])
        ->assertMatchesOpenApi('authentication.user-password.update');
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('forbids a user without a password with 403', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $token = $user->createToken('Laptop')->plainTextToken;

    $response = $this->withToken($token)->putJson('/api/user/password', [
        'current_password' => '',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertForbidden()->assertExactJson([
        'message' => 'Your account does not use a password.',
        'code' => 'password_unavailable',
    ])->assertMatchesOpenApi('authentication.user-password.update');
    expect($user->fresh()->password)->toBeNull();
});

it('rejects a new password that does not match its confirmation with 422', function (): void {
    $user = User::factory()->create();
    $token = $this->loginForToken($user);

    $response = $this->withToken($token)->putJson('/api/user/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'other-password',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['password'])->assertMatchesOpenApi('authentication.user-password.update');
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('limits password changes to five a minute per user', function (): void {
    $user = User::factory()->create();
    $token = $this->loginForToken($user);
    $this->withToken($token);
    $input = ['current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password'];

    foreach (range(1, 5) as $attempt) {
        $this->putJson('/api/user/password', $input)->assertUnprocessable();
    }
    $response = $this->putJson('/api/user/password', [...$input, 'current_password' => 'password']);

    $response->assertTooManyRequests()->assertHeader('Retry-After')->assertMatchesOpenApi('authentication.user-password.update');
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('logs the user out of their other sessions and tokens, and keeps the current one', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $currentToken = $this->loginForToken($user);
    $otherToken = $this->loginForToken($user);
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    $this->withToken($currentToken)->putJson('/api/user/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk()->assertMatchesOpenApi('authentication.user-password.update');

    $this->forgetAuthenticatedUsers();
    $this->withToken($otherToken)->getJson('/api/user')->assertUnauthorized()->assertMatchesOpenApi('authentication.user');
    $this->forgetAuthenticatedUsers();
    $this->withToken($currentToken)->getJson('/api/user')->assertOk()->assertMatchesOpenApi('authentication.user');
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

it('keeps the SPA session the password was changed in', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $user->createToken('phone');
    $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertMatchesOpenApi('authentication.login');

    $this->fromSpa()->putJson('/api/user/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk()->assertMatchesOpenApi('authentication.user-password.update');

    $this->fromSpa()->getJson('/api/user')->assertOk()->assertMatchesOpenApi('authentication.user');
    expect($user->tokens()->count())->toBe(0);
});
