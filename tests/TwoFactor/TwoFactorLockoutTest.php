<?php

declare(strict_types=1);

use Igne\Auth\Audit\AuditEvent;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Lockout\Notifications\LockoutNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config([
        'authentication.lockout.max_failures' => 3,
        'authentication.rate_limiting.two_factor.per_challenge.max' => 100,
    ]);
});

it('locks the challenge after wrong codes in a row, and answers 429 with Retry-After even for a correct code', function (): void {
    $this->freezeSecond();
    Notification::fake();
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $challenge = $this->loginForChallenge($user);

    $wrongCodes = collect(range(1, 3))->map(fn (): int => $this->passChallenge($challenge, ['code' => '000000'])->status());
    $locked = $this->passChallenge($challenge, ['code' => $this->twoFactorCode($user)]);

    expect($wrongCodes->all())->toBe([422, 422, 422]);
    $locked->assertTooManyRequests()->assertHeader('Retry-After', '900');
    expect($user->tokens()->count())->toBe(0);
    Notification::assertSentTo($user, LockoutNotification::class, fn (LockoutNotification $notification): bool => $notification->method === LockoutMethod::TwoFactor);
    expect(AuditLog::query()->where('event', AuditEvent::MethodLockedOut)->sole()->metadata)->toMatchArray(['method' => 'two_factor']);
});

it('counts wrong recovery codes together with wrong codes', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $challenge = $this->loginForChallenge($user);

    $this->passChallenge($challenge, ['code' => '000000'])->assertUnprocessable();
    $this->passChallenge($challenge, ['recovery_code' => 'wrong-recovery-code'])->assertUnprocessable();
    $this->passChallenge($challenge, ['code' => '000000'])->assertUnprocessable();

    expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::TwoFactor))->not->toBeNull();
});

it('carries the count across challenges and starts over after a passed one', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $firstChallenge = $this->loginForChallenge($user);
    $this->passChallenge($firstChallenge, ['code' => '000000'])->assertUnprocessable();
    $this->passChallenge($firstChallenge, ['code' => '000000'])->assertUnprocessable();

    $this->passChallenge($this->loginForChallenge($user), ['recovery_code' => $this->recoveryCode($user)])->assertOk();
    $nextChallenge = $this->loginForChallenge($user);
    $this->passChallenge($nextChallenge, ['code' => '000000'])->assertUnprocessable();
    $this->passChallenge($nextChallenge, ['code' => '000000'])->assertUnprocessable();

    $this->passChallenge($nextChallenge, ['code' => $this->twoFactorCode($user)])->assertOk();
});

it('opens the challenge again when the lock ends', function (): void {
    $this->freezeSecond();
    $user = User::factory()->withTwoFactorAuthentication()->create();
    collect(range(1, 3))->each(fn () => app(Lockout::class)->recordFailure($user, LockoutMethod::TwoFactor));
    $challenge = $this->loginForChallenge($user);

    $this->passChallenge($challenge, ['code' => $this->twoFactorCode($user)])->assertTooManyRequests();
    $this->travel(15)->minutes();

    $this->passChallenge($this->loginForChallenge($user), ['code' => $this->twoFactorCode($user)])->assertOk();
});

it('locks the step-up as well', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    collect(range(1, 3))->each(fn () => app(Lockout::class)->recordFailure($user, LockoutMethod::TwoFactor));
    $token = $user->createToken('test')->plainTextToken;

    $stepUp = $this->withToken($token)->postJson('/api/auth/two-factor-challenge', ['code' => $this->twoFactorCode($user)]);

    $stepUp->assertTooManyRequests()->assertHeader('Retry-After')->assertMatchesOpenApi('authentication.two-factor.challenge');
});

it('does not lock typed emailed codes or another user', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    collect(range(1, 3))->each(fn () => app(Lockout::class)->recordFailure($user, LockoutMethod::TwoFactor));
    $otherUser = User::factory()->withTwoFactorAuthentication()->create();

    expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::EmailCode))->toBeNull();
    $this->passChallenge($this->loginForChallenge($otherUser), ['code' => $this->twoFactorCode($otherUser)])->assertOk();
});
