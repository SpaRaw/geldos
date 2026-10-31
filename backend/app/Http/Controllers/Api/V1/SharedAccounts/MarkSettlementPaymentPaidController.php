<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\MarkSettlementPaymentPaidAction;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyPaid;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\SettlementPayment;

final readonly class MarkSettlementPaymentPaidController
{
    public function __construct(private MarkSettlementPaymentPaidAction $markPaid) {}

    /**
     * @throws SettlementPaymentAlreadyPaid
     */
    public function __invoke(SettlementPayment $settlementPayment): SettlementPaymentResource
    {
        return new SettlementPaymentResource($this->markPaid->handle($settlementPayment));
    }
}
