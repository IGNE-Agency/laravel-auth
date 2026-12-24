<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Actions;

use Igne\Auth\Authentication\TimeboxedCheck;
use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use SensitiveParameter;

/**
 * Uses up the token from a verification mail and gets its user: one of the
 * current context's model that verifies email addresses.
 */
final class ConsumeVerificationLink
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly TimeboxedCheck $timeboxedCheck,
    ) {}

    public function execute(#[SensitiveParameter] string $token): ?VerifiesEmail
    {
        return $this->timeboxedCheck->run(function () use ($token): ?VerifiesEmail {
            $user = $this->consumeEmailToken->consumeTokenOf($this->users->resolve(), EmailTokenPurpose::EmailVerification, $token)?->user;

            return $user instanceof VerifiesEmail ? $user : null;
        });
    }
}
