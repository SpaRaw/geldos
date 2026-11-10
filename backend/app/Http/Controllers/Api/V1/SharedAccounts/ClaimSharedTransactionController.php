<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ClaimSharedTransactionAction;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\PayerAlreadySet;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class ClaimSharedTransactionController
{
    public function __construct(private ClaimSharedTransactionAction $claimSharedTransaction) {}

    /**
     * @throws BookClosed
     * @throws PayerAlreadySet
     */
    public function __invoke(SharedAccount $sharedAccount, SharedTransaction $transaction, #[CurrentUser] User $user): SharedTransactionResource
    {
        return new SharedTransactionResource($this->claimSharedTransaction->handle($user, $transaction));
    }
}
