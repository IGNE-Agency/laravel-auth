<?php

declare(strict_types=1);

namespace Igne\Auth\Http\Exceptions;

use Igne\Auth\Http\ErrorCode;

/**
 * The authenticated user confirms their identity with another factor than an
 * emailed code, so they can't request a confirmation code.
 */
final class MagicLinkUnavailableException extends AuthenticationException
{
    public function __construct()
    {
        parent::__construct(__('authentication::messages.magic_link_unavailable'));
    }

    public function errorCode(): ErrorCode
    {
        return ErrorCode::MagicLinkUnavailable;
    }
}
