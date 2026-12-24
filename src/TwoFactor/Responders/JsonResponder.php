<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Responders;

use Igne\Auth\TwoFactor\Contracts\RespondsToMissingTwoFactor;
use Igne\Auth\TwoFactor\Exceptions\MissingTwoFactorAuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The default responder, for the requests no other responder handles.
 */
final class JsonResponder implements RespondsToMissingTwoFactor
{
    public function handles(Request $request): bool
    {
        return true;
    }

    public function toResponse(Request $request, MissingTwoFactorAuthenticationException $exception): Response
    {
        return $exception->toJsonResponse();
    }
}
