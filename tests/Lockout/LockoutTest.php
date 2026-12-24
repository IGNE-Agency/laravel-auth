<?php

declare(strict_types=1);

use Igne\Auth\Audit\AuditEvent;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Lockout\Events\AuthenticationMethodLockedOut;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Lockout\Notifications\LockoutNotification;
use Igne\Auth\Tests\Fixtures\Patient;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

function failTimes(User $user, int $times): void
{
    foreach (range(1, $times) as $attempt) {
        app(Lockout::class)->recordFailure($user, LockoutMethod::EmailCode);
    }
}

it('locks the method for fifteen minutes at the tenth failure in a row', function (): void {
    $this->freezeSecond();
    $user = User::factory()->create();
    $lockout = app(Lockout::class);

    failTimes($user, 9);
    $beforeLock = $lockout->lockedUntil($user, LockoutMethod::EmailCode);
    failTimes($user, 1);

    expect($beforeLock)->toBeNull()
        ->and($lockout->lockedUntil($user, LockoutMethod::EmailCode)?->equalTo(now()->addMinutes(15)))->toBeTrue();
});

it('unlocks when the lock ends', function (): void {
    $this->freezeSecond();
    $user = User::factory()->create();
    failTimes($user, 10);

    $this->travel(15)->minutes();

    expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::EmailCode))->toBeNull();
});

it('doubles every further lock', function (): void {
    $this->freezeSecond();
    $user = User::factory()->create();
    $lockout = app(Lockout::class);
    $lockMinutes = [];

    foreach (range(1, 3) as $lock) {
        failTimes($user, 10);
        $lockMinutes[] = (int) now()->diffInMinutes($lockout->lockedUntil($user, LockoutMethod::EmailCode));
        $this->travel(end($lockMinutes))->minutes();
    }

    expect($lockMinutes)->toBe([15, 30, 60]);
});

it('starts over, escalation included, after a reset', function (): void {
    $this->freezeSecond();
    $user = User::factory()->create();
    $lockout = app(Lockout::class);
    failTimes($user, 10);
    $this->travel(15)->minutes();
    failTimes($user, 9);

    $lockout->reset($user, LockoutMethod::EmailCode);
    failTimes($user, 9);
    $afterNine = $lockout->lockedUntil($user, LockoutMethod::EmailCode);
    failTimes($user, 1);

    expect($afterNine)->toBeNull()
        ->and($lockout->lockedUntil($user, LockoutMethod::EmailCode)?->equalTo(now()->addMinutes(15)))->toBeTrue();
});

it('counts per account, also for models with equal-looking ids', function (): void {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();
    failTimes($user, 10);

    expect(app(Lockout::class)->lockedUntil($patient, LockoutMethod::EmailCode))->toBeNull()
        ->and(app(Lockout::class)->lockedUntil(User::factory()->create(), LockoutMethod::EmailCode))->toBeNull();
});

it('fires the event once per lock, mails the user and records it in the audit log', function (): void {
    Notification::fake();
    $events = [];
    Event::listen(AuthenticationMethodLockedOut::class, function (AuthenticationMethodLockedOut $event) use (&$events): void {
        $events[] = $event;
    });
    $user = User::factory()->create();

    failTimes($user, 11);

    expect($events)->toHaveCount(1)
        ->and($events[0]->method)->toBe(LockoutMethod::EmailCode);
    Notification::assertSentTo($user, LockoutNotification::class, fn (LockoutNotification $notification): bool => $notification->method === LockoutMethod::EmailCode);
    expect(AuditLog::query()->where('event', AuditEvent::MethodLockedOut)->sole()->metadata)->toMatchArray(['method' => 'email_code']);
});

it('sends no mail when the notification is turned off', function (): void {
    Notification::fake();
    config(['authentication.lockout.notification' => null]);
    $user = User::factory()->create();

    failTimes($user, 10);

    Notification::assertNothingSent();
});

it('mails when the method unlocks', function (): void {
    $this->freezeSecond();
    $notification = new LockoutNotification(LockoutMethod::EmailCode, now()->addMinutes(15));

    $mail = $notification->toMail(User::factory()->make());

    expect($mail->subject)->toBe('Your account is locked for a while')
        ->and($mail->introLines[0])->toContain(now()->addMinutes(15)->toDayDateTimeString());
});

it('forgets wrong codes once the reset time after the first one has passed', function (): void {
    $this->freezeSecond();
    config(['authentication.lockout.reset_after_minutes' => 60]);
    $user = User::factory()->create();
    failTimes($user, 9);

    $this->travel(60)->minutes();
    failTimes($user, 9);

    expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::EmailCode))->toBeNull();
});

it('forgets the doubling once the reset time after a lock has passed', function (): void {
    $this->freezeSecond();
    config(['authentication.lockout.reset_after_minutes' => 60]);
    $user = User::factory()->create();
    failTimes($user, 10);

    $this->travel(15 + 60)->minutes();
    failTimes($user, 10);

    expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::EmailCode)?->equalTo(now()->addMinutes(15)))->toBeTrue();
});

it('keeps the doubling within the reset time after a lock', function (): void {
    $this->freezeSecond();
    config(['authentication.lockout.reset_after_minutes' => 60]);
    $user = User::factory()->create();
    failTimes($user, 10);

    $this->travel(15 + 59)->minutes();
    failTimes($user, 10);

    expect(app(Lockout::class)->lockedUntil($user, LockoutMethod::EmailCode)?->equalTo(now()->addMinutes(30)))->toBeTrue();
});
