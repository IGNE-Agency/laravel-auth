<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * The default mail to the old email address when a change is requested: who
 * asked for it, and a "this wasn't me" link. Apps send their own by setting a
 * context's "email_change.requested_notification" to a notification with the
 * same constructor.
 */
class EmailChangeRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Authenticatable|null  $requestedBy  the admin who asked for the change, or null when the user did
     */
    public function __construct(
        public readonly string $newEmail,
        public readonly ?Authenticatable $requestedBy,
        #[SensitiveParameter] public readonly string $revertUrl,
        public readonly CarbonInterface $revertExpiresAt,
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
            ->subject(__('authentication::messages.email_change_requested_mail.subject'))
            ->line($this->requestedBy === null
                ? __('authentication::messages.email_change_requested_mail.requested', ['email' => $this->newEmail])
                : __('authentication::messages.email_change_requested_mail.requested_by_admin', ['email' => $this->newEmail]))
            ->line(__('authentication::messages.email_change_requested_mail.unexpected', ['date' => $this->revertExpiresAt->toDayDateTimeString()]))
            ->action(__('authentication::messages.email_change_requested_mail.action'), $this->revertUrl);
    }
}
