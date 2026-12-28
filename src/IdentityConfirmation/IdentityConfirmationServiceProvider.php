<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation;

use Igne\Auth\IdentityConfirmation\Http\Middleware\EnsureIdentityConfirmed;
use Igne\Auth\IdentityConfirmation\Http\Responses\RecordIdentityConfirmation;
use Igne\Auth\TwoFactor\Http\Middleware\EnsureTwoFactorAuthenticated;
use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Laravel\Fortify\Fortify;

/**
 * Confirming the identity before a sensitive action, with the strongest
 * factor the user has.
 */
final class IdentityConfirmationServiceProvider extends ServiceProvider
{
    public function boot(Router $router, HttpKernel $kernel): void
    {
        // Resolved from the current container, as Nova keeps the first
        // callback it sees.
        Fortify::confirmPasswordsUsing(static fn (mixed $user, ?string $password = null): bool => Container::getInstance()->make(ConfirmIdentity::class)($user, $password));

        // Also wraps a confirmation response the app or an integration binds.
        $this->app->extend(PasswordConfirmedResponse::class, static fn (Responsable $response): RecordIdentityConfirmation => new RecordIdentityConfirmation($response));

        $router->aliasMiddleware('authentication.confirmed', EnsureIdentityConfirmed::class);
        $kernel->addToMiddlewarePriorityAfter(EnsureTwoFactorAuthenticated::class, EnsureIdentityConfirmed::class);
    }
}
