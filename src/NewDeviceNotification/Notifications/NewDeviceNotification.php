<?php

declare(strict_types=1);

namespace Igne\Auth\NewDeviceNotification\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The default mail that tells a user their account logged in on a new
 * device.
 */
class NewDeviceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $deviceName,
        public readonly CarbonInterface $loggedInAt,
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
            ->subject(__('authentication::mails.new_device.subject'))
            ->line(__('authentication::mails.new_device.logged_in', [
                'device' => $this->deviceName,
                'date' => $this->loggedInAt->toDayDateTimeString(),
            ]))
            ->line(__('authentication::mails.new_device.unexpected'));
    }
}
