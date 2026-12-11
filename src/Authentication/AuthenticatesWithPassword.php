<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Igne\Auth\Authentication\Notifications\ResetPasswordNotification;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Illuminate\Container\Container;
use Illuminate\Notifications\Notification;
use LogicException;
use SensitiveParameter;

/**
 * The default implementation of the PasswordAuthenticatable contract. The
 * model must be notifiable to receive the password reset notification.
 */
trait AuthenticatesWithPassword
{
    /**
     * Determine whether the user can log in with a password right now. A user
     * without a password can't.
     */
    public function canAuthenticateWithPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    /**
     * Send the password reset notification in the current context's
     * "password_reset.notification" option.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $notificationClass = Container::getInstance()->make(Contexts::class)->current()->stringOption(Feature::PasswordReset, 'notification', ResetPasswordNotification::class);
        $notification = class_exists($notificationClass) ? new $notificationClass($token) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The password reset notification [{$notificationClass}] must be a notification.");
        }

        $this->notify($notification);
    }
}
