<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Http\Requests;

use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest as FortifySendPasswordResetLinkRequest;

/**
 * Bound in place of Fortify's request, so the address gets the same maximum
 * length as everywhere else.
 */
final class SendPasswordResetLinkRequest extends FortifySendPasswordResetLinkRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            Fortify::email() => ['required', 'string', 'email', 'max:255'],
        ];
    }
}
