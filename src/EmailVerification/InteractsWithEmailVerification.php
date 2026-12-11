<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification;

use Igne\Auth\EmailTokens\InteractsWithEmailTokens;
use Igne\Auth\EmailVerification\Actions\SendEmailVerification;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Container\Container;
use LogicException;

/**
 * The default implementation of the VerifiesEmail contract: Laravel's own
 * MustVerifyEmail, with the verification mail sent as a package link.
 */
trait InteractsWithEmailVerification
{
    use InteractsWithEmailTokens, MustVerifyEmail;

    /**
     * Send a verification link, in place of Laravel's signed-URL mail. Earlier
     * unused links stop working.
     *
     * @throws LogicException when the model doesn't implement VerifiesEmail
     */
    public function sendEmailVerificationNotification(): void
    {
        if (! $this instanceof VerifiesEmail) {
            throw new LogicException(sprintf('The model [%s] must implement [%s].', static::class, VerifiesEmail::class));
        }

        Container::getInstance()->make(SendEmailVerification::class)->execute($this);
    }
}
