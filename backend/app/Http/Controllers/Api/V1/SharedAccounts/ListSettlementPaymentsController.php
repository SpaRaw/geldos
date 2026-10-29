<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListSettlementPaymentsAction;
use App\Http\Requests\Api\V1\SharedAccounts\ListSettlementPaymentsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\SharedAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListSettlementPaymentsController
{
    public function __construct(private ListSettlementPaymentsAction $listPayments) {}

    public function __invoke(ListSettlementPaymentsRequest $request, SharedAccount $sharedAccount): AnonymousResourceCollection
    {
        $payments = $this->listPayments->handle(
            $sharedAccount,
            $request->integer('per_page', ListSettlementPaymentsRequest::DEFAULT_PER_PAGE),
        );

        return SettlementPaymentResource::collection($payments->withQueryString());
    }
}
