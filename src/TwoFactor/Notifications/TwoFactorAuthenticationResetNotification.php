<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Notifications;

use Carbon\CarbonInterface;
use Igne\Auth\Authentication\LocalizedDate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The default mail that tells a user their two-factor authentication was
 * reset.
 *
 * @api
 */
class TwoFactorAuthenticationResetNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Authenticatable|null  $resetBy  the user who reset it, or null when it was reset from the console
     */
    public function __construct(
        public readonly ?Authenticatable $resetBy,
        public readonly CarbonInterface $resetAt,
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
        $resetByName = data_get($this->resetBy, 'name');
        $date = LocalizedDate::format($this->resetAt);

        return (new MailMessage)
            ->subject(__('authentication::mails.two_factor_reset.subject'))
            ->line(\is_string($resetByName)
                ? __('authentication::mails.two_factor_reset.reset_by', ['name' => $resetByName, 'date' => $date])
                : __('authentication::mails.two_factor_reset.reset', ['date' => $date]))
            ->line(__('authentication::mails.two_factor_reset.next'))
            ->line(__('authentication::mails.two_factor_reset.unexpected'));
    }
}
