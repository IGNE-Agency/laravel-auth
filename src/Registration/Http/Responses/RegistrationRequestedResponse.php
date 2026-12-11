<?php

declare(strict_types=1);

namespace Igne\Auth\Registration\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one answer to a sign-up: whether the account was created, already
 * existed or asked too often, so the response reveals none of it.
 */
final class RegistrationRequestedResponse implements Responsable
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse(
            ['message' => __('authentication::messages.registration_requested')],
            Response::HTTP_ACCEPTED,
        );
    }
}
