<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Account;
use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<SavingsGoal>
 */
final class SavingsGoalFactory extends Factory
{
    /**
     * @return array<model-property<SavingsGoal>, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'account_id' => static fn(array $attributes): int => Account::factory()
                ->createOne(['user_id' => $attributes['user_id'] ?? User::factory()->createOne()->id])
                ->id,
            'name' => fake()->words(2, true),
            'target_cents' => 100_000,
            'monthly_rate_cents' => 10_000,
            'ends_on' => Date::now()->addYear()->toDateString(),
        ];
    }
}
