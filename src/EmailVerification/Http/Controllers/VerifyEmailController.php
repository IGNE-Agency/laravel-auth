<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Http\Controllers;

use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\EmailVerification\Actions\ConsumeVerificationLink;
use Igne\Auth\EmailVerification\Actions\MarkEmailVerified;
use Igne\Auth\EmailVerification\Http\Requests\VerifyEmailRequest;
use Igne\Auth\Login\Actions\CompleteLogin;
use Igne\Auth\Suspension\EnsureNotSuspended;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies an email address with the token from the verification mail, and
 * logs the user in.
 */
final class VerifyEmailController
{
    public function __construct(
        private readonly ConsumeVerificationLink $consumeVerificationLink,
        private readonly MarkEmailVerified $markEmailVerified,
        private readonly EnsureNotSuspended $ensureNotSuspended,
        private readonly CompleteLogin $completeLogin,
    ) {}

    /**
     * @throws ValidationException when the link is used, expired or unknown
     */
    public function __invoke(VerifyEmailRequest $request): Response
    {
        $user = $this->consumeVerificationLink->execute($request->token())
            ?? throw ValidationException::withMessages(['token' => __('authentication::validation.verification_link_invalid')]);

        $this->markEmailVerified->execute($user);
        ($this->ensureNotSuspended)($user);

        return $this->completeLogin->execute($request, $user, AuthenticationMethod::VerificationLink);
    }
}
