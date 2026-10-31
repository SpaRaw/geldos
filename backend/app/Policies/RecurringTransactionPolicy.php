<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RecurringTransaction;
use App\Models\User;

final readonly class RecurringTransactionPolicy
{
    public function view(User $user, RecurringTransaction $rule): bool
    {
        return $this->owns($user, $rule) && $this->stillMemberOfSharedAccount($user, $rule);
    }

    public function update(User $user, RecurringTransaction $rule): bool
    {
        return $this->owns($user, $rule) && $this->stillMemberOfSharedAccount($user, $rule);
    }

    public function delete(User $user, RecurringTransaction $rule): bool
    {
        return $this->owns($user, $rule);
    }

    private function owns(User $user, RecurringTransaction $rule): bool
    {
        return $rule->user_id === $user->id;
    }

    /**
     * A creator who left the shared account no longer reads or edits its rule; deleting stays possible.
     */
    private function stillMemberOfSharedAccount(User $user, RecurringTransaction $rule): bool
    {
        return $rule->shared_account_id === null || $rule->sharedAccount()->firstOrFail()->hasMember($user);
    }
}
