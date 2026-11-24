<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\Split;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class PersistSharedTransaction
{
    public function __construct(
        private DatabaseManager $database,
        private ReplaceSharesAction $replaceShares,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
        private NotifySharedTransactionAdded $notify,
    ) {}

    public function draft(
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
    ): SharedTransaction {
        return $sharedAccount->transactions()->make([
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'booked_on' => $bookedOn,
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
            'split_mode' => $split->mode,
            'payment_method' => SharedPaymentMethod::Cash,
        ]);
    }

    /**
     * `$cardAccounts` holds the account of the chosen private card, or nothing: the mirror then goes to the payer's target
     * account (VER-05).
     *
     * @param list<Account> $cardAccounts
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handle(SharedTransaction $draft, User $creator, SharedAccount $sharedAccount, Split $split, array $cardAccounts = []): SharedTransaction
    {
        $created = $this->database->transaction(function () use ($draft, $creator, $sharedAccount, $split, $cardAccounts): SharedTransaction {
            $this->lock->handle($sharedAccount->id);

            $draft->creator()->associate($creator);
            $draft->setRelation('sharedAccount', $sharedAccount);
            $draft->save();

            $this->replaceShares->handle($draft, $split);
            $this->mirror->handle($draft);

            foreach ($cardAccounts as $cardAccount) {
                $this->mirror->moveTo($draft, $cardAccount);
            }

            return $draft->loadMissing(['category', 'shares']);
        });

        $this->database->connection()->afterCommit(fn() => $this->notify->handle($creator, $sharedAccount, $created));

        return $created;
    }
}
