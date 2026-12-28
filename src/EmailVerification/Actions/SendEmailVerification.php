<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\Actions\IssueEmailToken;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\Notifications\VerifyEmailNotification;
use Igne\Auth\Feature;
use Igne\Auth\MailLinks\MailLinkUrl;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use LogicException;
use SensitiveParameter;

/**
 * Emails a user a link that verifies their email address. Verifying is
 * link-only: the mail holds no code.
 */
final class SendEmailVerification
{
    public function __construct(
        private readonly Repository $config,
        private readonly Contexts $contexts,
        private readonly IssueEmailToken $issueEmailToken,
        private readonly MailLinkUrl $urls,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * @throws LogicException when the context has no verification link URL
     */
    public function execute(VerifiesEmail $user): void
    {
        $issued = $this->issueEmailToken->execute(
            $user,
            EmailTokenPurpose::EmailVerification,
            Date::now()->addMinutes($this->config->integer('authentication.expiration.email_verification.minutes', 1440)),
            null,
            true,
        );

        $url = $this->urls->for(Feature::EmailVerification, [
            'token' => (string) $issued->token,
            'email' => $user->getEmailForVerification(),
        ]);

        if ($url === null) {
            throw new LogicException("The [{$this->contexts->current()->name}] context needs [mail_links.email_verification.url] to verify email addresses.");
        }

        $this->notifications->send($user, $this->notification($url, $issued->emailToken->expires_at));
    }

    /**
     * Build the notification in the current context's
     * "email_verification.notification" option, constructed as
     * (string $url, CarbonInterface $expiresAt).
     *
     * @throws LogicException
     */
    private function notification(#[SensitiveParameter] string $url, CarbonInterface $expiresAt): Notification
    {
        $class = $this->contexts->current()->stringOption(Feature::EmailVerification, 'notification', VerifyEmailNotification::class);
        $notification = class_exists($class) ? new $class($url, $expiresAt) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The email verification notification [{$class}] must be a notification.");
        }

        return $notification;
    }
}
