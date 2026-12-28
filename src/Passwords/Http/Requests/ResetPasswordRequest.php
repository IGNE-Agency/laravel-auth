<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;

final class ResetPasswordRequest extends FormRequest
{
    /**
     * The token from the reset link authorizes the request, in Fortify's
     * NewPasswordController.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string|Password>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            Fortify::email() => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024', Password::default(), 'confirmed'],
        ];
    }
}
