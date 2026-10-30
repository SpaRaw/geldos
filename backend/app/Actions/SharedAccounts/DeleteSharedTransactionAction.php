<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedTransaction;
use App\Models\Transaction;
use Illuminate\Database\DatabaseManager;

final readonly class DeleteSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
    ) {}

    public function handle(SharedTransaction $sharedTransaction): void
    {
        $this->database->transaction(function () use ($sharedTransaction): void {
            $this->lock->handle($sharedTransaction->shared_account_id);

            Transaction::query()->where('shared_transaction_id', $sharedTransaction->id)->delete();
            $sharedTransaction->delete();
        });
    }
}
