<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\Exceptions\AccountIsArchived;
use App\Domain\Ledger\PaymentMethod;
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
        PaymentMethod $paymentMethod = PaymentMethod::Cash,
        string $cardDigits = '',
    ): Transaction {
        if ($account->archived_at !== null) {
            throw AccountIsArchived::create();
        }

        $transaction = $account->transactions()->make([
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'booked_on' => $bookedOn,
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
            ...PaymentAttributes::for($paymentMethod, $cardDigits),
        ]);

        $transaction->user()->associate($creator);
        $transaction->save();

        return $transaction->load('category');
    }
}
