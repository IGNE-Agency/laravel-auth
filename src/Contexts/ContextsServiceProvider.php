<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Igne\Auth\Contexts\Listeners\ResetContext;
use Igne\Auth\Contexts\Listeners\SwitchContext;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Routing\RouteRegistrar;
use Illuminate\Support\ServiceProvider;

/**
 * The contexts, and switching to the one of the matched route.
 */
final class ContextsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Contexts::class);
        $this->app->singleton(ContextSwitch::class);
    }

    /**
     * The contexts are checked once every provider booted, so integrations
     * can add theirs first.
     */
    public function boot(Dispatcher $events): void
    {
        $events->listen(RouteMatched::class, SwitchContext::class);
        $events->listen(RequestHandled::class, ResetContext::class);

        $this->app->booted(static function (Application $app): void {
            $app->make(Contexts::class)->validate();
        });

        $this->registerRouteMacros();
    }

    /**
     * Puts the app's own routes in a context, so they authenticate, confirm
     * identities and enforce two-factor authentication the way its package
     * routes do.
     */
    private function registerRouteMacros(): void
    {
        RouteRegistrar::macro('authenticationContext', function (string $name): RouteRegistrar {
            /** @var RouteRegistrar $this */
            $this->attributes[Contexts::ROUTE_ACTION] = $name;

            return $this;
        });

        Router::macro('authenticationContext', function (string $name): RouteRegistrar {
            /** @var Router $this */
            return (new RouteRegistrar($this))->authenticationContext($name);
        });
    }
}
