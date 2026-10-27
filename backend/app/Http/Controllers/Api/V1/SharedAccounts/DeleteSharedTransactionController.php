<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use Illuminate\Http\Response;

final readonly class DeleteSharedTransactionController
{
    public function __construct(private DeleteSharedTransactionAction $deleteSharedTransaction) {}

    public function __invoke(SharedAccount $sharedAccount, SharedTransaction $transaction): Response
    {
        $this->deleteSharedTransaction->handle($transaction);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
