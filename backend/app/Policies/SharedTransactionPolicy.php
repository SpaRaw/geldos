<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SharedTransaction;
use App\Models\User;

/**
 * GEM-02, GEM-03: only the member who recorded a transaction edits or deletes it.
 */
final readonly class SharedTransactionPolicy
{
    public function update(User $user, SharedTransaction $sharedTransaction): bool
    {
        return $sharedTransaction->created_by === $user->id;
    }

    public function delete(User $user, SharedTransaction $sharedTransaction): bool
    {
        return $sharedTransaction->created_by === $user->id;
    }
}
