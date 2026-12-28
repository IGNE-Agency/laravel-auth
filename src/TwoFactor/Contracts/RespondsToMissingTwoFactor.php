<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Contracts;

use Igne\Auth\TwoFactor\Exceptions\MissingTwoFactorAuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers a request whose user must set up or pass two-factor authentication
 * first. Register one with TwoFactorEnforcement::respondUsing(); the JSON
 * responder answers the requests no other responder handles.
 *
 * @api
 */
interface RespondsToMissingTwoFactor
{
    public function handles(Request $request): bool;

    /**
     * The exception tells whether the user must set up or pass two-factor
     * authentication.
     */
    public function toResponse(Request $request, MissingTwoFactorAuthenticationException $exception): Response;
}
