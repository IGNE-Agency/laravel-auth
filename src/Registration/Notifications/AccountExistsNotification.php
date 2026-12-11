<?php

declare(strict_types=1);

namespace Igne\Auth\Registration\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The default mail to an address that tried to sign up but already has an
 * account. Apps send their own by setting a context's
 * "registration.account_exists_notification" to a notification without
 * constructor arguments.
 */
class AccountExistsNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
            ->subject(__('authentication::messages.account_exists_mail.subject'))
            ->line(__('authentication::messages.account_exists_mail.introduction'))
            ->line(__('authentication::messages.account_exists_mail.next'))
            ->line(__('authentication::messages.account_exists_mail.ignore'));
    }
}
