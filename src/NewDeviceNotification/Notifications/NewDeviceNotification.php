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
 * device. Apps send their own by setting the "new_device_notification"
 * feature's "notification" option to a notification with the same
 * constructor.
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
            ->subject(__('authentication::messages.new_device_mail.subject'))
            ->line(__('authentication::messages.new_device_mail.logged_in', [
                'device' => $this->deviceName,
                'date' => $this->loggedInAt->toDayDateTimeString(),
            ]))
            ->line(__('authentication::messages.new_device_mail.unexpected'));
    }
}
