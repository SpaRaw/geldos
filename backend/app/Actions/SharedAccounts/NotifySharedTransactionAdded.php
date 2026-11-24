<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use App\Notifications\SharedTransactionAdded;
use App\Notifications\SharedTransactionNotice;
use App\Notifications\SharedTransactionOpened;
use Illuminate\Support\Facades\Notification;

final readonly class NotifySharedTransactionAdded
{
    /**
     * NOT-01: everyone concerned hears about a new entry. An open entry concerns every member, since any of them may
     * have paid it.
     */
    public function handle(User $creator, SharedAccount $sharedAccount, SharedTransaction $sharedTransaction): void
    {
        $members = $sharedAccount->loadMissing('members')->members;
        $notice = new SharedTransactionNotice(
            $sharedAccount->id,
            $sharedTransaction->id,
            $sharedAccount->name,
            $creator->username,
            $sharedTransaction->amount_cents,
        );

        if ($sharedTransaction->isOpen()) {
            Notification::send(
                $members->reject(static fn(User $member): bool => $member->id === $creator->id)->values(),
                new SharedTransactionOpened($notice),
            );

            return;
        }

        $affectedIds = $sharedTransaction->shares
            ->pluck('user_id')
            ->when($sharedTransaction->paid_by !== null, static fn($ids) => $ids->push($sharedTransaction->paid_by))
            ->unique()
            ->reject(static fn(int $id): bool => $id === $creator->id)
            ->values();

        Notification::send(
            $members->whereIn('id', $affectedIds->all())->values(),
            new SharedTransactionAdded($notice),
        );
    }
}
