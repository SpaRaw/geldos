<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedTransaction;
use App\Models\Transaction;

/**
 * VER-01, VER-06: the payer's private account shows the full amount paid, linked to the shared transaction.
 */
final readonly class MirrorSharedTransactionAction
{
    public function __construct(private TargetAccountResolver $targetAccount) {}

    /**
     * Creates the mirror or brings it in line with the shared transaction, moving it when the payer changed.
     */
    public function handle(SharedTransaction $sharedTransaction): Transaction
    {
        $payer = ($sharedTransaction->relationLoaded('payer') ? $sharedTransaction->payer : null)
            ?? $sharedTransaction->payer()->firstOrFail();
        $sharedAccount = ($sharedTransaction->relationLoaded('sharedAccount') ? $sharedTransaction->sharedAccount : null)
            ?? $sharedTransaction->sharedAccount()->firstOrFail();
        $account = $this->targetAccount->handle($payer, $sharedAccount);

        $mirror = Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->first() ?? new Transaction();
        $mirror->shared_transaction_id = $sharedTransaction->id;
        $mirror->fill([
            'type' => $sharedTransaction->type,
            'amount_cents' => $sharedTransaction->amount_cents,
            'booked_on' => $sharedTransaction->booked_on,
            'description' => $sharedTransaction->description,
            'category_id' => $sharedTransaction->category_id,
        ]);
        $mirror->user()->associate($payer);
        $mirror->account()->associate($account);
        $mirror->save();

        return $mirror;
    }
}
