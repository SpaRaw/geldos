<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\SplitMode;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<SharedTransaction>
 */
final class SharedTransactionFactory extends Factory
{
    /**
     * @return array<model-property<SharedTransaction>, mixed>
     */
    public function definition(): array
    {
        return [
            'shared_account_id' => SharedAccount::factory(),
            'created_by' => User::factory(),
            'paid_by' => static fn(array $attributes): mixed => $attributes['created_by'] ?? User::factory(),
            'paid_from_pot' => false,
            'type' => TransactionType::Expense,
            'amount_cents' => 1_000,
            'booked_on' => Date::now()->toDateString(),
            'description' => null,
            'category_id' => Category::factory(),
            'split_mode' => SplitMode::Equal,
        ];
    }

    public function paidFromPot(): self
    {
        return $this->state(['paid_by' => null, 'paid_from_pot' => true]);
    }
}
