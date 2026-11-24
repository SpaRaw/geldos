<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\LastUsedPayment;
use App\Actions\SharedAccounts\MemberCards;
use App\Http\Resources\Api\V1\SharedAccounts\PaymentMethodOptionsResource;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Http\Request;

final readonly class ListPaymentMethodsController
{
    public function __construct(private MemberCards $memberCards, private LastUsedPayment $lastUsed) {}

    public function __invoke(Request $request, SharedAccount $sharedAccount): PaymentMethodOptionsResource
    {
        /** @var User $user */
        $user = $request->user();
        $cards = $this->memberCards->list($sharedAccount->id);

        return new PaymentMethodOptionsResource($cards, $this->lastUsed->handle($user, $sharedAccount, $cards));
    }
}
