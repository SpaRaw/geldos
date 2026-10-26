<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Models\SharedTransaction;
use Illuminate\Http\Response;

final readonly class DeleteSharedTransactionController
{
    public function __construct(private DeleteSharedTransactionAction $deleteSharedTransaction) {}

    public function __invoke(SharedTransaction $sharedTransaction): Response
    {
        $this->deleteSharedTransaction->handle($sharedTransaction);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
