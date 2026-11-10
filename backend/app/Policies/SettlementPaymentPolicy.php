<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SettlementPayment;
use App\Models\User;

/**
 * GEM-06: the payer marks a payment as paid, the recipient confirms the receipt.
 */
final readonly class SettlementPaymentPolicy
{
    public function markPaid(User $user, SettlementPayment $settlementPayment): bool
    {
        return $settlementPayment->from_user_id === $user->id && $this->isMember($user, $settlementPayment);
    }

    public function confirm(User $user, SettlementPayment $settlementPayment): bool
    {
        return $settlementPayment->to_user_id === $user->id && $this->isMember($user, $settlementPayment);
    }

    private function isMember(User $user, SettlementPayment $settlementPayment): bool
    {
        return $settlementPayment->loadMissing('settlement.sharedAccount')->settlement->sharedAccount->hasMember($user);
    }
}
