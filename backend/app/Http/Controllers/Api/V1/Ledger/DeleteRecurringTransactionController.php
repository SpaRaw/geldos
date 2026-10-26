<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\DeleteRecurringTransactionAction;
use App\Models\RecurringTransaction;
use Illuminate\Http\Response;

final readonly class DeleteRecurringTransactionController
{
    public function __construct(private DeleteRecurringTransactionAction $deleteRecurringTransaction) {}

    public function __invoke(RecurringTransaction $recurringTransaction): Response
    {
        $this->deleteRecurringTransaction->handle($recurringTransaction);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
