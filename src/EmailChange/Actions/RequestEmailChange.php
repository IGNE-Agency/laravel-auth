<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Actions;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailChange\Events\EmailChangeRequested;
use Igne\Auth\EmailChange\Notifications\ConfirmEmailChangeNotification;
use Igne\Auth\EmailChange\Notifications\EmailChangeRequestedNotification;
use Igne\Auth\EmailTokens\Actions\IssueEmailToken;
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\Feature;
use Igne\Auth\MailLinks\MailLinkUrl;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Fortify;
use LogicException;

/**
 * Starts a change of a user's email address. The new address gets a link
 * that confirms the change; the old one hears about it, with a link that
 * stops or undoes it. The address only changes once the new one confirms.
 *
 * A new address that another account uses gets no link, but the answer and
 * the mail to the old address are the same, so the request never reveals
 * that the address has an account.
 */
final class RequestEmailChange
{
    public function __construct(
        private readonly Repository $config,
        private readonly Contexts $contexts,
        private readonly UserProviderResolver $users,
        private readonly IssueEmailToken $issueEmailToken,
        private readonly MailLinkUrl $urls,
        private readonly NotificationDispatcher $notifications,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  Authenticatable|null  $requestedBy  the admin who asks for the change, or null when the user does
     *
     * @throws LogicException when the context has no email change link URLs
     */
    public function execute(HasEmailTokens&Model $user, string $newEmail, ?Authenticatable $requestedBy = null, ?Request $request = null): void
    {
        $user->emailTokens()->where('purpose', EmailTokenPurpose::EmailChange)->whereNull('consumed_at')->delete();

        if ($this->users->findByEmail($newEmail, $user) === null) {
            $this->sendConfirmation($user, $newEmail, $request);
        }

        $this->sendRevertLink($user, $newEmail, $requestedBy, $request);

        $this->events->dispatch(new EmailChangeRequested($user, $newEmail, $requestedBy));
    }

    private function sendConfirmation(HasEmailTokens&Model $user, string $newEmail, ?Request $request): void
    {
        $issued = $this->issueEmailToken->execute(
            $user,
            EmailTokenPurpose::EmailChange,
            Date::now()->addMinutes($this->config->integer('authentication.expiration.email_change.minutes', 1440)),
            null,
            true,
            $newEmail,
            $request,
        );

        $url = $this->url((string) $issued->token, 'url');

        $this->notifications->send(
            (new AnonymousNotifiable)->route('mail', $newEmail),
            $this->notification('confirm_notification', ConfirmEmailChangeNotification::class, [$url, $issued->emailToken->expires_at]),
        );
    }

    /**
     * Revert links never replace each other: every request gets its own, so
     * a later request can't take away the link to the address before it.
     */
    private function sendRevertLink(HasEmailTokens&Model $user, string $newEmail, ?Authenticatable $requestedBy, ?Request $request): void
    {
        $issued = $this->issueEmailToken->execute(
            $user,
            EmailTokenPurpose::EmailChangeRevert,
            Date::now()->addDays($this->config->integer('authentication.expiration.email_change.revert_days', 7)),
            null,
            true,
            $this->currentEmailOf($user),
            $request,
            false,
        );

        $url = $this->url((string) $issued->token, 'revert_url');

        $this->notifications->send(
            $user,
            $this->notification('requested_notification', EmailChangeRequestedNotification::class, [$newEmail, $requestedBy, $url, $issued->emailToken->expires_at]),
        );
    }

    /**
     * @throws LogicException
     */
    private function currentEmailOf(Model $user): string
    {
        $email = $user->getAttribute(Fortify::email());

        if (! is_string($email)) {
            throw new LogicException(sprintf('The [%s] attribute of [%s] must hold an email address.', Fortify::email(), $user::class));
        }

        return $email;
    }

    /**
     * @throws LogicException
     */
    private function url(string $token, string $urlKey): string
    {
        return $this->urls->for(Feature::EmailChange, ['token' => $token], $urlKey)
            ?? throw new LogicException("The [{$this->contexts->current()->name}] context needs [mail_links.email_change.{$urlKey}] to change email addresses.");
    }

    /**
     * Build the notification in the current context's "email_change.{key}"
     * option, constructed with the default notification's arguments.
     *
     * @param  class-string<Notification>  $default
     * @param  list<mixed>  $arguments
     *
     * @throws LogicException
     */
    private function notification(string $key, string $default, array $arguments): Notification
    {
        $class = $this->contexts->current()->stringOption(Feature::EmailChange, $key, $default);
        $notification = class_exists($class) ? new $class(...$arguments) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The email change notification [{$class}] must be a notification.");
        }

        return $notification;
    }
}
