<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Domain\SharedAccounts\PayPalMeLink;
use App\Models\SettlementPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property SettlementPayment $resource
 */
final class SettlementPaymentResource extends JsonResource
{
    /**
     * @return array{id: int, from_user_id: int, to_user_id: int, amount_cents: int, paid_at: string|null, confirmed_at: string|null, paypal_me_url: string|null}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $paypalMeName = $this->resource->recipient->paypal_me_name;

        return [
            'id' => $this->resource->id,
            'from_user_id' => $this->resource->from_user_id,
            'to_user_id' => $this->resource->to_user_id,
            'amount_cents' => $this->resource->amount_cents,
            'paid_at' => $this->resource->paid_at?->toIso8601String(),
            'confirmed_at' => $this->resource->confirmed_at?->toIso8601String(),
            'paypal_me_url' => $paypalMeName === null
                ? null
                : PayPalMeLink::url($paypalMeName, $this->resource->amount_cents),
        ];
    }
}
