<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ReleaseSharedTransactionClaimAction;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class ReleaseSharedTransactionClaimController
{
    public function __construct(private ReleaseSharedTransactionClaimAction $releaseClaim) {}

    /**
     * @throws BookClosed
     */
    public function __invoke(SharedAccount $sharedAccount, SharedTransaction $transaction, #[CurrentUser] User $user): SharedTransactionResource
    {
        return new SharedTransactionResource($this->releaseClaim->handle($user, $transaction));
    }
}
