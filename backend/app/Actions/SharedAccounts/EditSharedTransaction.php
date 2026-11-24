<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\Account;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;

final readonly class EditSharedTransaction
{
    public function __construct(
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
        private Gate $gate,
        private MemberCards $memberCards,
    ) {}

    /**
     * The caller authorized `$editor` before the lock. A claim can move the rights in between (GEM-13), so the entry
     * is read again under the lock and authorized once more. A booking of a closed book never changes (ABS-03).
     *
     * @throws BookClosed
     */
    public function lockAndAuthorize(User $editor, SharedTransaction $sharedTransaction): void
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
    public function apply(SharedTransaction $sharedTransaction, array $changes): array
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
    public function placeMirror(SharedTransaction $sharedTransaction, array $cardAccounts): void
    {
        $this->mirror->handle($sharedTransaction);

        foreach ($cardAccounts as $cardAccount) {
            $this->mirror->moveTo($sharedTransaction, $cardAccount);
        }
    }
}
