<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * The UpdatePasswordRequest already validated the input, including the
 * current password.
 */
class UpdatePassword implements UpdatesUserPasswords
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function update(Authenticatable&Model $user, array $input): void
    {
        /** @var string $password */
        $password = $input['password'];

        $user->forceFill([
            $user->getAuthPasswordName() => Hash::make($password),
        ])->save();
    }
}
