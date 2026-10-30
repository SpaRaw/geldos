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
use App\Notifications\SharedTransactionAdded;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Notification;

final readonly class CreateSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private ReplaceSharesAction $replaceShares,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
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
        $created = $this->database->transaction(function () use ($creator, $sharedAccount, $paidBy, $type, $amount, $bookedOn, $description, $categoryId, $split): SharedTransaction {
            $this->lock->handle($sharedAccount->id);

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

        $this->database->connection()->afterCommit(fn() => $this->notifyAffectedMembers($creator, $sharedAccount, $created));

        return $created;
    }

    private function notifyAffectedMembers(User $creator, SharedAccount $sharedAccount, SharedTransaction $sharedTransaction): void
    {
        $affectedIds = $sharedTransaction->shares
            ->pluck('user_id')
            ->push($sharedTransaction->paid_by)
            ->unique()
            ->reject(static fn(int $id): bool => $id === $creator->id)
            ->values();

        Notification::send(
            User::query()->whereIn('id', $affectedIds)->get(),
            new SharedTransactionAdded(
                $sharedAccount->id,
                $sharedTransaction->id,
                $sharedAccount->name,
                $creator->username,
                $sharedTransaction->amount_cents,
            ),
        );
    }
}
