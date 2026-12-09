<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication\Actions;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Tokens\Contracts\IssuesAccessTokens;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Sets the new password of an account that completed a password reset and
 * signs out every client that used the old one: its access tokens are revoked
 * and its "remember me" cookies stop working. The ResetPasswordRequest
 * validated the password. Apps replace it with Fortify::resetUserPasswordsUsing().
 */
class ResetPassword implements ResetsUserPasswords
{
    public function __construct(
        private readonly IssuesAccessTokens $tokens,
        private readonly UserProviderResolver $users,
        private readonly DatabaseManager $database,
    ) {}

    /**
     * Set the account's new password.
     *
     * @param  array<string, mixed>  $input
     */
    public function reset(Authenticatable&Model $user, array $input): void
    {
        /** @var string $password */
        $password = $input['password'];

        $this->database->connection()->transaction(function () use ($user, $password): void {
            $user->forceFill([
                $user->getAuthPasswordName() => Hash::make($password),
            ])->save();

            $this->tokens->revokeAll($user, 'password_reset');
            $this->users->resolve()->updateRememberToken($user, Str::random(60));
        });
    }
}
