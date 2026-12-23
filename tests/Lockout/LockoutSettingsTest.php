<?php

declare(strict_types=1);

use Igne\Auth\AuthenticationServiceProvider;
use Igne\Auth\Lockout\Exceptions\InvalidLockoutConfigurationException;
use Igne\Auth\Lockout\LockoutSettings;

it('reads the lockout settings from the config', function (): void {
    config(['authentication.lockout' => ['max_failures' => '5', 'minutes' => 30, 'reset_after_minutes' => 60]]);

    $settings = LockoutSettings::fromConfig(config());

    expect($settings->maxFailures)->toBe(5)
        ->and($settings->minutes)->toBe(30)
        ->and($settings->resetAfterMinutes)->toBe(60);
});

it('uses the defaults without settings', function (): void {
    config(['authentication.lockout' => []]);

    $settings = LockoutSettings::fromConfig(config());

    expect($settings->maxFailures)->toBe(10)
        ->and($settings->minutes)->toBe(15)
        ->and($settings->resetAfterMinutes)->toBe(1440);
});

it('rejects a setting that is not a whole number of at least 1', function (string $key, mixed $value): void {
    config(["authentication.lockout.{$key}" => $value]);

    expect(fn (): LockoutSettings => LockoutSettings::fromConfig(config()))->toThrow(InvalidLockoutConfigurationException::class);
})->with([
    'no failures' => ['max_failures', 0],
    'negative minutes' => ['minutes', -1],
    'a zero reset time' => ['reset_after_minutes', 0],
    'null' => ['reset_after_minutes', null],
    'a fraction' => ['minutes', 1.5],
    'text' => ['max_failures', 'ten'],
]);

it('validates the lockout settings when the app boots', function (): void {
    config(['authentication.lockout.reset_after_minutes' => 0]);

    expect(function (): void {
        (new AuthenticationServiceProvider(app()))->boot();
    })
        ->toThrow(InvalidLockoutConfigurationException::class, 'The [authentication.lockout.reset_after_minutes] setting must be a whole number of at least 1, 0 given.');
});
