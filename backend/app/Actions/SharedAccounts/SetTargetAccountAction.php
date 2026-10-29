<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Database\DatabaseManager;

final readonly class SetTargetAccountAction
{
    public function __construct(
        private DatabaseManager $database,
        private MirrorSharedTransactionAction $mirror,
    ) {}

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
     * Existing mirrors of the member's payments follow the new target in the same DB transaction.
     *
     * @param array{target_account_id: int|null} $attributes
     */
    private function store(User $member, SharedAccount $sharedAccount, array $attributes): User
    {
        return $this->database->transaction(function () use ($member, $sharedAccount, $attributes): User {
            $sharedAccount->members()->updateExistingPivot($member->id, $attributes);

            $paid = SharedTransaction::query()
                ->where('shared_account_id', $sharedAccount->id)
                ->where('paid_by', $member->id)
                ->get();

            foreach ($paid as $sharedTransaction) {
                $this->mirror->handle($sharedTransaction);
            }

            return $sharedAccount->members()->whereKey($member->id)->firstOrFail();
        });
    }
}
