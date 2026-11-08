<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\PotBalanceNotZero;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use Illuminate\Database\DatabaseManager;

final readonly class DeactivateSharedPotAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputePotBalanceAction $computeBalance,
        private LockSharedAccount $lock,
    ) {}

    /**
     * GEM-16: only at a zero balance. The row and its bookings stay.
     *
     * @throws PotBalanceNotZero
     * @throws PotNotActive
     */
    public function handle(SharedAccount $sharedAccount): void
    {
        $this->database->transaction(function () use ($sharedAccount): void {
            $this->lock->handle($sharedAccount->id);

            $pot = SharedPot::query()->where('shared_account_id', $sharedAccount->id)->first();

            if ($pot === null || ! $pot->isActive()) {
                throw PotNotActive::create();
            }

            $balance = $this->computeBalance->handle($pot);

            if (! $balance->isZero()) {
                throw PotBalanceNotZero::withBalance($balance->cents());
            }

            $pot->deactivated_at = now()->toImmutable();
            $pot->save();
        });
    }
}
