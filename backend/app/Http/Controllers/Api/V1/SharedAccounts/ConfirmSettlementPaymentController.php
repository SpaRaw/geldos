<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ConfirmSettlementPaymentAction;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyConfirmed;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentNotPaid;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\SettlementPayment;

final readonly class ConfirmSettlementPaymentController
{
    public function __construct(private ConfirmSettlementPaymentAction $confirmPayment) {}

    /**
     * @throws SettlementPaymentNotPaid
     * @throws SettlementPaymentAlreadyConfirmed
     */
    public function __invoke(SettlementPayment $settlementPayment): SettlementPaymentResource
    {
        return new SettlementPaymentResource($this->confirmPayment->handle($settlementPayment));
    }
}
