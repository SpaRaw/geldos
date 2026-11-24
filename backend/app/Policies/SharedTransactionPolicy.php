<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SharedTransaction;
use App\Models\User;

/**
 * GEM-02, GEM-03: only the member who recorded a transaction edits or deletes it.
 * GEM-13: once a member claimed an open entry, the claimer holds these rights instead.
 */
final readonly class SharedTransactionPolicy
{
    public function update(User $user, SharedTransaction $sharedTransaction): bool
    {
        return $this->isEditor($user, $sharedTransaction);
    }

    public function delete(User $user, SharedTransaction $sharedTransaction): bool
    {
        return $this->isEditor($user, $sharedTransaction);
    }

    /**
     * GEM-12: only the claimer gives a claim back.
     */
    public function release(User $user, SharedTransaction $sharedTransaction): bool
    {
        return $sharedTransaction->claimed_at !== null && $sharedTransaction->paid_by === $user->id;
    }

    /**
     * TRA-07: the expense a card of another group caused is edited from the booking that caused it.
     */
    private function isEditor(User $user, SharedTransaction $sharedTransaction): bool
    {
        return $sharedTransaction->source_shared_transaction_id === null && ($sharedTransaction->claimed_at !== null ? $sharedTransaction->paid_by : $sharedTransaction->created_by) === $user->id;
    }
}
