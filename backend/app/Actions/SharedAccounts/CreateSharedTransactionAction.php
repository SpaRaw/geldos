<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class CreateSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private ReplaceSharesAction $replaceShares,
        private MirrorSharedTransactionAction $mirror,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handle(
        User $creator,
        SharedAccount $sharedAccount,
        int $paidBy,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
    ): SharedTransaction {
        return $this->database->transaction(function () use ($creator, $sharedAccount, $paidBy, $type, $amount, $bookedOn, $description, $categoryId, $split): SharedTransaction {
            $sharedTransaction = $sharedAccount->transactions()->make([
                'type' => $type,
                'amount_cents' => $amount->cents(),
                'booked_on' => $bookedOn,
                'description' => $description === '' ? null : $description,
                'category_id' => $categoryId,
                'paid_by' => $paidBy,
                'split_mode' => $split->mode,
            ]);

            $sharedTransaction->creator()->associate($creator);
            $sharedTransaction->save();

            $this->replaceShares->handle($sharedTransaction, $split);
            $this->mirror->handle($sharedTransaction);

            return $sharedTransaction->load(['category', 'shares']);
        });
    }
}
