<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\User;

final readonly class SetTargetAccountAction
{
    /**
     * The caller validates that the account is the member's own active one.
     */
    public function select(User $member, SharedAccount $sharedAccount, Account $target): User
    {
        return $this->store($member, $sharedAccount, ['target_account_id' => $target->id]);
    }

    /**
     * Back to the default: the main account (see TargetAccountResolver).
     */
    public function reset(User $member, SharedAccount $sharedAccount): User
    {
        return $this->store($member, $sharedAccount, ['target_account_id' => null]);
    }

    /**
     * Only mirrors created from now on use the new target. Existing mirrors stay where they were booked (VER-05).
     *
     * @param array{target_account_id: int|null} $attributes
     */
    private function store(User $member, SharedAccount $sharedAccount, array $attributes): User
    {
        $sharedAccount->members()->updateExistingPivot($member->id, $attributes);

        return $sharedAccount->members()->whereKey($member->id)->firstOrFail();
    }
}
