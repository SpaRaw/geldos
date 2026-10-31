<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BalanceNotSettled;
use App\Domain\SharedAccounts\Exceptions\OpenPaymentsBlockLeave;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Models\SettlementPayment;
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
     * Leaving needs a zero net and no unconfirmed settlement payment of this group, as payer or recipient.
     *
     * @throws BalanceNotSettled
     * @throws OpenPaymentsBlockLeave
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

            if ($this->hasOpenPayment($member, $sharedAccount)) {
                throw OpenPaymentsBlockLeave::create();
            }

            $sharedAccount->members()->detach($member->id);
        });
    }

    private function hasOpenPayment(User $member, SharedAccount $sharedAccount): bool
    {
        return SettlementPayment::query()
            ->whereNull('confirmed_at')
            ->where(static fn($query) => $query->where('from_user_id', $member->id)->orWhere('to_user_id', $member->id))
            ->whereHas('settlement', static fn($query) => $query->where('shared_account_id', $sharedAccount->id))
            ->exists();
    }
}
