<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens\Database\Factories;

use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<EmailToken>
 */
final class EmailTokenFactory extends Factory
{
    protected $model = EmailToken::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => EmailTokenPurpose::MagicLink,
            'code_hash' => EmailToken::hashFor(str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)),
            'attempts' => 0,
            'expires_at' => Date::now()->addMinutes(10),
        ];
    }

    /**
     * A magic link: a code to type and a link's token.
     */
    public function magicLink(): static
    {
        return $this->state(['purpose' => EmailTokenPurpose::MagicLink]);
    }

    /**
     * A code to confirm the identity of a logged-in user.
     */
    public function confirmation(): static
    {
        return $this->state(['purpose' => EmailTokenPurpose::Confirmation, 'token_hash' => null]);
    }

    /**
     * A link to verify the email address of a new account.
     */
    public function emailVerification(): static
    {
        return $this->state(['purpose' => EmailTokenPurpose::EmailVerification, 'code_hash' => null]);
    }

    /**
     * A link that confirms a new email address.
     */
    public function emailChange(string $email): static
    {
        return $this->state(['purpose' => EmailTokenPurpose::EmailChange, 'code_hash' => null, 'email' => $email]);
    }

    /**
     * A link that undoes an email change, sent to the old address.
     */
    public function emailChangeRevert(string $oldEmail): static
    {
        return $this->state(['purpose' => EmailTokenPurpose::EmailChangeRevert, 'code_hash' => null, 'email' => $oldEmail]);
    }

    /**
     * A token whose code is known.
     */
    public function withCode(string $code): static
    {
        return $this->state(['code_hash' => EmailToken::hashFor($code)]);
    }

    /**
     * A token whose link token is known.
     */
    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => EmailToken::hashFor($token)]);
    }

    /**
     * A token whose lifetime has passed.
     */
    public function expired(): static
    {
        return $this->state(['expires_at' => Date::now()->subSecond()]);
    }

    /**
     * A token that was used.
     */
    public function consumed(): static
    {
        return $this->state(['consumed_at' => Date::now()]);
    }
}
