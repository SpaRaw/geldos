<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Database\DatabaseManager;

final readonly class UpdateSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private EditSharedTransaction $edit,
    ) {}

    /**
     * Changes everything except the split. The caller must not change the amount here: the shares would no longer add up.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws BookClosed
     * @throws CardUnavailable
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     */
    public function handle(User $editor, SharedTransaction $sharedTransaction, array $changes): SharedTransaction
    {
        $otherGroups = $this->edit->otherGroups($sharedTransaction, $changes);

        return $this->database->transaction(function () use ($editor, $sharedTransaction, $changes, $otherGroups): SharedTransaction {
            $this->edit->lockAndAuthorize($editor, $sharedTransaction, $otherGroups);

            $card = $this->edit->apply($editor, $sharedTransaction, $changes);
            $this->edit->placeMirror($sharedTransaction, $card);

            return $sharedTransaction->load(['category', 'shares', 'cardHolder']);
        });
    }
}
