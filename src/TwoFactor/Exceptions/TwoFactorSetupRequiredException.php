<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Exceptions;

use Igne\Auth\Http\ErrorCode;

/**
 * @api
 */
final class TwoFactorSetupRequiredException extends MissingTwoFactorAuthenticationException
{
    public function __construct()
    {
        parent::__construct(__('authentication::errors.two_factor_setup_required'));
    }

    public function errorCode(): ErrorCode
    {
        return ErrorCode::TwoFactorSetupRequired;
    }
}
