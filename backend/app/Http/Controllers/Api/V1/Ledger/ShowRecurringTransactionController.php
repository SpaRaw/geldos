<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\RecurringTransaction;

final readonly class ShowRecurringTransactionController
{
    public function __invoke(RecurringTransaction $recurringTransaction): RecurringTransactionResource
    {
        return new RecurringTransactionResource($recurringTransaction->load('category'));
    }
}
