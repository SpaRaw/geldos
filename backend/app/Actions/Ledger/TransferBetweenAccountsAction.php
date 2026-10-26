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

final readonly class TransferBetweenAccountsAction
{
    /**
     * @throws AccountIsArchived
     */
    public function handle(
        User $creator,
        Account $from,
        Account $to,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
    ): Transaction {
        if ($from->archived_at !== null || $to->archived_at !== null) {
            throw AccountIsArchived::create();
        }

        $transfer = $from->transactions()->make([
            'type' => TransactionType::Transfer,
            'amount_cents' => $amount->cents(),
            'booked_on' => $bookedOn,
            'description' => $description === '' ? null : $description,
        ]);

        $transfer->user()->associate($creator);
        $transfer->counter_account_id = $to->id;
        $transfer->save();

        return $transfer->load('category');
    }
}
