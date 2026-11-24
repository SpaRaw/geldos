<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Models\SharedTransaction;
use App\Models\User;
use App\Notifications\SharedTransactionClaimReleased;
use App\Notifications\SharedTransactionNotice;
use Illuminate\Database\DatabaseManager;

/**
 * GEM-12: the claimer gives a claim back. The entry is open again and its mirror goes (GEM-11).
 */
final readonly class ReleaseSharedTransactionClaimAction
{
    public function __construct(
        private DatabaseManager $database,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
    ) {}

    /**
     * The caller authorizes that the user holds the claim. Under the account lock the entry is read again: when the
     * claim is gone already (a repeated request), nothing changes. A closed book keeps its claims (ABS-03).
     *
     * @throws BookClosed
     */
    public function handle(User $claimer, SharedTransaction $sharedTransaction): SharedTransaction
    {
        $released = $this->database->transaction(function () use ($claimer, $sharedTransaction): bool {
            $this->lock->handle($sharedTransaction->shared_account_id);
            $sharedTransaction->refresh();

            if ($sharedTransaction->isClosed()) {
                throw BookClosed::create();
            }

            if ($sharedTransaction->claimed_at === null || $sharedTransaction->paid_by !== $claimer->id) {
                return false;
            }

            $sharedTransaction->paid_by = null;
            $sharedTransaction->claimed_at = null;
            $sharedTransaction->save();
            $this->mirror->handle($sharedTransaction);

            return true;
        });

        if ($released && $sharedTransaction->created_by !== $claimer->id) {
            $creator = $sharedTransaction->creator()->firstOrFail();
            $notice = new SharedTransactionNotice(
                $sharedTransaction->shared_account_id,
                $sharedTransaction->id,
                $sharedTransaction->sharedAccount()->firstOrFail()->name,
                $claimer->username,
                $sharedTransaction->amount_cents,
            );
            $this->database->connection()->afterCommit(static fn() => $creator->notify(new SharedTransactionClaimReleased($notice)));
        }

        return $sharedTransaction->load(['category', 'shares', 'cardHolder']);
    }
}
