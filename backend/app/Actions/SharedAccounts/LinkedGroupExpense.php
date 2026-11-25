<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;

/**
 * TRA-07: a booking paid with a card of another group has an expense in that group, in full, paid by its group card.
 * Run inside the database transaction of the booking.
 */
final readonly class LinkedGroupExpense
{
    public function __construct(
        private LockSharedAccount $lock,
        private EnsurePotIsActive $bankIsOn,
        private ReplaceSharesAction $replaceShares,
    ) {}

    /**
     * The group of the linked expense of `$source`, to lock in id order with its own (`LockSharedAccount`).
     *
     * @return list<int>
     */
    public static function groupsOf(SharedTransaction $source): array
    {
        $groupId = SharedTransaction::query()->where('source_shared_transaction_id', $source->id)->value('shared_account_id');

        return is_int($groupId) ? [$groupId] : [];
    }

    /**
     * A delete of `$source` takes the linked expense with it.
     *
     * @throws BookClosed
     * @throws PotNotActive
     */
    public function remove(SharedTransaction $source): void
    {
        $linked = SharedTransaction::query()->where('source_shared_transaction_id', $source->id)->first();

        if ($linked === null) {
            return;
        }

        $this->lock->handle($linked->shared_account_id);
        $this->bankIsOn->handle($linked->shared_account_id);
        $this->drop($linked);
    }

    /**
     * Brings the linked expense in line with `$source`: replaces it, or removes it when `$source` no longer uses a card of
     * another group. `$cardGroups` holds the group of a newly chosen card; empty, the group of the existing expense stays.
     *
     * @param list<SharedAccount> $cardGroups
     *
     * @throws BookClosed
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function sync(SharedTransaction $source, array $cardGroups): void
    {
        $linked = SharedTransaction::query()->where('source_shared_transaction_id', $source->id)->first();
        $groupId = $cardGroups !== [] ? $cardGroups[0]->id : $linked?->shared_account_id;

        if ($groupId === null) {
            return;
        }

        $this->lock->handle($groupId);
        $this->bankIsOn->handle($groupId);

        if ($linked !== null) {
            $this->drop($linked);
        }

        if ($source->payment_method !== SharedPaymentMethod::ForeignGroupCard) {
            return;
        }

        $expense = new SharedTransaction([
            'type' => $source->type,
            'amount_cents' => $source->amount_cents,
            'booked_on' => $source->booked_on,
            'description' => $source->description,
            'category_id' => $source->category_id,
            'split_mode' => SplitMode::Equal,
            'payment_method' => SharedPaymentMethod::GroupCard,
            'card_digits' => $source->card_digits,
            'card_holder_id' => $source->paid_by,
        ]);
        $expense->shared_account_id = $groupId;
        $expense->created_by = $source->created_by;
        $expense->source_shared_transaction_id = $source->id;
        $expense->save();

        $members = SharedAccount::query()->findOrFail($groupId)->members()->get();
        $this->replaceShares->handle($expense, new Split(
            SplitMode::Equal,
            array_values($members->map(static fn(User $member): SplitParticipant => SplitParticipant::equalShare($member->id))->all()),
        ));
    }

    /**
     * @throws BookClosed
     */
    private function drop(SharedTransaction $linked): void
    {
        if ($linked->isClosed()) {
            throw BookClosed::create();
        }

        $linked->delete();
    }
}
