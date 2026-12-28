<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords;

use Igne\Auth\Passwords\Actions\ResetPassword;
use Igne\Auth\Passwords\Actions\UpdatePassword;
use Igne\Auth\Passwords\Http\Middleware\ConcealPasswordResetOutcome;
use Igne\Auth\Passwords\Http\Middleware\EnsurePasswordAuthenticatable;
use Igne\Auth\Passwords\Http\Requests\SendPasswordResetLinkRequest;
use Igne\Auth\Passwords\Http\Responses\FailedPasswordResetResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest as FortifySendPasswordResetLinkRequest;

/**
 * Resetting and changing a password. Apps override the actions with the same
 * Fortify calls in their own providers, which boot after this one.
 */
final class PasswordsServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        Fortify::resetUserPasswordsUsing(ResetPassword::class);
        Fortify::updateUserPasswordsUsing(UpdatePassword::class);

        $this->app->bind(FortifySendPasswordResetLinkRequest::class, SendPasswordResetLinkRequest::class);
        $this->app->bind(FailedPasswordResetResponseContract::class, FailedPasswordResetResponse::class);

        $router->aliasMiddleware('authentication.password-authenticatable', EnsurePasswordAuthenticatable::class);
        $router->aliasMiddleware('authentication.conceal-password-reset', ConcealPasswordResetOutcome::class);
    }
}
