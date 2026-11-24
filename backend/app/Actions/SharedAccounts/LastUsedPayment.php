<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\AccountCardDigit;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * TRA-07: the payment method of my latest booking in a group, the default of the next one. A card that is no longer
 * offered gives cash. The card is found among `$cards` by owner and ending, so no card outside the group leaks.
 */
final readonly class LastUsedPayment
{
    /**
     * @param Collection<int, AccountCardDigit> $cards the member cards of the group, `account` loaded
     */
    public function handle(User $user, SharedAccount $sharedAccount, Collection $cards): SharedPayment
    {
        $latest = $sharedAccount->transactions()->where('created_by', $user->id)->latest('id')->first();

        if ($latest === null || $latest->payment_method === SharedPaymentMethod::Cash) {
            return SharedPayment::cash();
        }

        if (! $latest->payment_method->fixesPayer()) {
            return new SharedPayment($latest->payment_method, SharedPayment::NO_CARD);
        }

        $card = $cards->first(static fn(AccountCardDigit $card): bool => $card->digits === $latest->card_digits && $card->account->user_id === $latest->paid_by);

        return $card === null ? SharedPayment::cash() : new SharedPayment($latest->payment_method, $card->id);
    }
}
