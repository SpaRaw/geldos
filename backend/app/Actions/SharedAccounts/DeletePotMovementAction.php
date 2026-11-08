<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\Transaction;
use Illuminate\Database\DatabaseManager;

final readonly class DeletePotMovementAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
    ) {}

    /**
     * GEM-18: removes the movement and its private row. An inactive pot stays at zero, so its movements stay.
     *
     * @throws PotNotActive
     */
    public function handle(SharedAccount $sharedAccount, SharedPotMovement $movement): void
    {
        $this->database->transaction(function () use ($sharedAccount, $movement): void {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            Transaction::query()->where('shared_pot_movement_id', $movement->id)->delete();
            $movement->delete();
        });
    }
}
