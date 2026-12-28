<?php

declare(strict_types=1);

namespace Igne\Auth\Login\Http\Requests;

use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

/**
 * Fortify's login request, which also takes the token from a magic link mail
 * in place of the username and password. The package binds it in place of
 * Fortify's, so Fortify's login controller validates with it.
 */
final class LoginRequest extends FortifyLoginRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['sometimes', 'string', 'max:255'],
            Fortify::username() => ['required_without:token', 'string', 'max:255'],
            'password' => ['required_without:token', 'string', 'max:1024'],
            'remember' => ['sometimes'],
        ];
    }
}
