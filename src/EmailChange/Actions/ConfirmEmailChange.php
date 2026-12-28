<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Actions;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\EmailChange\Events\EmailChanged;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use LogicException;

/**
 * Changes a user's email address to the one that confirmed it. Confirming
 * proves the user reads mail there, so the address counts as verified.
 */
final class ConfirmEmailChange
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @throws ValidationException when another account took the address since the request
     * @throws LogicException when the user has no email address
     */
    public function execute(Authenticatable&Model $user, string $newEmail): void
    {
        if ($this->users->findByEmail($newEmail, $user) !== null) {
            throw self::emailTaken();
        }

        $oldEmail = $user->getAttribute(Fortify::email());

        if (! \is_string($oldEmail)) {
            throw new LogicException(\sprintf('The [%s] attribute of [%s] must hold an email address.', Fortify::email(), $user::class));
        }

        try {
            $user->forceFill([Fortify::email() => $newEmail])->save();
        } catch (UniqueConstraintViolationException) {
            throw self::emailTaken();
        }

        if ($user instanceof VerifiesEmail) {
            $user->markEmailAsVerified();
        }

        $this->events->dispatch(new EmailChanged($user, $oldEmail, $newEmail));
    }

    private static function emailTaken(): ValidationException
    {
        return ValidationException::withMessages(['token' => __('authentication::validation.email_taken')]);
    }
}
