<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one answer to a request for a new verification link: whether or not
 * the account exists, still needs verifying or asked too often.
 */
final class EmailVerificationSentResponse implements Responsable
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse(
            ['message' => __('authentication::messages.email_verification_sent')],
            Response::HTTP_ACCEPTED,
        );
    }
}
