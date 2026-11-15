<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\Split;
use App\Models\Account;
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
        private MemberCards $memberCards,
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
     */
    public function handle(User $editor, SharedTransaction $sharedTransaction, array $changes): SharedTransaction
    {
        return $this->database->transaction(function () use ($editor, $sharedTransaction, $changes): SharedTransaction {
            $this->lockAndAuthorize($editor, $sharedTransaction);

            $cardAccounts = $this->apply($sharedTransaction, $changes);
            $this->placeMirror($sharedTransaction, $cardAccounts);

            return $sharedTransaction->load(['category', 'shares']);
        });
    }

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
     * @throws SplitSumMismatch
     */
    public function handleWithSplit(User $editor, SharedTransaction $sharedTransaction, array $changes, Split $split): SharedTransaction
    {
        return $this->database->transaction(function () use ($editor, $sharedTransaction, $changes, $split): SharedTransaction {
            $this->lockAndAuthorize($editor, $sharedTransaction);

            $sharedTransaction->split_mode = $split->mode;
            $cardAccounts = $this->apply($sharedTransaction, $changes);

            $this->replaceShares->handle($sharedTransaction, $split);
            $this->placeMirror($sharedTransaction, $cardAccounts);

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
     * TRA-07: a `card_id` makes the card's owner the payer and returns the card's account for the mirror. Leaving the
     * private card clears the digits.
     *
     * @param array<string, mixed> $changes
     *
     * @throws CardUnavailable
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     *
     * @return list<Account> the account of a newly chosen card, else empty
     */
    private function apply(SharedTransaction $sharedTransaction, array $changes): array
    {
        $cardId = $changes['card_id'] ?? null;
        unset($changes['card_id']);
        $cardAccounts = [];

        if (is_int($cardId)) {
            $card = $this->memberCards->find($sharedTransaction->shared_account_id, $cardId);
            $cardAccount = $card->account;
            $cardAccounts = [$cardAccount];
            $changes['paid_by'] = $cardAccount->user_id;
            $changes['card_digits'] = $card->digits;
        } elseif (($changes['payment_method'] ?? null) !== null && $changes['payment_method'] !== SharedPaymentMethod::PrivateCard->value) {
            $changes['card_digits'] = null;
        }

        $claimedBy = $sharedTransaction->claimed_at !== null ? $sharedTransaction->paid_by : null;

        if ($claimedBy !== null && (array_key_exists('paid_by', $changes) && $changes['paid_by'] !== $claimedBy)) {
            throw ClaimedPayerIsFixed::create();
        }

        $sharedTransaction->fill($changes);

        if ($sharedTransaction->isOpen() && $sharedTransaction->type !== TransactionType::Expense) {
            throw OpenPayerNeedsExpense::create();
        }

        $sharedTransaction->save();

        return $cardAccounts;
    }

    /**
     * @param list<Account> $cardAccounts
     */
    private function placeMirror(SharedTransaction $sharedTransaction, array $cardAccounts): void
    {
        $this->mirror->handle($sharedTransaction);

        foreach ($cardAccounts as $cardAccount) {
            $this->mirror->moveTo($sharedTransaction, $cardAccount);
        }
    }
}
