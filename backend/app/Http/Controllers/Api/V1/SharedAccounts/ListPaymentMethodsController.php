<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\MemberCards;
use App\Http\Resources\Api\V1\SharedAccounts\PaymentMethodOptionsResource;
use App\Models\SharedAccount;

final readonly class ListPaymentMethodsController
{
    public function __construct(private MemberCards $memberCards) {}

    public function __invoke(SharedAccount $sharedAccount): PaymentMethodOptionsResource
    {
        return new PaymentMethodOptionsResource($this->memberCards->list($sharedAccount->id));
    }
}
