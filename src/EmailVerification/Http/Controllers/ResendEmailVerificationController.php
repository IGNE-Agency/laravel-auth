<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Http\Controllers;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\Http\Requests\ResendEmailVerificationRequest;
use Igne\Auth\EmailVerification\Http\Responses\EmailVerificationSentResponse;
use Illuminate\Config\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Timebox;

/**
 * Emails a new verification link to an account that still needs one. The
 * answer is the same for every valid request, and the work takes a fixed
 * minimum time, so neither reveals whether the account exists.
 */
final class ResendEmailVerificationController
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly Repository $config,
        private readonly Timebox $timebox,
    ) {}

    public function __invoke(ResendEmailVerificationRequest $request): JsonResponse
    {
        $this->timebox->call(function () use ($request): void {
            $user = $this->users->findByUsername($request->username());

            if ($user instanceof VerifiesEmail && ! $user->hasVerifiedEmail()) {
                $user->sendEmailVerificationNotification();
            }
        }, $this->config->integer('auth.timebox_duration', 200000));

        return (new EmailVerificationSentResponse)->toResponse($request);
    }
}
