<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\SharedAccountCard;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;

final readonly class EditSharedTransaction
{
    public function __construct(
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
        private Gate $gate,
        private ResolvePaymentCard $resolveCard,
        private EnsurePotIsActive $bankIsOn,
        private LinkedGroupExpense $linkedExpense,
    ) {}

    /**
     * The linked group and a newly chosen card's group of an edit (TRA-07). Call it before the transaction: a plain read
     * inside would open the REPEATABLE READ snapshot before the lock, and the re-read under the lock would go stale.
     *
     * @param array<string, mixed> $changes
     *
     * @return list<int>
     */
    public function otherGroups(SharedTransaction $sharedTransaction, array $changes): array
    {
        $newCardGroup = ($changes['payment_method'] ?? null) === SharedPaymentMethod::ForeignGroupCard->value && is_int($changes['card_id'] ?? null)
            ? SharedAccountCard::query()->whereKey($changes['card_id'])->value('shared_account_id')
            : null;

        return [...LinkedGroupExpense::groupsOf($sharedTransaction), ...(is_int($newCardGroup) ? [$newCardGroup] : [])];
    }

    /**
     * The caller authorized `$editor` before the lock. A claim can move the rights in between (GEM-13), so the entry
     * is read again under the lock and authorized once more. A booking of a closed book never changes (ABS-03).
     *
     * `$otherGroups` (from `otherGroups()`) are locked with it, in id order (TRA-07).
     *
     * @param list<int> $otherGroups
     *
     * @throws BookClosed
     */
    public function lockAndAuthorize(User $editor, SharedTransaction $sharedTransaction, array $otherGroups = []): void
    {
        $this->lock->handle($sharedTransaction->shared_account_id, ...$otherGroups);
        $sharedTransaction->refresh();
        $this->gate->forUser($editor)->authorize('update', $sharedTransaction);

        if ($sharedTransaction->isClosed()) {
            throw BookClosed::create();
        }
    }

    /**
     * GEM-13: the payer of a claimed entry stays the claimer; the creator may open the payer of an expense or set one.
     * TRA-07: a `card_id` makes the card's owner the payer (the editor for a card of another group, no payer for a group
     * card) and returns what the card decides. Leaving a card clears its snapshots. GEM-25: a booking the shared account
     * pays has no payer, and it changes only while the bank account is on (GEM-32).
     *
     * @param array<string, mixed> $changes
     *
     * @throws CardUnavailable
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     */
    public function apply(User $editor, SharedTransaction $sharedTransaction, array $changes): ResolvedCard
    {
        $wasPaidByShared = $sharedTransaction->payment_method->paidByShared();
        $method = SharedPaymentMethod::tryFrom(is_string($changes['payment_method'] ?? null) ? $changes['payment_method'] : '') ?? $sharedTransaction->payment_method;
        $cardId = $changes['card_id'] ?? null;
        unset($changes['card_id']);
        $card = ResolvedCard::none();

        if (is_int($cardId)) {
            $card = $this->resolveCard->handle($editor, $sharedTransaction->sharedAccount()->firstOrFail(), new SharedPayment($method, $cardId));
            $changes = [...$changes, 'paid_by' => $card->payerId === ResolvedCard::NONE ? null : $card->payerId, 'card_digits' => $card->digits, 'card_holder_id' => $card->holderId === ResolvedCard::NONE ? null : $card->holderId, 'card_group_name' => $card->cardGroups[0]->name ?? null];
        } elseif (array_key_exists('payment_method', $changes) && ! $method->usesCard()) {
            $changes = [...$changes, 'card_digits' => null, 'card_holder_id' => null, 'card_group_name' => null];
        }

        if ($method->paidByShared()) {
            $changes['paid_by'] = null;
        }

        if ($wasPaidByShared || $method->paidByShared()) {
            $this->bankIsOn->handle($sharedTransaction->shared_account_id);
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

        return $card;
    }

    /**
     * The linked expense of another group follows every change (TRA-07); a switch away from such a card removes it.
     *
     * @throws BookClosed
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function placeMirror(SharedTransaction $sharedTransaction, ResolvedCard $card): void
    {
        $this->mirror->handle($sharedTransaction);

        foreach ($card->mirrorAccounts as $mirrorAccount) {
            $this->mirror->moveTo($sharedTransaction, $mirrorAccount);
        }

        $this->linkedExpense->sync($sharedTransaction, $card->cardGroups);
    }
}
