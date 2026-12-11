<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication\Notifications;

use Igne\Auth\Feature;
use Igne\Auth\MailLinks\MailLinkUrl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword;

/**
 * The default password reset mail. It links to the frontend page in the
 * current context's "mail_links.password_reset". Laravel's ResetPassword::createUrlUsing()
 * and ResetPassword::toMailUsing() callbacks still take precedence, so Nova's
 * own reset mail keeps working.
 */
class ResetPasswordNotification extends ResetPassword
{
    /**
     * Get the reset URL for the given notifiable.
     *
     * @param  CanResetPassword  $notifiable
     * @return string
     */
    protected function resetUrl($notifiable)
    {
        $url = static::$createUrlCallback === null
            ? app(MailLinkUrl::class)->for(Feature::PasswordReset, ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()])
            : null;

        return $url ?? parent::resetUrl($notifiable);
    }
}
