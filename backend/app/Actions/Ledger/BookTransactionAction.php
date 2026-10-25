<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\Exceptions\AccountIsArchived;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class BookTransactionAction
{
    /**
     * @throws AccountIsArchived
     */
    public function handle(
        User $creator,
        Account $account,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
    ): Transaction {
        if ($account->archived_at !== null) {
            throw AccountIsArchived::create();
        }

        $transaction = $account->transactions()->create([
            'user_id' => $creator->id,
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'booked_on' => $bookedOn,
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
        ]);

        return $transaction->load('category');
    }
}
