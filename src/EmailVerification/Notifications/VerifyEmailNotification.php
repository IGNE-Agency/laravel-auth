<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use SensitiveParameter;

/**
 * The default mail with the link that verifies an email address. Apps send
 * their own by setting a context's "email_verification.notification" to a
 * notification with the same constructor.
 */
class VerifyEmailNotification extends Notification implements ShouldQueue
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
            ->subject(__('authentication::mails.email_verification.subject'))
            ->line(__('authentication::mails.email_verification.introduction'))
            ->action(__('authentication::mails.email_verification.action'), $this->url)
            ->line(__('authentication::mails.email_verification.expiry', ['minutes' => $this->minutesLeft()]))
            ->line(__('authentication::mails.email_verification.ignore'));
    }

    /**
     * Get the minutes until the link expires, counted when the mail is sent.
     */
    protected function minutesLeft(): int
    {
        return max(0, (int) ceil(Date::now()->diffInMinutes($this->expiresAt)));
    }
}
