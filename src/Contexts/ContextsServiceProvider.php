<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Igne\Auth\Contexts\Listeners\ResetContext;
use Igne\Auth\Contexts\Listeners\SwitchContext;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Events\RouteMatched;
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
    }
}
