<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListPaymentOptionsAction;
use App\Http\Resources\Api\V1\SharedAccounts\PaymentMethodOptionsResource;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class ListPaymentMethodsController
{
    public function __construct(private ListPaymentOptionsAction $listPaymentOptions) {}

    public function __invoke(SharedAccount $sharedAccount, #[CurrentUser] User $user): PaymentMethodOptionsResource
    {
        return new PaymentMethodOptionsResource($this->listPaymentOptions->handle($user, $sharedAccount));
    }
}
