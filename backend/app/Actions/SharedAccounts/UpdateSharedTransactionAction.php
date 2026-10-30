<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Models\SharedTransaction;
use Illuminate\Database\DatabaseManager;

final readonly class UpdateSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private ReplaceSharesAction $replaceShares,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
    ) {}

    /**
     * Changes everything except the split. The caller must not change the amount here: the shares would no longer add up.
     *
     * @param array<string, mixed> $changes validated attributes only
     */
    public function handle(SharedTransaction $sharedTransaction, array $changes): SharedTransaction
    {
        return $this->database->transaction(function () use ($sharedTransaction, $changes): SharedTransaction {
            $this->lock->handle($sharedTransaction->shared_account_id);

            $sharedTransaction->update($changes);
            $this->mirror->handle($sharedTransaction);

            return $sharedTransaction->load(['category', 'shares']);
        });
    }

    /**
     * Changes the attributes and replaces the shares in one database transaction.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handleWithSplit(SharedTransaction $sharedTransaction, array $changes, Split $split): SharedTransaction
    {
        return $this->database->transaction(function () use ($sharedTransaction, $changes, $split): SharedTransaction {
            $this->lock->handle($sharedTransaction->shared_account_id);

            $sharedTransaction->split_mode = $split->mode;
            $sharedTransaction->update($changes);

            $this->replaceShares->handle($sharedTransaction, $split);
            $this->mirror->handle($sharedTransaction);

            return $sharedTransaction->load(['category', 'shares']);
        });
    }
}
