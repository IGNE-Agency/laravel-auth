<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Http\Controllers;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\EmailChange\Actions\ConfirmEmailChange;
use Igne\Auth\EmailChange\Http\Requests\EmailChangeTokenRequest;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a new email address with the token from the mail to it. It
 * doesn't log anyone in: whoever reads that mail isn't known to be the user.
 */
final class ConfirmEmailChangeController
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly ConfirmEmailChange $confirmEmailChange,
    ) {}

    /**
     * @throws ValidationException when the link is used, expired, replaced or unknown, or the address was taken
     */
    public function __invoke(EmailChangeTokenRequest $request): JsonResponse
    {
        $consumed = $this->consumeEmailToken->consumeTokenOf($this->users->resolve(), EmailTokenPurpose::EmailChange, $request->token());
        $newEmail = $consumed?->emailToken->email;

        if ($consumed === null || ! $consumed->user instanceof Model || $newEmail === null) {
            throw ValidationException::withMessages(['token' => __('authentication::validation.email_change_link_invalid')]);
        }

        $this->confirmEmailChange->execute($consumed->user, $newEmail);

        return new JsonResponse(['message' => __('authentication::messages.email_changed')]);
    }
}
