<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Accounts\AccountType;
use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<Account>
 */
final class AccountFactory extends Factory
{
    /**
     * @return array<model-property<Account>, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'type' => AccountType::Private,
            'is_main' => false,
            'opening_balance_cents' => 0,
            'archived_at' => null,
        ];
    }

    public function main(): static
    {
        return $this->state(['is_main' => true]);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => Date::now()]);
    }
}
