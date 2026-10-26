<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\ListRecurringTransactionsAction;
use App\Http\Requests\Api\V1\Ledger\ListRecurringTransactionsRequest;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListRecurringTransactionsController
{
    public function __construct(private ListRecurringTransactionsAction $listRecurringTransactions) {}

    public function __invoke(ListRecurringTransactionsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        $rules = $this->listRecurringTransactions->handle(
            user: $user,
            perPage: $request->integer('per_page', ListRecurringTransactionsRequest::DEFAULT_PER_PAGE),
        );

        return RecurringTransactionResource::collection($rules->withQueryString());
    }
}
