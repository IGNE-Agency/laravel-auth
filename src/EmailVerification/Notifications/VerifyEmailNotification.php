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
            ->subject(__('authentication::messages.email_verification_mail.subject'))
            ->line(__('authentication::messages.email_verification_mail.introduction'))
            ->action(__('authentication::messages.email_verification_mail.action'), $this->url)
            ->line(__('authentication::messages.email_verification_mail.expiry', ['minutes' => $this->minutesLeft()]))
            ->line(__('authentication::messages.email_verification_mail.ignore'));
    }

    /**
     * Get the minutes until the link expires, counted when the mail is sent.
     */
    protected function minutesLeft(): int
    {
        return max(0, (int) ceil(Date::now()->diffInMinutes($this->expiresAt)));
    }
}
