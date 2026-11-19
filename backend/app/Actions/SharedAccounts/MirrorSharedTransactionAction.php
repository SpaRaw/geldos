<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\Transaction;

/**
 * VER-01, VER-06: the payer's private account shows the full amount paid, linked to the shared transaction.
 */
final readonly class MirrorSharedTransactionAction
{
    public function __construct(private TargetAccountResolver $targetAccount) {}

    /**
     * Creates the mirror or brings it in line with the shared transaction. An existing mirror stays on the account it was
     * booked to; only a new mirror or a changed payer resolves the payer's current target account (VER-05).
     * While the payer is open nobody has paid yet, and the pot pays no private account, so there is no mirror (GEM-11, GEM-17): an existing one is removed.
     * TRA-07: the payment method and the card digits of the mirror follow the shared booking. A booking the shared account
     * pays or a card of another group has no mirror (GEM-25).
     */
    public function handle(SharedTransaction $sharedTransaction): void
    {
        $mirrorMethod = $sharedTransaction->payment_method->mirrorMethod();

        if ($sharedTransaction->paid_by === null || $mirrorMethod === null) {
            Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->delete();

            return;
        }

        $payer = ($sharedTransaction->relationLoaded('payer') ? $sharedTransaction->payer : null)
            ?? $sharedTransaction->payer()->firstOrFail();

        $mirror = Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->first();
        $staysOnAccount = $mirror !== null && $mirror->user_id === $payer->id;
        $mirror ??= new Transaction();

        $mirror->shared_transaction_id = $sharedTransaction->id;
        $mirror->fill([
            'type' => $sharedTransaction->type,
            'amount_cents' => $sharedTransaction->amount_cents,
            'booked_on' => $sharedTransaction->booked_on,
            'description' => $sharedTransaction->description,
            'category_id' => $sharedTransaction->category_id,
            'payment_method' => $mirrorMethod,
            'card_digits' => $sharedTransaction->card_digits,
        ]);
        $mirror->user()->associate($payer);

        if (! $staysOnAccount) {
            $mirror->account()->associate($this->targetAccount->handle($payer, $this->sharedAccountOf($sharedTransaction)));
        }

        $mirror->save();
    }

    /**
     * OCR-07, TRA-07: the mirror goes to the account of the scanned or chosen card instead of the target account. Call
     * it right after `handle()`, in the same database transaction. Later edits keep it there, like any mirror.
     */
    public function moveTo(SharedTransaction $sharedTransaction, Account $account): void
    {
        Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->update(['account_id' => $account->id]);
    }

    private function sharedAccountOf(SharedTransaction $sharedTransaction): SharedAccount
    {
        return ($sharedTransaction->relationLoaded('sharedAccount') ? $sharedTransaction->sharedAccount : null)
            ?? $sharedTransaction->sharedAccount()->firstOrFail();
    }
}
