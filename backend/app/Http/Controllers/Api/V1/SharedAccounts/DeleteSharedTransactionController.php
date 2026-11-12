<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class DeleteSharedTransactionController
{
    public function __construct(private DeleteSharedTransactionAction $deleteSharedTransaction) {}

    /**
     * @throws BookClosed
     * @throws PotNotActive
     */
    public function __invoke(SharedAccount $sharedAccount, SharedTransaction $transaction, #[CurrentUser] User $user): Response
    {
        $this->deleteSharedTransaction->handle($user, $transaction);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
