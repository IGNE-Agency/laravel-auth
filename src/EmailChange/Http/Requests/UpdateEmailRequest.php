<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Http\Requests;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * The new email address of the authenticated account. The address belongs
 * to the account itself, so there is nothing to authorize.
 */
final class UpdateEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', $this->differsFromCurrentEmail(...)],
        ];
    }

    public function email(): string
    {
        return $this->string('email')->trim()->toString();
    }

    /**
     * @param  Closure(string): mixed  $fail
     */
    private function differsFromCurrentEmail(string $attribute, mixed $value, Closure $fail): void
    {
        $user = $this->user();
        $currentEmail = $user instanceof Model ? $user->getAttribute(Fortify::email()) : null;

        if (is_string($value) && is_string($currentEmail) && Str::lower(trim($value)) === Str::lower($currentEmail)) {
            $fail(__('authentication::validation.email_unchanged'));
        }
    }
}
