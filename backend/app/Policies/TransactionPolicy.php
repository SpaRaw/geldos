<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

/**
 * TRA-03: only the creator edits or deletes a transaction.
 * VER-06: a mirrored shared transaction is edited in the shared account only.
 * VER-02: the rows a confirmed settlement payment books are never edited.
 */
final readonly class TransactionPolicy
{
    public function update(User $user, Transaction $transaction): bool
    {
        return $this->mayChange($user, $transaction);
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return $this->mayChange($user, $transaction);
    }

    private function mayChange(User $user, Transaction $transaction): bool
    {
        return $transaction->shared_transaction_id === null
            && $transaction->settlement_payment_id === null
            && $transaction->shared_pot_movement_id === null
            && $transaction->user_id === $user->id;
    }
}
