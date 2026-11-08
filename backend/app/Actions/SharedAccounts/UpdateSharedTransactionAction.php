<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotEntryHasNoPayer;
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
    ) {}

    /**
     * Changes everything except the split. The caller must not change the amount here: the shares would no longer add up.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws PotEntryHasNoPayer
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
     * @throws ClaimedPayerIsFixed
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws PotEntryHasNoPayer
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
     * is read again under the lock and authorized once more.
     */
    private function lockAndAuthorize(User $editor, SharedTransaction $sharedTransaction): void
    {
        $this->lock->handle($sharedTransaction->shared_account_id);
        $sharedTransaction->refresh();
        $this->gate->forUser($editor)->authorize('update', $sharedTransaction);
    }

    /**
     * GEM-13: the payer of a claimed entry stays the claimer; the creator may open the payer of an expense or set one.
     *
     * @param array<string, mixed> $changes
     *
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws PotEntryHasNoPayer
     */
    private function apply(SharedTransaction $sharedTransaction, array $changes): void
    {
        $claimedBy = $sharedTransaction->claimed_at !== null ? $sharedTransaction->paid_by : null;

        if ($claimedBy !== null && array_key_exists('paid_by', $changes) && $changes['paid_by'] !== $claimedBy) {
            throw ClaimedPayerIsFixed::create();
        }

        if ($sharedTransaction->paid_from_pot && ($changes['paid_by'] ?? null) !== null) {
            throw PotEntryHasNoPayer::create();
        }

        $sharedTransaction->fill($changes);

        if ($sharedTransaction->isOpen() && $sharedTransaction->type !== TransactionType::Expense) {
            throw OpenPayerNeedsExpense::create();
        }

        $sharedTransaction->save();
    }
}
