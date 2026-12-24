<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Http\Controllers;

use Igne\Auth\Passwords\Http\Requests\ResetPasswordRequest;
use Illuminate\Contracts\Support\Responsable;
use Laravel\Fortify\Http\Controllers\NewPasswordController as FortifyNewPasswordController;

/**
 * Fortify's password reset, with the input validated by ResetPasswordRequest.
 */
final class NewPasswordController extends FortifyNewPasswordController
{
    public function __invoke(ResetPasswordRequest $request): Responsable
    {
        return $this->store($request);
    }
}
