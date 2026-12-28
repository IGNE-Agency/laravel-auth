<?php

declare(strict_types=1);

use Igne\Auth\Authentication\LocalizedDate;
use Igne\Auth\EmailChange\Notifications\EmailChangeRequestedNotification;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Lockout\Notifications\LockoutNotification;
use Igne\Auth\NewDeviceNotification\Notifications\NewDeviceNotification;
use Igne\Auth\Suspension\Exceptions\AccountSuspendedException;
use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\TwoFactor\Notifications\TwoFactorAuthenticationResetNotification;
use Illuminate\Support\Facades\Date;

it('writes a date in the language of the app', function (string $locale, string $expected): void {
    app()->setLocale($locale);
    $date = Date::parse('2026-12-28 09:47:00');

    expect(LocalizedDate::format($date))->toBe($expected);
})->with([
    'English' => ['en', 'Mon, Dec 28, 2026 9:47 AM'],
    'Dutch' => ['nl', 'ma. 28 dec. 2026 09:47'],
]);

it('puts a Dutch date in every Dutch text with a date', function (Closure $textOf): void {
    app()->setLocale('nl');

    expect($textOf(Date::parse('2026-12-28 09:47:00')))->toContain('ma. 28 dec. 2026 09:47');
})->with([
    'two-factor reset mail' => [fn (DateTimeInterface $date): string => (string) (new TwoFactorAuthenticationResetNotification(null, $date))->toMail(new User)->introLines[0]],
    'new-device mail' => [fn (DateTimeInterface $date): string => (string) (new NewDeviceNotification('Firefox', $date))->toMail(new User)->introLines[0]],
    'lockout mail' => [fn (DateTimeInterface $date): string => (string) (new LockoutNotification(LockoutMethod::Password, $date))->toMail(new User)->introLines[0]],
    'email change mail' => [fn (DateTimeInterface $date): string => (string) (new EmailChangeRequestedNotification('new@example.com', null, 'https://app.example.com', $date))->toMail(new User)->introLines[1]],
    'suspension message' => [fn (DateTimeInterface $date): string => (new AccountSuspendedException($date))->getMessage()],
]);
