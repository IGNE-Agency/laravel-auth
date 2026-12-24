<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use SensitiveParameter;

/**
 * The default mail to a new email address, with the link that confirms the
 * change. Apps send their own by setting a context's
 * "email_change.confirm_notification" to a notification with the same
 * constructor.
 */
class ConfirmEmailChangeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        #[SensitiveParameter] public readonly string $url,
        public readonly CarbonInterface $expiresAt,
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
            ->subject(__('authentication::mails.email_change_confirm.subject'))
            ->line(__('authentication::mails.email_change_confirm.introduction'))
            ->action(__('authentication::mails.email_change_confirm.action'), $this->url)
            ->line(__('authentication::mails.email_change_confirm.expiry', ['minutes' => max(0, (int) ceil(Date::now()->diffInMinutes($this->expiresAt)))]))
            ->line(__('authentication::mails.email_change_confirm.ignore'));
    }
}
