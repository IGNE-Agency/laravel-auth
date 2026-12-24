<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Exceptions;

use Igne\Auth\Http\ErrorCode;
use Igne\Auth\Http\Exceptions\AuthenticationException;

/**
 * A magic link was opened on another device than the one that asked for it,
 * so it doesn't log anyone in: a forwarded mail is of no use to whoever gets
 * it. The link keeps working on the device that asked for it.
 */
final class MagicLinkOtherDeviceException extends AuthenticationException
{
    public function __construct()
    {
        parent::__construct(__('authentication::messages.magic_link_other_device'));
    }

    public function errorCode(): ErrorCode
    {
        return ErrorCode::MagicLinkOtherDevice;
    }
}
