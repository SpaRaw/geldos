<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\BalanceNotSettled;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockLeave;
use App\Domain\SharedAccounts\Exceptions\OpenPaymentsBlockLeave;
use App\Domain\SharedAccounts\Exceptions\PotMoneyBlocksLastMember;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Database\DatabaseManager;

final readonly class LeaveSharedAccountAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputeSharedAccountBalancesAction $computeBalances,
        private LockSharedAccount $lock,
        private ComputePotBalanceAction $computePotBalance,
    ) {}

    /**
     * GEM-09: only the membership row goes. Booked transactions and shares keep the user reference.
     * Leaving needs a zero net and no unconfirmed settlement payment of this group, as payer or recipient.
     * A share in an open entry blocks it too, because a later claim would give the former member a balance (GEM-15).
     * Pot money stays in the pot for the others, so it blocks only the last member (GEM-21). The check runs under the
     * lock, so two members leaving at once cannot both pass.
     *
     * @throws BalanceNotSettled
     * @throws MoneyOverflow
     * @throws OpenEntriesBlockLeave
     * @throws OpenPaymentsBlockLeave
     * @throws PotMoneyBlocksLastMember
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

            if ($this->hasShareInOpenEntry($member, $sharedAccount)) {
                throw OpenEntriesBlockLeave::create();
            }

            if ($sharedAccount->members()->count() === 1 && $this->activePotHoldsMoney($sharedAccount)) {
                throw PotMoneyBlocksLastMember::create();
            }

            $sharedAccount->members()->detach($member->id);
        });
    }

    /**
     * @throws MoneyOverflow
     */
    private function activePotHoldsMoney(SharedAccount $sharedAccount): bool
    {
        $pot = SharedPot::query()->where('shared_account_id', $sharedAccount->id)->whereNull('deactivated_at')->first();

        return $pot !== null && ! $this->computePotBalance->handle($pot)->isZero();
    }

    private function hasShareInOpenEntry(User $member, SharedAccount $sharedAccount): bool
    {
        return SharedTransaction::query()
            ->where('shared_account_id', $sharedAccount->id)
            ->open()
            ->whereHas('shares', static fn($query) => $query->where('user_id', $member->id))
            ->exists();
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
