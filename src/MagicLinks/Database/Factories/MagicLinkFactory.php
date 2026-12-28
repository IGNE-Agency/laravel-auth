<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Database\Factories;

use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Igne\Auth\MagicLinks\Models\MagicLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * Makes magic links. Give the user with ->for($user, 'authenticatable').
 *
 * @extends Factory<MagicLink>
 */
final class MagicLinkFactory extends Factory
{
    protected $model = MagicLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => MagicLinkPurpose::Login,
            'code_hash' => MagicLink::hashFor(str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)),
            'attempts' => 0,
            'expires_at' => Date::now()->addMinutes(10),
        ];
    }

    /**
     * A code whose plain text is known.
     */
    public function withCode(string $code): static
    {
        return $this->state(['code_hash' => MagicLink::hashFor($code)]);
    }

    /**
     * A code to confirm the identity of a logged-in user.
     */
    public function forConfirmation(): static
    {
        return $this->state(['purpose' => MagicLinkPurpose::Confirm]);
    }

    /**
     * A code whose lifetime has passed.
     */
    public function expired(): static
    {
        return $this->state(['expires_at' => Date::now()->subSecond()]);
    }

    /**
     * A code that was used.
     */
    public function consumed(): static
    {
        return $this->state(['consumed_at' => Date::now()]);
    }
}
