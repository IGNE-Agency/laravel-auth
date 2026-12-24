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
            ->subject(__('authentication::mails.account_exists.subject'))
            ->line(__('authentication::mails.account_exists.introduction'))
            ->line(__('authentication::mails.account_exists.next'))
            ->line(__('authentication::mails.account_exists.ignore'));
    }
}
