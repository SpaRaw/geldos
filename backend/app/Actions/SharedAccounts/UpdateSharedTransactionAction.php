<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\DatabaseManager;

final readonly class UpdateSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private ReplaceSharesAction $replaceShares,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
        private Gate $gate,
        private EnsurePotIsActive $activePot,
    ) {}

    /**
     * Changes everything except the split. The caller must not change the amount here: the shares would no longer add up.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws BookClosed
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     */
    public function handle(User $editor, SharedTransaction $sharedTransaction, array $changes): SharedTransaction
    {
        return $this->database->transaction(function () use ($editor, $sharedTransaction, $changes): SharedTransaction {
            $this->lockAndAuthorize($editor, $sharedTransaction);

            $this->apply($sharedTransaction, $changes);
            $this->mirror->handle($sharedTransaction);

            return $sharedTransaction->load(['category', 'shares']);
        });
    }

    /**
     * Changes the attributes and replaces the shares in one database transaction.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws BookClosed
     * @throws ClaimedPayerIsFixed
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function handleWithSplit(User $editor, SharedTransaction $sharedTransaction, array $changes, Split $split): SharedTransaction
    {
        return $this->database->transaction(function () use ($editor, $sharedTransaction, $changes, $split): SharedTransaction {
            $this->lockAndAuthorize($editor, $sharedTransaction);

            $sharedTransaction->split_mode = $split->mode;
            $this->apply($sharedTransaction, $changes);

            $this->replaceShares->handle($sharedTransaction, $split);
            $this->mirror->handle($sharedTransaction);

            return $sharedTransaction->load(['category', 'shares']);
        });
    }

    /**
     * The caller authorized `$editor` before the lock. A claim can move the rights in between (GEM-13), so the entry
     * is read again under the lock and authorized once more. A booking of a closed book never changes (ABS-03).
     *
     * @throws BookClosed
     */
    private function lockAndAuthorize(User $editor, SharedTransaction $sharedTransaction): void
    {
        $this->lock->handle($sharedTransaction->shared_account_id);
        $sharedTransaction->refresh();
        $this->gate->forUser($editor)->authorize('update', $sharedTransaction);

        if ($sharedTransaction->isClosed()) {
            throw BookClosed::create();
        }
    }

    /**
     * GEM-13: the payer of a claimed entry stays the claimer; the creator may open the payer of an expense or set one.
     * GEM-17: the creator may also move the entry to the pot and back. Pot entries change only while the pot is active.
     *
     * @param array<string, mixed> $changes
     *
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     */
    private function apply(SharedTransaction $sharedTransaction, array $changes): void
    {
        $changesPot = array_key_exists('paid_from_pot', $changes);
        $toPot = $changesPot && $changes['paid_from_pot'] === true;
        unset($changes['paid_from_pot']);

        $claimedBy = $sharedTransaction->claimed_at !== null ? $sharedTransaction->paid_by : null;

        if ($claimedBy !== null && ($toPot || (array_key_exists('paid_by', $changes) && $changes['paid_by'] !== $claimedBy))) {
            throw ClaimedPayerIsFixed::create();
        }

        if ($toPot || $sharedTransaction->paid_from_pot) {
            $this->activePot->handle($sharedTransaction->shared_account_id);
        }

        $sharedTransaction->fill($changes);

        if ($toPot) {
            $sharedTransaction->paid_by = null;
        }

        if (array_key_exists('paid_by', $changes) || $changesPot) {
            $sharedTransaction->paid_from_pot = $toPot;
        }

        if ($sharedTransaction->isOpen() && $sharedTransaction->type !== TransactionType::Expense) {
            throw OpenPayerNeedsExpense::create();
        }

        $sharedTransaction->save();
    }
}
