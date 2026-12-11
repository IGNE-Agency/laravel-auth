<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Notifications;

use Carbon\CarbonInterface;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The default mail that tells a user a way of logging in locked after too
 * many failures. Apps send their own by setting
 * "authentication.lockout.notification" to a notification with the same
 * constructor.
 */
class LockoutNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly LockoutMethod $method,
        public readonly CarbonInterface $lockedUntil,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('authentication::messages.lockout_mail.subject'))
            ->line(__("authentication::messages.lockout_mail.locked.{$this->method->value}", [
                'date' => $this->lockedUntil->toDayDateTimeString(),
            ]))
            ->line(__('authentication::messages.lockout_mail.unexpected'));
    }
}
