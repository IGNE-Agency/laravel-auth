<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Actions;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailChange\EmailChangeRevertOutcome;
use Igne\Auth\EmailChange\Events\EmailChangeCancelled;
use Igne\Auth\EmailChange\Events\EmailChangeReverted;
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Feature;
use Igne\Auth\Passwords\Contracts\PasswordAuthenticatable;
use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Igne\Auth\TwoFactor\Actions\ResetTwoFactorAuthentication;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use LogicException;

/**
 * Handles a "this wasn't me" link from the old address: it stops a change
 * that waits for confirmation, or puts the old address back. Either way
 * someone else may have had the account, so the user is logged out
 * everywhere, a password user gets a reset link at the old address, and
 * two-factor authentication that changed since the request is reset.
 */
final class RevertEmailChange
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly LogOutEverywhere $logOutEverywhere,
        private readonly ResetTwoFactorAuthentication $resetTwoFactorAuthentication,
        private readonly PasswordBrokerFactory $passwordBrokers,
        private readonly Contexts $contexts,
        private readonly Repository $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  EmailToken  $revertToken  the consumed revert token, which holds the old address
     *
     * @throws ValidationException when another account took the old address since the change
     * @throws LogicException when the token holds no address or the user has none
     */
    public function execute(HasEmailTokens&Model $user, EmailToken $revertToken): EmailChangeRevertOutcome
    {
        $restoredEmail = $revertToken->email ?? throw new LogicException('An email change revert token must hold the old address.');
        $currentEmail = $user->getAttribute(Fortify::email());

        if (! is_string($currentEmail)) {
            throw new LogicException(sprintf('The [%s] attribute of [%s] must hold an email address.', Fortify::email(), $user::class));
        }

        $this->logOutEverywhere->execute($user, 'email_change_reverted', fn () => $this->deleteOpenLinks($user, $revertToken));

        if ($revertToken->two_factor_changed_at !== null && $user instanceof TwoFactorAuthenticatable) {
            ($this->resetTwoFactorAuthentication)($user);
        }

        $outcome = Str::lower($currentEmail) === Str::lower($restoredEmail)
            ? EmailChangeRevertOutcome::Cancelled
            : EmailChangeRevertOutcome::Reverted;

        if ($outcome === EmailChangeRevertOutcome::Reverted) {
            $this->restore($user, $restoredEmail);
        }

        $this->sendPasswordResetLink($user, $restoredEmail);

        $this->events->dispatch($outcome === EmailChangeRevertOutcome::Cancelled
            ? new EmailChangeCancelled($user)
            : new EmailChangeReverted($user, $restoredEmail, $currentEmail));

        return $outcome;
    }

    /**
     * Delete the pending confirmation link, and the revert links of later
     * requests: those went to the address this revert undoes, which may be
     * someone else's. Earlier revert links stay, so a later link can't take
     * them away.
     */
    private function deleteOpenLinks(HasEmailTokens&Model $user, EmailToken $revertToken): void
    {
        $user->emailTokens()->where('purpose', EmailTokenPurpose::EmailChange)->whereNull('consumed_at')->delete();

        $user->emailTokens()
            ->where('purpose', EmailTokenPurpose::EmailChangeRevert)
            ->whereNull('consumed_at')
            ->where('created_at', '>=', $revertToken->created_at)
            ->delete();
    }

    /**
     * @throws ValidationException
     */
    private function restore(HasEmailTokens&Model $user, string $restoredEmail): void
    {
        $otherUser = $this->users->findByEmail($restoredEmail, $user);

        if ($otherUser !== null && $otherUser->getAuthIdentifier() !== $user->getAuthIdentifier()) {
            throw self::emailTaken();
        }

        try {
            $user->forceFill([Fortify::email() => $restoredEmail])->save();
        } catch (UniqueConstraintViolationException) {
            throw self::emailTaken();
        }
    }

    /**
     * Send a reset link to the old address when the user logs in with a
     * password and the context resets passwords.
     */
    private function sendPasswordResetLink(HasEmailTokens&Model $user, string $email): void
    {
        if (! $this->contexts->current()->hasFeature(Feature::PasswordReset) || ! $user instanceof PasswordAuthenticatable || ! $user->canAuthenticateWithPassword()) {
            return;
        }

        $broker = $this->config->get('fortify.passwords');

        $this->passwordBrokers->broker(is_string($broker) ? $broker : null)->sendResetLink([Fortify::email() => $email]);
    }

    private static function emailTaken(): ValidationException
    {
        return ValidationException::withMessages(['token' => __('authentication::validation.email_taken')]);
    }
}
