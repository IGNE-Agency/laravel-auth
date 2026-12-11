<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Fixtures;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    use TwoFactorFactoryStates;

    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('password'),
            'magic_links_enabled' => true,
            'email_verified_at' => now(),
        ];
    }

    /**
     * A user that hasn't verified their email address.
     */
    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }

    /**
     * A user that can't log in with a password.
     */
    public function withoutPassword(): static
    {
        return $this->state(['password' => null]);
    }

    /**
     * A user that can't log in with an emailed code.
     */
    public function withoutMagicLinks(): static
    {
        return $this->state(['magic_links_enabled' => false]);
    }
}
