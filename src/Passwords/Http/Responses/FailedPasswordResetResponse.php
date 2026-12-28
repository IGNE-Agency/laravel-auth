<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Http\Responses;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Http\Responses\FailedPasswordResetResponse as FortifyFailedPasswordResetResponse;

/**
 * An unknown address answers like a wrong token, so the answer doesn't reveal
 * whether an account exists.
 */
final class FailedPasswordResetResponse extends FortifyFailedPasswordResetResponse
{
    public function __construct(string $status)
    {
        parent::__construct($status === Password::INVALID_USER ? Password::INVALID_TOKEN : $status);
    }
}
