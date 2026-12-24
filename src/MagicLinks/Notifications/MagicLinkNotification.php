<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Notifications;

use Carbon\CarbonInterface;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use SensitiveParameter;

/**
 * The default mail with an emailed code. Apps send their own by setting
 * a context's "magic_link.notification" to a notification with the same
 * constructor.
 */
class MagicLinkNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string|null  $url  the link to the frontend's login page, or null to send the code only
     * @param  bool  $boundToDevice  whether the link and code only work on the device that asked for them
     */
    public function __construct(
        #[SensitiveParameter] public readonly string $code,
        public readonly CarbonInterface $expiresAt,
        public readonly ?string $url = null,
        public readonly EmailTokenPurpose $purpose = EmailTokenPurpose::MagicLink,
        public readonly bool $boundToDevice = false,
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
        $prefix = $this->purpose === EmailTokenPurpose::Confirmation ? 'confirmation_code' : 'magic_link';

        $mail = (new MailMessage)
            ->subject(__("authentication::messages.{$prefix}_mail.subject"))
            ->line(__("authentication::messages.{$prefix}_mail.introduction"))
            ->line(__('authentication::messages.code_mail.code', ['code' => $this->code]));

        if ($this->url !== null) {
            $mail->action(__('authentication::messages.code_mail.action'), $this->url);
        }

        if ($this->boundToDevice) {
            $mail->line(__('authentication::messages.magic_link_mail.same_device'));
        }

        return $mail
            ->line(__('authentication::messages.code_mail.expiry', ['minutes' => $this->minutesLeft()]))
            ->line(__('authentication::messages.code_mail.ignore'));
    }

    /**
     * Get the minutes until the code expires, counted when the mail is sent.
     */
    protected function minutesLeft(): int
    {
        return max(0, (int) ceil(Date::now()->diffInMinutes($this->expiresAt)));
    }
}
