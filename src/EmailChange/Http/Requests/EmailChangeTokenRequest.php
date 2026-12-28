<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The token from the link in an email change mail: the confirmation to the
 * new address, or the "this wasn't me" link to the old one.
 */
final class EmailChangeTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
        ];
    }

    public function token(): string
    {
        return $this->string('token')->toString();
    }
}
