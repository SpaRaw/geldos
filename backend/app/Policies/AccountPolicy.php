<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

final readonly class AccountPolicy
{
    public function update(User $user, Account $account): bool
    {
        return $this->owns($user, $account);
    }

    public function archive(User $user, Account $account): bool
    {
        return $this->owns($user, $account);
    }

    public function unarchive(User $user, Account $account): bool
    {
        return $this->owns($user, $account);
    }

    public function bookTransaction(User $user, Account $account): bool
    {
        return $this->owns($user, $account);
    }

    public function viewTransactions(User $user, Account $account): bool
    {
        return $this->owns($user, $account);
    }

    private function owns(User $user, Account $account): bool
    {
        return $account->user_id === $user->id;
    }
}
