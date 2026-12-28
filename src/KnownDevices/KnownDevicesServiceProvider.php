<?php

declare(strict_types=1);

namespace Igne\Auth\KnownDevices;

use Igne\Auth\KnownDevices\Listeners\RememberLoginDevice;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

/**
 * The devices an account completed a login on.
 */
final class KnownDevicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(KnownDevices::class);
    }

    public function boot(Dispatcher $events): void
    {
        $events->listen(Login::class, RememberLoginDevice::class);
    }
}
