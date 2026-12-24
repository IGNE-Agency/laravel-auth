<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Exceptions;

use Igne\Auth\Http\ErrorCode;
use Igne\Auth\Http\Exceptions\AuthenticationException;

/**
 * The credentials were right, but the user hasn't verified their email address
 * yet. A new verification mail went out.
 */
final class EmailUnverifiedException extends AuthenticationException
{
    public function __construct()
    {
        parent::__construct(__('authentication::messages.email_unverified'));
    }

    public function errorCode(): ErrorCode
    {
        return ErrorCode::EmailUnverified;
    }
}
