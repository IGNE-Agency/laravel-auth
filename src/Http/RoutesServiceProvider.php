<?php

declare(strict_types=1);

namespace Igne\Auth\Http;

use Closure;
use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Http\Middleware\AcceptJson;
use Igne\Auth\Http\Middleware\PreventCaching;
use Igne\Auth\PackageServiceProvider;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The package's routes, once per context, and their rate limiters.
 */
final class RoutesServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('authentication.accept-json', AcceptJson::class);

        RateLimiters::register();

        $this->registerRoutes();
    }

    private function registerRoutes(): void
    {
        if (! config('authentication.routes.enabled') || ($this->app instanceof CachesRoutes && $this->app->routesAreCached())) {
            return;
        }

        /** @var Closure(Context): void $routes */
        $routes = require PackageServiceProvider::path('routes/authentication.php');

        foreach ($this->app->make(Contexts::class)->configured() as $context) {
            Route::group([
                'prefix' => $context->prefix,
                'middleware' => [AcceptJson::class, PreventCaching::class, ...$context->middleware],
                'as' => $context->routeNamePrefix(),
                Contexts::ROUTE_ACTION => $context->name,
            ], static fn () => $routes($context));
        }
    }
}
