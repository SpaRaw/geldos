<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListSharedTransactionsAction;
use App\Http\Requests\Api\V1\SharedAccounts\ListSharedTransactionsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\SharedAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListSharedTransactionsController
{
    public function __construct(private ListSharedTransactionsAction $listSharedTransactions) {}

    public function __invoke(ListSharedTransactionsRequest $request, SharedAccount $sharedAccount): AnonymousResourceCollection
    {
        $transactions = $this->listSharedTransactions->handle(
            $sharedAccount,
            $request->integer('per_page', ListSharedTransactionsRequest::DEFAULT_PER_PAGE),
        );

        return SharedTransactionResource::collection($transactions->withQueryString());
    }
}
