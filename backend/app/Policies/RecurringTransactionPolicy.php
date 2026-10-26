<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RecurringTransaction;
use App\Models\User;

final readonly class RecurringTransactionPolicy
{
    public function view(User $user, RecurringTransaction $rule): bool
    {
        return $this->owns($user, $rule);
    }

    public function update(User $user, RecurringTransaction $rule): bool
    {
        return $this->owns($user, $rule);
    }

    public function delete(User $user, RecurringTransaction $rule): bool
    {
        return $this->owns($user, $rule);
    }

    private function owns(User $user, RecurringTransaction $rule): bool
    {
        return $rule->user_id === $user->id;
    }
}
