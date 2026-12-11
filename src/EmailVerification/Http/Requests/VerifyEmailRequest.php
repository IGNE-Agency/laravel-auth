<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The token from the link in a verification mail.
 */
final class VerifyEmailRequest extends FormRequest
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
            'token' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function token(): string
    {
        return $this->string('token')->toString();
    }
}
