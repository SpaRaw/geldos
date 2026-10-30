<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\UpdateRecurringTransactionAction;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Http\Requests\Api\V1\Ledger\UpdateRecurringTransactionRequest;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\RecurringTransaction;

final readonly class UpdateRecurringTransactionController
{
    public function __construct(private UpdateRecurringTransactionAction $updateRecurringTransaction) {}

    /**
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function __invoke(UpdateRecurringTransactionRequest $request, RecurringTransaction $recurringTransaction): RecurringTransactionResource
    {
        return new RecurringTransactionResource(
            $this->updateRecurringTransaction->handle($recurringTransaction, $request->changes()),
        );
    }
}
