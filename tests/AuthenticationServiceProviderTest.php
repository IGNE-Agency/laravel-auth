<?php

declare(strict_types=1);

use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\AuthenticationServiceProvider;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Http\RoutesServiceProvider;
use Igne\Auth\Login\Http\Responses\LoginResponse;
use Igne\Auth\Login\Http\Responses\LogoutResponse;
use Igne\Auth\PackageServiceProvider;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Igne\Auth\TwoFactor\Http\Responses\TwoFactorLoginResponse;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Igne\Auth\TwoFactor\RedirectIfTwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\TwoFactorServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

it('is registered with the app, with the provider of the package and of every feature', function (): void {
    expect(app()->providerIsLoaded(AuthenticationServiceProvider::class))->toBeTrue()
        ->and(app()->providerIsLoaded(PackageServiceProvider::class))->toBeTrue()
        ->and(app()->providerIsLoaded(TwoFactorServiceProvider::class))->toBeTrue()
        ->and(app()->providerIsLoaded(RoutesServiceProvider::class))->toBeTrue();
});

it('merges its route defaults into the app config', function (): void {
    expect(config('authentication.routes'))->toBe(['enabled' => true])
        ->and(config('authentication.contexts.default.prefix'))->toBe('api')
        ->and(config('authentication.contexts.default.middleware'))->toBe(['api']);
});

it('publishes its config under the authentication-config tag', function (): void {
    expect(ServiceProvider::pathsToPublish(PackageServiceProvider::class, 'authentication-config'))->toBe([
        dirname(__DIR__).'/config/authentication.php' => config_path('authentication.php'),
    ]);
});

it('binds its responses although Fortify registers after the package', function (): void {
    expect(app(LoginResponseContract::class))->toBeInstanceOf(LoginResponse::class)
        ->and(app(LogoutResponseContract::class))->toBeInstanceOf(LogoutResponse::class)
        ->and(app(TwoFactorLoginResponseContract::class))->toBeInstanceOf(TwoFactorLoginResponse::class)
        ->and(app(RedirectsIfTwoFactorAuthenticatable::class))->toBeInstanceOf(RedirectIfTwoFactorAuthenticatable::class);
});

it('prunes expired Sanctum tokens daily', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'sanctum:prune-expired --hours=24'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});

it('prunes Sanctum tokens after the configured hours', function (): void {
    config(['authentication.expiration.access_token.prune_after_hours' => 48]);

    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'sanctum:prune-expired --hours=48'));

    expect($events)->toHaveCount(1);
});

it('prunes magic links, trusted devices, audit logs and account suspensions daily', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'model:prune'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->command)->toContain(escapeshellarg(EmailToken::class))
        ->and($events->first()->command)->toContain(escapeshellarg(TrustedDevice::class))
        ->and($events->first()->command)->toContain(escapeshellarg(AuditLog::class))
        ->and($events->first()->command)->toContain(escapeshellarg(AccountSuspension::class))
        ->and($events->first()->expression)->toBe('0 0 * * *');
});

it('schedules nothing when the schedule is off', function (): void {
    config(['authentication.schedule' => false]);

    $events = app(Schedule::class)->events();

    expect($events)->toBeEmpty();
});

it('fills in Laravel\'s auth lines with its own translations', function (): void {
    expect(__('auth.failed'))->toBe('These login details are incorrect.')
        ->and(__('auth.failed', [], 'nl'))->toBe('Deze inloggegevens kloppen niet.')
        ->and(__('auth.throttle', ['seconds' => 30], 'nl'))->toBe('Te veel pogingen. Probeer het over 30 seconden opnieuw.');
});

it('leaves Laravel\'s auth lines to the app for a locale it translates itself', function (): void {
    app()->useLangPath(__DIR__.'/Fixtures/lang');
    app()->forgetInstance('translation.loader');
    app()->forgetInstance('translator');

    expect(__('auth.failed', [], 'nl'))->toBe('De app zegt: verkeerde gegevens.')
        ->and(__('auth.failed', [], 'en'))->toBe('These login details are incorrect.');
});
