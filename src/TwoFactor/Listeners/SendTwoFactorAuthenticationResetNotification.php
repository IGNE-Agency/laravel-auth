<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Listeners;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\TwoFactor\Events\TwoFactorAuthenticationReset;
use Illuminate\Notifications\Notification;
use LogicException;

/**
 * Tells the user their two-factor authentication was reset, with the
 * notification in the current context's "two_factor.reset_notification"
 * option (null sends nothing). It is constructed as (?Authenticatable $resetBy,
 * CarbonInterface $resetAt).
 */
final class SendTwoFactorAuthenticationResetNotification
{
    public function __construct(private readonly Contexts $contexts) {}

    /**
     * @throws LogicException
     */
    public function handle(TwoFactorAuthenticationReset $event): void
    {
        $class = $this->contexts->current()->option(Feature::TwoFactor, 'reset_notification');

        if ($class === null || ! method_exists($event->user, 'notify')) {
            return;
        }

        if (! is_string($class)) {
            throw new LogicException('The two-factor reset notification must be a class name.');
        }

        $notification = class_exists($class) ? new $class($event->resetBy, $event->resetAt) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The two-factor reset notification [{$class}] must be a notification.");
        }

        $event->user->notify($notification);
    }
}
