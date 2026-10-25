<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Ledger\TransactionType;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<Transaction>
 */
final class TransactionFactory extends Factory
{
    /**
     * @return array<model-property<Transaction>, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => static fn(array $attributes): int => Account::factory()
                ->createOne(['user_id' => $attributes['user_id'] ?? User::factory()->createOne()->id])
                ->id,
            'user_id' => User::factory(),
            'type' => TransactionType::Expense,
            'amount_cents' => 1_250,
            'booked_on' => Date::now()->toDateString(),
            'description' => null,
            'category_id' => Category::factory(),
        ];
    }

    public function income(): static
    {
        return $this->state(['type' => TransactionType::Income]);
    }

    public function expense(): static
    {
        return $this->state(['type' => TransactionType::Expense]);
    }
}
