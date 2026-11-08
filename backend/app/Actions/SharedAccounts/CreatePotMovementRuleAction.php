<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class CreatePotMovementRuleAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
    ) {}

    /**
     * GEM-18, TRA-05: a contribution or payout that books itself. The account must be the creator's own and not archived;
     * the caller validates that.
     *
     * @throws PotNotActive
     */
    public function handle(
        User $creator,
        SharedAccount $sharedAccount,
        PotMovementKind $kind,
        Money $amount,
        string $description,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        Account $account,
    ): RecurringTransaction {
        return $this->database->transaction(function () use ($creator, $sharedAccount, $kind, $amount, $description, $interval, $startOn, $endOn, $account): RecurringTransaction {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            return $creator->recurringTransactions()->create([
                'shared_account_id' => $sharedAccount->id,
                'account_id' => $account->id,
                'pot_movement_kind' => $kind,
                'type' => $kind->privateType(),
                'amount_cents' => $amount->cents(),
                'description' => $description === '' ? null : $description,
                'interval' => $interval,
                'start_on' => $startOn,
                'end_on' => $endOn === '' ? null : CarbonImmutable::parse($endOn),
            ]);
        });
    }
}
