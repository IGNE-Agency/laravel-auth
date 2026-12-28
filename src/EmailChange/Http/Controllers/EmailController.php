<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Http\Controllers;

use Igne\Auth\EmailChange\Actions\RequestEmailChange;
use Igne\Auth\EmailChange\Http\Requests\UpdateEmailRequest;
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Illuminate\Config\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Timebox;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts a change of the authenticated user's email address. The answer is
 * the same 202 whether or not the new address has an account, and the work
 * takes a fixed minimum time, so neither reveals it.
 */
final class EmailController
{
    public function __construct(
        private readonly RequestEmailChange $requestEmailChange,
        private readonly Repository $config,
        private readonly Timebox $timebox,
    ) {}

    /**
     * @throws LogicException when the user model can't receive emailed tokens
     */
    public function update(UpdateEmailRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof HasEmailTokens) {
            throw new LogicException('Changing the email address needs a user model that implements HasEmailTokens.');
        }

        $this->timebox->call(
            fn () => $this->requestEmailChange->execute($user, $request->email(), null, $request),
            $this->config->integer('auth.timebox_duration', 200000),
        );

        return new JsonResponse(['message' => __('authentication::messages.email_change_requested')], Response::HTTP_ACCEPTED);
    }
}
