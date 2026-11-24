<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final readonly class LockSharedAccount
{
    /**
     * Serializes share-writing and leaving per account. Call it first inside a database transaction. A booking that touches
     * another group (TRA-07) passes it too: ascending id order keeps two crosswise bookings from deadlocking.
     *
     * @throws ModelNotFoundException<SharedAccount>
     */
    public function handle(int $sharedAccountId, int ...$others): void
    {
        $ids = array_values(array_unique([$sharedAccountId, ...$others]));
        sort($ids);

        $locked = SharedAccount::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($locked->count() !== count($ids)) {
            throw new ModelNotFoundException()->setModel(SharedAccount::class, $ids);
        }
    }
}
