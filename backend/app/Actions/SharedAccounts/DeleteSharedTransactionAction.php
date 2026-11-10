<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\DatabaseManager;

final readonly class DeleteSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private Gate $gate,
        private EnsurePotIsActive $activePot,
    ) {}

    /**
     * The caller authorized `$editor` before the lock. A claim can move the rights in between (GEM-13), so the entry
     * is read again under the lock and authorized once more. Pot entries change only while the pot is active (GEM-17).
     *
     * @throws BookClosed
     * @throws PotNotActive
     */
    public function handle(User $editor, SharedTransaction $sharedTransaction): void
    {
        $this->database->transaction(function () use ($editor, $sharedTransaction): void {
            $this->lock->handle($sharedTransaction->shared_account_id);
            $sharedTransaction->refresh();
            $this->gate->forUser($editor)->authorize('delete', $sharedTransaction);

            if ($sharedTransaction->isClosed()) {
                throw BookClosed::create();
            }

            if ($sharedTransaction->paid_from_pot) {
                $this->activePot->handle($sharedTransaction->shared_account_id);
            }

            Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->delete();
            $sharedTransaction->delete();
        });
    }
}
