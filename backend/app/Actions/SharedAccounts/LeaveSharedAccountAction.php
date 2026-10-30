<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BalanceNotSettled;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Database\DatabaseManager;

final readonly class LeaveSharedAccountAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputeSharedAccountBalancesAction $computeBalances,
        private LockSharedAccount $lock,
    ) {}

    /**
     * GEM-09: only the membership row goes. Booked transactions and shares keep the user reference.
     *
     * @throws BalanceNotSettled
     * @throws UnbalancedLedger
     */
    public function handle(User $member, SharedAccount $sharedAccount): void
    {
        $this->database->transaction(function () use ($member, $sharedAccount): void {
            $this->lock->handle($sharedAccount->id);

            $netCents = $this->computeBalances->handle($sharedAccount)->netCents[$member->id] ?? 0;

            if ($netCents !== 0) {
                throw BalanceNotSettled::withNet($netCents);
            }

            $sharedAccount->members()->detach($member->id);
        });
    }
}
