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
        private EnsurePotIsActive $bankIsOn,
        private LinkedGroupExpense $linkedExpense,
    ) {}

    /**
     * The caller authorized `$editor` before the lock. A claim can move the rights in between (GEM-13), so the entry
     * is read again under the lock and authorized once more.
     *
     * GEM-32: a booking the shared account paid goes only while the bank account is on. A linked expense in another group
     * goes with its booking (TRA-07).
     *
     * @throws BookClosed
     * @throws PotNotActive
     */
    public function handle(User $editor, SharedTransaction $sharedTransaction): void
    {
        // Read before the transaction: inside, it would open the REPEATABLE READ snapshot before the lock.
        $linkedGroups = LinkedGroupExpense::groupsOf($sharedTransaction);

        $this->database->transaction(function () use ($editor, $sharedTransaction, $linkedGroups): void {
            $this->lock->handle($sharedTransaction->shared_account_id, ...$linkedGroups);
            $sharedTransaction->refresh();
            $this->gate->forUser($editor)->authorize('delete', $sharedTransaction);

            if ($sharedTransaction->isClosed()) {
                throw BookClosed::create();
            }

            if ($sharedTransaction->payment_method->paidByShared()) {
                $this->bankIsOn->handle($sharedTransaction->shared_account_id);
            }

            $this->linkedExpense->remove($sharedTransaction);
            Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->delete();
            $sharedTransaction->delete();
        });
    }
}
