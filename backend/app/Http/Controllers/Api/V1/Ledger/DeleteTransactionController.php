<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\DeleteTransactionAction;
use App\Domain\Ledger\Exceptions\BookIsClosed;
use App\Models\Transaction;
use Illuminate\Http\Response;

final readonly class DeleteTransactionController
{
    public function __construct(private DeleteTransactionAction $deleteTransaction) {}

    /**
     * @throws BookIsClosed
     */
    public function __invoke(Transaction $transaction): Response
    {
        $this->deleteTransaction->handle($transaction);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
