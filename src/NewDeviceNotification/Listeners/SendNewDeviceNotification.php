<?php

declare(strict_types=1);

namespace Igne\Auth\NewDeviceNotification\Listeners;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\KnownDevices\Events\LoggedInOnNewDevice;
use Igne\Auth\NewDeviceNotification\Notifications\NewDeviceNotification;
use Illuminate\Notifications\Notification;
use LogicException;

final class SendNewDeviceNotification
{
    public function __construct(private readonly Contexts $contexts) {}

    /**
     * @throws LogicException
     */
    public function handle(LoggedInOnNewDevice $event): void
    {
        $context = $this->contexts->current();

        if (! $context->hasFeature(Feature::NewDeviceNotification) || ! method_exists($event->user, 'notify')) {
            return;
        }

        $class = $context->stringOption(Feature::NewDeviceNotification, 'notification', NewDeviceNotification::class);
        $notification = class_exists($class) ? new $class($event->deviceName, $event->loggedInAt) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The new device notification [{$class}] must be a notification.");
        }

        $event->user->notify($notification);
    }
}
