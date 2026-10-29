<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListSettlementPaymentsAction;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\SharedAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListSettlementPaymentsController
{
    public function __construct(private ListSettlementPaymentsAction $listPayments) {}

    public function __invoke(SharedAccount $sharedAccount): AnonymousResourceCollection
    {
        return SettlementPaymentResource::collection($this->listPayments->handle($sharedAccount));
    }
}
