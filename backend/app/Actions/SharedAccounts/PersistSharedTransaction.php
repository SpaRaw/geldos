<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\Split;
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
        private EnsurePotIsActive $bankIsOn,
        private LinkedGroupExpense $linkedExpense,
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
     * `$card` decides payer, mirror account and holder. Without a mirror account the mirror goes to the payer's target
     * account (VER-05).
     *
     * @throws BookClosed
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function handle(SharedTransaction $draft, User $creator, SharedAccount $sharedAccount, Split $split, ResolvedCard $card): SharedTransaction
    {
        if ($card->chosen) {
            $draft->paid_by = $card->payerId === ResolvedCard::NONE ? null : $card->payerId;
            $draft->card_digits = $card->digits;
            $draft->card_holder_id = $card->holderId === ResolvedCard::NONE ? null : $card->holderId;
            $draft->card_group_name = $card->cardGroups[0]->name ?? null;
        }

        $created = $this->database->transaction(function () use ($draft, $creator, $sharedAccount, $split, $card): SharedTransaction {
            $this->lock->handle($sharedAccount->id, ...array_map(static fn(SharedAccount $group): int => $group->id, $card->cardGroups));

            if ($draft->payment_method->paidByShared()) {
                $this->bankIsOn->handle($sharedAccount->id);
            }

            $draft->creator()->associate($creator);
            $draft->setRelation('sharedAccount', $sharedAccount);
            $draft->save();

            $this->replaceShares->handle($draft, $split);
            $this->mirror->handle($draft);

            foreach ($card->mirrorAccounts as $mirrorAccount) {
                $this->mirror->moveTo($draft, $mirrorAccount);
            }

            if ($card->cardGroups !== []) {
                $this->linkedExpense->sync($draft, $card->cardGroups);
            }

            return $draft->loadMissing(['category', 'shares', 'cardHolder']);
        });

        $this->database->connection()->afterCommit(fn() => $this->notify->handle($creator, $sharedAccount, $created));

        return $created;
    }
}
