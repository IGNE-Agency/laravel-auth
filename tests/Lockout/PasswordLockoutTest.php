<?php

declare(strict_types=1);

use Igne\Auth\Audit\AuditEvent;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Lockout\Notifications\LockoutNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'authentication.lockout.max_failures' => 3,
        'authentication.rate_limiting.login.per_email_and_ip.max' => 100,
        'authentication.rate_limiting.login.per_email.max' => 100,
    ]);
});

/**
 * Send a token-mode login from the given IP address.
 *
 * @param  array<string, string>  $headers
 */
function passwordLogin(User $user, string $password, string $ip = '10.0.0.1', array $headers = []): TestResponse
{
    $response = test()->flushHeaders()
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withHeaders($headers)
        ->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password]);

    app('auth')->forgetGuards();

    return $response;
}

function lockPassword(User $user): void
{
    collect(range(1, 3))->each(fn (int $attempt) => passwordLogin($user, 'wrong', "10.0.1.{$attempt}")->assertUnprocessable());
}

describe('password lockout', function (): void {
    it('locks the password after wrong ones in a row from any IP address, and then refuses even the right one like a wrong one', function (): void {
        $this->freezeSecond();
        Notification::fake();
        $user = User::factory()->create();

        lockPassword($user);
        $locked = passwordLogin($user, 'password', '10.0.2.1');

        $locked->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.'])
            ->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(0);
        Notification::assertSentTo($user, LockoutNotification::class, fn (LockoutNotification $notification): bool => $notification->method === LockoutMethod::Password);
        expect(AuditLog::query()->where('event', AuditEvent::MethodLockedOut)->sole()->metadata)->toMatchArray(['method' => 'password']);
    });

    it('opens the password again when the lock ends, and doubles the next lock until a login with it', function (): void {
        $this->freezeSecond();
        $user = User::factory()->create();
        lockPassword($user);

        $this->travel(15)->minutes();
        lockPassword($user);
        $this->travel(15)->minutes();
        $stillLocked = app(Lockout::class)->lockedUntil($user, LockoutMethod::Password);
        $this->travel(15)->minutes();

        expect($stillLocked)->not->toBeNull();
        passwordLogin($user, 'password')->assertOk();
    });

    it('starts the count over after a login with the password', function (): void {
        $user = User::factory()->create();

        passwordLogin($user, 'wrong')->assertUnprocessable();
        passwordLogin($user, 'wrong')->assertUnprocessable();
        passwordLogin($user, 'password')->assertOk();
        passwordLogin($user, 'wrong')->assertUnprocessable();
        passwordLogin($user, 'wrong')->assertUnprocessable();

        passwordLogin($user, 'password')->assertOk();
    });

    it('keeps logging in a device the account logged in on before, without counting its failures', function (): void {
        $user = User::factory()->create();
        $knownDevice = passwordLogin($user, 'password')->assertOk()->assertMatchesOpenApi('authentication.login')->json('known_device');
        lockPassword($user);

        passwordLogin($user, 'wrong', '10.0.3.1', ['X-Known-Device' => $knownDevice])->assertUnprocessable();
        passwordLogin($user, 'wrong', '10.0.3.1', ['X-Known-Device' => $knownDevice])->assertUnprocessable();
        $knownLogin = passwordLogin($user, 'password', '10.0.3.1', ['X-Known-Device' => $knownDevice]);

        expect($knownDevice)->toBeString();
        $knownLogin->assertOk()->assertMatchesOpenApi('authentication.login');
        passwordLogin($user, 'password', '10.0.4.1')->assertUnprocessable();
    });

    it('gives a session-mode device a cookie that keeps it logging in', function (): void {
        $user = User::factory()->create();
        $login = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);
        $knownDevice = $login->assertOk()->assertExactJson(['two_factor' => false])->getCookie('known_device')?->getValue();
        $this->forgetAuthenticatedUsers();
        $this->flushSession();
        lockPassword($user);

        $knownLogin = $this->fromSpa()->withCredentials()->withCookie('known_device', (string) $knownDevice)->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        expect($knownDevice)->toBeString();
        $knownLogin->assertOk()->assertMatchesOpenApi('authentication.login');
        $this->assertAuthenticatedAs($user, 'web');
    });

    it('gives the device token once the two-factor challenge is passed, not with the challenge', function (): void {
        $user = User::factory()->withTwoFactorAuthentication()->create();

        $challenge = $this->loginForChallenge($user);
        $passed = $this->passChallenge($challenge, ['code' => $this->twoFactorCode($user)]);

        $passed->assertOk();
        expect($passed->json('known_device'))->toBeString();
        lockPassword($user);
        passwordLogin($user, 'password', headers: ['X-Known-Device' => (string) $passed->json('known_device')])->assertOk()->assertJson(['two_factor' => true]);
    });

    it('forgets the known devices when the password changes', function (): void {
        $user = User::factory()->create();
        $knownDevice = passwordLogin($user, 'password')->json('known_device');
        $user->forceFill(['password' => Hash::make('new-password')])->save();
        lockPassword($user);

        passwordLogin($user, 'new-password', '10.0.3.1', ['X-Known-Device' => $knownDevice])->assertUnprocessable();
    });

    it('does not take a device token that was tampered with or expired', function (): void {
        $this->freezeSecond();
        $user = User::factory()->create();
        $knownDevice = (string) passwordLogin($user, 'password')->json('known_device');
        [$expiresAt, $signature] = explode('.', $knownDevice);
        lockPassword($user);
        $tampered = passwordLogin($user, 'password', '10.0.3.1', ['X-Known-Device' => ((int) $expiresAt + 1).'.'.$signature]);
        $this->travel(181)->days();
        lockPassword($user);

        $expired = passwordLogin($user, 'password', '10.0.3.2', ['X-Known-Device' => $knownDevice]);

        $tampered->assertUnprocessable();
        $expired->assertUnprocessable();
    });

    it('opens the password after a password reset', function (): void {
        $user = User::factory()->create();
        lockPassword($user);
        $resetToken = Password::broker()->createToken($user);

        $this->postJson('/api/auth/reset-password', ['token' => $resetToken, 'email' => $user->email, 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertOk();

        passwordLogin($user, 'new-password', '10.0.4.1')->assertOk();
    });

    it('keeps the magic link code working while the password is locked, without counting it as a password', function (): void {
        Notification::fake();
        $user = User::factory()->create();
        passwordLogin($user, 'wrong')->assertUnprocessable();
        passwordLogin($user, 'wrong')->assertUnprocessable();
        $device = $this->postJson('/api/auth/magic-link', ['email' => $user->email])->assertAccepted()->json('device');

        passwordLogin($user, $this->lastMagicLinkNotification($user)->code, headers: ['X-Magic-Link-Device' => $device])->assertOk();
        lockPassword($user);
        $device = $this->postJson('/api/auth/magic-link', ['email' => $user->email])->assertAccepted()->json('device');

        $magicLinkLogin = passwordLogin($user, $this->lastMagicLinkNotification($user)->code, headers: ['X-Magic-Link-Device' => $device])->assertOk();

        expect($magicLinkLogin->json('known_device'))->toBeString();
    });

    it('does not lock users that have no password', function (): void {
        $user = User::factory()->withoutPassword()->create();

        lockPassword($user);

        expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::Password))->toBeNull();
    });
});

describe('per-email login limit', function (): void {
    beforeEach(function (): void {
        config(['authentication.rate_limiting.login.per_email.max' => 3, 'authentication.lockout.max_failures' => 100]);
    });

    it('answers 429 once an email address reached its limit, from any IP address', function (): void {
        $user = User::factory()->create();

        collect(range(1, 3))->each(fn (int $attempt) => passwordLogin($user, 'wrong', "10.0.5.{$attempt}")->assertUnprocessable());
        $limited = passwordLogin($user, 'password', '10.0.6.1');

        $limited->assertTooManyRequests()->assertHeader('Retry-After')->assertMatchesOpenApi('authentication.login');
    });

    it('counts addresses that have no account the same', function (): void {
        $missing = User::factory()->make();

        collect(range(1, 3))->each(fn (int $attempt) => passwordLogin($missing, 'wrong', "10.0.5.{$attempt}")->assertUnprocessable());

        passwordLogin($missing, 'wrong', '10.0.6.1')->assertTooManyRequests();
    });

    it('lets a known device past the limit', function (): void {
        $user = User::factory()->create();
        $knownDevice = passwordLogin($user, 'password')->json('known_device');
        collect(range(1, 2))->each(fn (int $attempt) => passwordLogin($user, 'wrong', "10.0.5.{$attempt}")->assertUnprocessable());
        passwordLogin($user, 'wrong', '10.0.6.1')->assertTooManyRequests();

        passwordLogin($user, 'password', '10.0.6.2', ['X-Known-Device' => $knownDevice])->assertOk();
    });
});
