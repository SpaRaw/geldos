<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\PotAlreadyActive;
use App\Domain\SharedAccounts\PotSummary;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use Illuminate\Database\DatabaseManager;

final readonly class ActivateSharedPotAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputePotBalanceAction $computeBalance,
        private LockSharedAccount $lock,
    ) {}

    /**
     * GEM-16: at most one pot per account. A deactivated pot is reused and the new start balance adds to its opening balance.
     *
     * @throws MoneyOverflow
     * @throws PotAlreadyActive
     */
    public function handle(SharedAccount $sharedAccount, Money $startBalance): PotSummary
    {
        return $this->database->transaction(function () use ($sharedAccount, $startBalance): PotSummary {
            $this->lock->handle($sharedAccount->id);

            $pot = SharedPot::query()->where('shared_account_id', $sharedAccount->id)->first();

            if ($pot === null) {
                $pot = SharedPot::query()->create([
                    'shared_account_id' => $sharedAccount->id,
                    'opening_balance_cents' => $startBalance->cents(),
                ]);
            } elseif ($pot->isActive()) {
                throw PotAlreadyActive::create();
            } else {
                $pot->opening_balance_cents = Money::ofCents($pot->opening_balance_cents)->plus($startBalance)->cents();
                $pot->deactivated_at = null;
                $pot->save();
            }

            return new PotSummary(true, $this->computeBalance->handle($pot), $pot->sortedCardDigits());
        });
    }
}
