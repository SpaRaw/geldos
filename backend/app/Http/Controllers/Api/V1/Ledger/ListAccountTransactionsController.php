<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\ListAccountTransactionsAction;
use App\Http\Requests\Api\V1\Ledger\ListAccountTransactionsRequest;
use App\Http\Resources\Api\V1\Ledger\AccountTransactionResource;
use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListAccountTransactionsController
{
    public function __construct(private ListAccountTransactionsAction $listAccountTransactions) {}

    public function __invoke(ListAccountTransactionsRequest $request, Account $account): AnonymousResourceCollection
    {
        $transactions = $this->listAccountTransactions->handle(
            account: $account,
            from: CarbonImmutable::parse($request->string('from', ListAccountTransactionsAction::PERIOD_START)->toString()),
            to: CarbonImmutable::parse($request->string('to', ListAccountTransactionsAction::PERIOD_END)->toString()),
            categoryIds: $request->filled('category_id') ? [$request->integer('category_id')] : [],
        );

        return AccountTransactionResource::collection($transactions);
    }
}
