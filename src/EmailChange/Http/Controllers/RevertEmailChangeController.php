<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Http\Controllers;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\EmailChange\Actions\RevertEmailChange;
use Igne\Auth\EmailChange\EmailChangeRevertOutcome;
use Igne\Auth\EmailChange\Http\Requests\EmailChangeTokenRequest;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Handles the "this wasn't me" link from the mail to the old address. It
 * never logs anyone in: the user logs in again once they are back in control.
 */
final class RevertEmailChangeController
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly RevertEmailChange $revertEmailChange,
    ) {}

    /**
     * @throws ValidationException when the link is used, expired or unknown, or the old address was taken
     */
    public function __invoke(EmailChangeTokenRequest $request): JsonResponse
    {
        $consumed = $this->consumeEmailToken->consumeTokenOf($this->users->resolve(), EmailTokenPurpose::EmailChangeRevert, $request->token());
        $user = $consumed?->user;

        if ($consumed === null || ! $user instanceof HasEmailTokens || ! $user instanceof Model) {
            throw ValidationException::withMessages(['token' => __('authentication::validation.email_change_link_invalid')]);
        }

        $outcome = $this->revertEmailChange->execute($user, $consumed->emailToken);

        return new JsonResponse(['message' => match ($outcome) {
            EmailChangeRevertOutcome::Cancelled => __('authentication::messages.email_change_cancelled'),
            EmailChangeRevertOutcome::Reverted => __('authentication::messages.email_change_reverted'),
        }]);
    }
}
