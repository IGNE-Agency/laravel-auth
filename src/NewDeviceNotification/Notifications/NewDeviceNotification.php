<?php

declare(strict_types=1);

namespace Igne\Auth\NewDeviceNotification\Notifications;

use Carbon\CarbonInterface;
use Igne\Auth\Authentication\LocalizedDate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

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
                'device' => $this->plainDeviceName(),
                'date' => LocalizedDate::format($this->loggedInAt),
            ]))
            ->line(__('authentication::mails.new_device.unexpected'));
    }

    /**
     * The device name comes from the client, so it loses what would make
     * Markdown links, emphasis or blocks: a crafted name could otherwise put a
     * phishing link in a mail the app sends. Escaping would leave backslashes
     * in the plain-text part of the mail.
     */
    private function plainDeviceName(): string
    {
        $withoutMarkdown = Str::remove(['\\', '`', '*', '_', '[', ']', '<', '>', '|', '~'], $this->deviceName);

        // A user agent can hold invalid UTF-8, on which squish returns null.
        return Str::squish(mb_scrub($withoutMarkdown));
    }
}
