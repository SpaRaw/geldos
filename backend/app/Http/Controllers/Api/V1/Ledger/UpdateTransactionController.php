<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\UpdateTransactionAction;
use App\Domain\Ledger\Exceptions\BookIsClosed;
use App\Http\Requests\Api\V1\Ledger\UpdateTransactionRequest;
use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Transaction;

final readonly class UpdateTransactionController
{
    public function __construct(private UpdateTransactionAction $updateTransaction) {}

    /**
     * @throws BookIsClosed
     */
    public function __invoke(UpdateTransactionRequest $request, Transaction $transaction): TransactionResource
    {
        return new TransactionResource($this->updateTransaction->handle($transaction, $request->validated()));
    }
}
