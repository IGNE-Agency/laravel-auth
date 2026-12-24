<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * The ResetPasswordRequest already validated the input.
 */
class ResetPassword implements ResetsUserPasswords
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function reset(Authenticatable&Model $user, array $input): void
    {
        /** @var string $password */
        $password = $input['password'];

        $user->forceFill([
            $user->getAuthPasswordName() => Hash::make($password),
        ])->save();
    }
}
