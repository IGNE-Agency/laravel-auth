<?php

declare(strict_types=1);

namespace Igne\Auth\NewDeviceNotification;

use Igne\Auth\KnownDevices\Events\LoggedInOnNewDevice;
use Igne\Auth\NewDeviceNotification\Listeners\SendNewDeviceNotification;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

/**
 * The mail about a login on a new device.
 */
final class NewDeviceNotificationServiceProvider extends ServiceProvider
{
    public function boot(Dispatcher $events): void
    {
        $events->listen(LoggedInOnNewDevice::class, SendNewDeviceNotification::class);
    }
}
