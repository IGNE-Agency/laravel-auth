<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Database\Factories;

use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<AccountSuspension>
 */
final class AccountSuspensionFactory extends Factory
{
    protected $model = AccountSuspension::class;

    /**
     * A suspension in force, without an end.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reason' => fake()->sentence(),
            'ends_at' => null,
        ];
    }

    /**
     * A suspension in force until a moment in the future.
     */
    public function active(): static
    {
        return $this->state(['ends_at' => Date::now()->addDays(3)]);
    }

    /**
     * A suspension whose end has passed.
     */
    public function ended(): static
    {
        return $this->state(['ends_at' => Date::now()->subMinute()]);
    }

    /**
     * A suspension an admin lifted.
     */
    public function lifted(): static
    {
        return $this->state(['lifted_at' => Date::now()->subMinute()]);
    }
}
