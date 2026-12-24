<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Listeners;

use Igne\Auth\Lockout\Events\AuthenticationMethodLockedOut;
use Illuminate\Config\Repository;
use Illuminate\Notifications\Notification;
use LogicException;

/**
 * Tells the user a method locked, with the notification in
 * "authentication.lockout.notification" (null sends nothing). It is
 * constructed as (LockoutMethod $method, CarbonInterface $lockedUntil).
 */
final class SendLockoutNotification
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @throws LogicException
     */
    public function handle(AuthenticationMethodLockedOut $event): void
    {
        $class = $this->config->get('authentication.lockout.notification');

        if ($class === null || ! method_exists($event->user, 'notify')) {
            return;
        }

        if (! is_string($class)) {
            throw new LogicException('The lockout notification must be a class name.');
        }

        $notification = class_exists($class) ? new $class($event->method, $event->lockedUntil) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The lockout notification [{$class}] must be a notification.");
        }

        $event->user->notify($notification);
    }
}
