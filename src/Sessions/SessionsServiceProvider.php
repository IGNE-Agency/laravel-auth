<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions;

use Igne\Auth\Sessions\Http\Middleware\StartHeaderSession;
use Igne\Auth\Sessions\Listeners\RevokeOtherSessionsAfterPasswordUpdate;
use Igne\Auth\Sessions\Listeners\RevokeSessionsAfterPasswordReset;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\PasswordUpdatedViaController;

/**
 * Header sessions for token clients, and ending sessions when the password
 * changes.
 */
final class SessionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(HeaderSessionFactory::class);
    }

    public function boot(Dispatcher $events, Router $router, HttpKernel $kernel): void
    {
        $events->listen(PasswordReset::class, RevokeSessionsAfterPasswordReset::class);
        $events->listen(PasswordUpdatedViaController::class, RevokeOtherSessionsAfterPasswordUpdate::class);

        $router->aliasMiddleware('authentication.header-session', StartHeaderSession::class);
        $kernel->addToMiddlewarePriorityAfter(StartSession::class, StartHeaderSession::class);

        // Denies everyone until the app defines it.
        if (! Gate::has('logOutEverywhere')) {
            Gate::define('logOutEverywhere', static fn (mixed $user, mixed $target = null): bool => false);
        }
    }
}
