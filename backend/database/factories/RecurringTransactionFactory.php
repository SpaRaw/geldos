<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Split;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<RecurringTransaction>
 */
final class RecurringTransactionFactory extends Factory
{
    /**
     * A rule that books into a shared account instead of a private one.
     */
    public function forSharedPot(SharedAccount $sharedAccount, Split $split): self
    {
        return $this->state([
            'account_id' => null,
            'shared_account_id' => $sharedAccount->id,
            'paid_by' => null,
            'paid_from_pot' => true,
            ...RecurringTransaction::splitAttributes($split),
        ]);
    }

    public function forShared(SharedAccount $sharedAccount, User $payer, Split $split): self
    {
        return $this->state([
            'account_id' => null,
            'shared_account_id' => $sharedAccount->id,
            'paid_by' => $payer->id,
            ...RecurringTransaction::splitAttributes($split),
        ]);
    }

    /**
     * @return array<model-property<RecurringTransaction>, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'account_id' => static fn(array $attributes): int => Account::factory()
                ->createOne(['user_id' => $attributes['user_id'] ?? User::factory()->createOne()->id])
                ->id,
            'type' => TransactionType::Expense,
            'amount_cents' => 5_000,
            'description' => null,
            'category_id' => Category::factory(),
            'interval' => RecurrenceInterval::Monthly,
            'start_on' => Date::now()->toDateString(),
            'end_on' => null,
        ];
    }
}
