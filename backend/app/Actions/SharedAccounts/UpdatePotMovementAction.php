<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use Illuminate\Database\DatabaseManager;

final readonly class UpdatePotMovementAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
        private MirrorPotMovementAction $mirror,
    ) {}

    /**
     * GEM-18: changes the movement and its private row in one database transaction. A new account moves that row.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws PotNotActive
     */
    public function handle(User $booker, SharedAccount $sharedAccount, SharedPotMovement $movement, array $changes): SharedPotMovement
    {
        return $this->database->transaction(function () use ($booker, $sharedAccount, $movement, $changes): SharedPotMovement {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            $accountId = $changes['account_id'] ?? null;
            unset($changes['account_id']);

            $movement->fill($changes);

            if (is_int($accountId)) {
                $movement->account_id = $accountId;
            }

            $movement->save();
            $this->mirror->handle($movement, $booker, $sharedAccount);

            return $movement;
        });
    }
}
