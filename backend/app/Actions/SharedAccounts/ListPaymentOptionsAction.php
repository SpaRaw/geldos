<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\SharedPayment;
use App\Models\SharedAccount;
use App\Models\SharedAccountCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * TRA-07, KON-09: what a member can pay a booking of this group with. Cards of other groups are only the member's own.
 */
final readonly class ListPaymentOptionsAction
{
    public function __construct(private MemberCards $memberCards, private LastUsedPayment $lastUsed) {}

    public function handle(User $member, SharedAccount $sharedAccount): PaymentOptions
    {
        $bankOn = $sharedAccount->has_bank_account;

        $options = new PaymentOptions(
            $this->memberCards->list($sharedAccount->id),
            $bankOn ? $sharedAccount->cards()->with('holder')->get() : new Collection(),
            SharedAccountCard::query()
                ->with('sharedAccount')
                ->where('holder_id', $member->id)
                ->where('shared_account_id', '!=', $sharedAccount->id)
                ->whereHas('sharedAccount', static fn(Builder $group): Builder => $group->where('has_bank_account', true))
                ->orderBy('digits')
                ->get(),
            $bankOn,
            SharedPayment::cash(),
        );

        return $options->withLastUsed($this->lastUsed->handle($member, $sharedAccount, $options));
    }
}
