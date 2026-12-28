<?php

declare(strict_types=1);

namespace Igne\Auth;

use Igne\Auth\AccountDeletion\AccountDeletionServiceProvider;
use Igne\Auth\Audit\AuditServiceProvider;
use Igne\Auth\Contexts\ContextsServiceProvider;
use Igne\Auth\EmailChange\EmailChangeServiceProvider;
use Igne\Auth\Http\RoutesServiceProvider;
use Igne\Auth\IdentityConfirmation\IdentityConfirmationServiceProvider;
use Igne\Auth\KnownDevices\KnownDevicesServiceProvider;
use Igne\Auth\Lockout\LockoutServiceProvider;
use Igne\Auth\Login\LoginServiceProvider;
use Igne\Auth\NewDeviceNotification\NewDeviceNotificationServiceProvider;
use Igne\Auth\OpenApi\OpenApiServiceProvider;
use Igne\Auth\Passwords\PasswordsServiceProvider;
use Igne\Auth\Sessions\SessionsServiceProvider;
use Igne\Auth\Suspension\SuspensionServiceProvider;
use Igne\Auth\Tokens\TokensServiceProvider;
use Igne\Auth\TwoFactor\TwoFactorServiceProvider;
use Illuminate\Support\ServiceProvider;

/**
 * Builds the package from its providers: one for the package itself and one
 * per feature.
 *
 * The package registers before Fortify (igne-agency sorts before laravel),
 * and Fortify's register() binds its own response classes. So the providers
 * set every Fortify binding and callback in boot(), after all providers
 * registered.
 *
 * @api
 */
final class AuthenticationServiceProvider extends ServiceProvider
{
    /**
     * In this order, because they boot in it:
     * - the package's config is merged before the others read it;
     * - each middleware is placed in the priority list after the one it
     *   follows: sessions, then two-factor, then identity confirmation;
     * - the audit log listens after the features' own listeners, so it sees
     *   the factors they record;
     * - the routes come last, once every feature is set up.
     *
     * @var list<class-string<ServiceProvider>>
     */
    private const array PROVIDERS = [
        PackageServiceProvider::class,
        ContextsServiceProvider::class,
        TokensServiceProvider::class,
        SessionsServiceProvider::class,
        LoginServiceProvider::class,
        PasswordsServiceProvider::class,
        TwoFactorServiceProvider::class,
        IdentityConfirmationServiceProvider::class,
        SuspensionServiceProvider::class,
        LockoutServiceProvider::class,
        KnownDevicesServiceProvider::class,
        NewDeviceNotificationServiceProvider::class,
        EmailChangeServiceProvider::class,
        AccountDeletionServiceProvider::class,
        AuditServiceProvider::class,
        RoutesServiceProvider::class,
        OpenApiServiceProvider::class,
    ];

    public function register(): void
    {
        foreach (self::PROVIDERS as $provider) {
            $this->app->register($provider);
        }
    }
}
