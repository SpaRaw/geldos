<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Database\DatabaseManager;

final readonly class UpdateSharedTransactionWithSplitAction
{
    public function __construct(
        private DatabaseManager $database,
        private EditSharedTransaction $edit,
        private ReplaceSharesAction $replaceShares,
    ) {}

    /**
     * Changes the attributes and replaces the shares in one database transaction.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws BookClosed
     * @throws CardUnavailable
     * @throws ClaimedPayerIsFixed
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function handle(User $editor, SharedTransaction $sharedTransaction, array $changes, Split $split): SharedTransaction
    {
        $otherGroups = $this->edit->otherGroups($sharedTransaction, $changes);

        return $this->database->transaction(function () use ($editor, $sharedTransaction, $changes, $otherGroups, $split): SharedTransaction {
            $this->edit->lockAndAuthorize($editor, $sharedTransaction, $otherGroups);

            $sharedTransaction->split_mode = $split->mode;
            $card = $this->edit->apply($editor, $sharedTransaction, $changes);

            $this->replaceShares->handle($sharedTransaction, $split);
            $this->edit->placeMirror($sharedTransaction, $card);

            return $sharedTransaction->load(['category', 'shares', 'cardHolder']);
        });
    }
}
