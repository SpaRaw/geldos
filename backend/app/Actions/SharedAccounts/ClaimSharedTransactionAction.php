<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\PayerAlreadySet;
use App\Models\SharedTransaction;
use App\Models\User;
use App\Notifications\SharedTransactionClaimed;
use App\Notifications\SharedTransactionNotice;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;

/**
 * GEM-12: a member claims an open entry as its payer. From then on it counts like any other expense.
 */
final readonly class ClaimSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
    ) {}

    /**
     * The claimer must be a member of the account; the caller authorizes that. The account lock makes the first
     * claim win: a later one sees the payer and fails.
     *
     * @throws BookClosed
     * @throws PayerAlreadySet
     */
    public function handle(User $claimer, SharedTransaction $sharedTransaction): SharedTransaction
    {
        $claimed = $this->database->transaction(function () use ($claimer, $sharedTransaction): SharedTransaction {
            $this->lock->handle($sharedTransaction->shared_account_id);
            $sharedTransaction->refresh();

            if ($sharedTransaction->isClosed()) {
                throw BookClosed::create();
            }

            if (! $sharedTransaction->isOpen()) {
                throw PayerAlreadySet::create();
            }

            $sharedTransaction->paid_by = $claimer->id;
            $sharedTransaction->claimed_at = Date::now();
            $sharedTransaction->save();
            $this->mirror->handle($sharedTransaction);

            return $sharedTransaction->load(['category', 'shares', 'cardHolder']);
        });

        $this->database->connection()->afterCommit(fn() => $this->notify($claimer, $claimed));

        return $claimed;
    }

    /**
     * NOT-01: the creator and the participants hear who paid, the claimer does not.
     */
    private function notify(User $claimer, SharedTransaction $sharedTransaction): void
    {
        $sharedAccount = $sharedTransaction->sharedAccount()->firstOrFail();
        $concernedIds = $sharedTransaction->shares->pluck('user_id')->push($sharedTransaction->created_by)->all();

        Notification::send(
            $sharedAccount->members()
                ->whereIn('users.id', $concernedIds)
                ->whereKeyNot($claimer->id)
                ->get(),
            new SharedTransactionClaimed(new SharedTransactionNotice(
                $sharedAccount->id,
                $sharedTransaction->id,
                $sharedAccount->name,
                $claimer->username,
                $sharedTransaction->amount_cents,
            )),
        );
    }
}
