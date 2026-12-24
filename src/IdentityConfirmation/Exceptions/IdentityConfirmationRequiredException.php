<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation\Exceptions;

use Igne\Auth\Http\ErrorCode;
use Igne\Auth\Http\Exceptions\AuthenticationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The route needs a recent identity confirmation: a login, or the
 * confirm-password route.
 */
final class IdentityConfirmationRequiredException extends AuthenticationException
{
    public function __construct()
    {
        parent::__construct(__('authentication::messages.identity_confirmation_required'));
    }

    public function errorCode(): ErrorCode
    {
        return ErrorCode::IdentityConfirmationRequired;
    }

    public function status(): int
    {
        return Response::HTTP_LOCKED;
    }
}
