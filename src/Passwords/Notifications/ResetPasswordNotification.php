<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Notifications;

use Igne\Auth\Feature;
use Igne\Auth\MailLinks\MailLinkUrl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The default password reset mail. Laravel's ResetPassword::createUrlUsing()
 * and ResetPassword::toMailUsing() callbacks still take precedence, so Nova's
 * own reset mail keeps working.
 *
 * The queue worker knows neither the context of the request nor the mail Nova
 * sets while it serves one. So the context's URL is made before the mail is
 * queued, and a mail from a toMailUsing() callback is sent in the request.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    protected ?string $contextUrl = null;

    /**
     * @param  CanResetPassword  $notifiable
     * @return list<string>
     */
    public function via($notifiable): array
    {
        $this->contextUrl = $this->contextUrl($notifiable);

        return ['mail'];
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return static::$toMailCallback === null ? [] : ['mail' => 'sync'];
    }

    /**
     * @param  CanResetPassword  $notifiable
     * @return string
     */
    protected function resetUrl($notifiable)
    {
        $url = static::$createUrlCallback === null
            ? $this->contextUrl ?? $this->contextUrl($notifiable)
            : null;

        return $url ?? parent::resetUrl($notifiable);
    }

    private function contextUrl(CanResetPassword $notifiable): ?string
    {
        return app(MailLinkUrl::class)->for(Feature::PasswordReset, ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
    }
}
