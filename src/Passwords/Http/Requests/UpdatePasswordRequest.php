<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Http\Requests;

use Igne\Auth\Contexts\Contexts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * The current password is checked on the context's API guard, which the route
 * authenticates with, so it works for cookie and bearer-token clients alike.
 */
final class UpdatePasswordRequest extends FormRequest
{
    /**
     * The password belongs to the authenticated account itself, so there is
     * nothing to authorize.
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
            'current_password' => ['required', 'string', 'current_password:'.$this->container->make(Contexts::class)->current()->apiGuard],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ];
    }
}
