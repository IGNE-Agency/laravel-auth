<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Fixtures;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * The app's sign-up action, as Fortify::createUsersUsing() binds it.
 */
final class CreateNewUser implements CreatesNewUsers
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ])->validate();

        $email = $validated['email'];
        $password = $validated['password'];

        $user = new User;
        $user->email = \is_string($email) ? $email : '';
        $user->password = Hash::make(\is_string($password) ? $password : '');
        $user->save();

        return $user;
    }
}
