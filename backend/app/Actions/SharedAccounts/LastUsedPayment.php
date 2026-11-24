<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\AccountCardDigit;
use App\Models\SharedAccount;
use App\Models\SharedAccountCard;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * TRA-07: the payment method of my latest booking in a group, the default of the next one. A card that is no longer
 * offered, or not unique, gives cash. The card is found among the offered `$options` by its stored ending and owner, so
 * no card outside the offer leaks.
 */
final readonly class LastUsedPayment
{
    public function handle(User $user, SharedAccount $sharedAccount, PaymentOptions $options): SharedPayment
    {
        $latest = $sharedAccount->transactions()->where('created_by', $user->id)->latest('id')->first();

        if ($latest === null) {
            return SharedPayment::cash();
        }

        $method = $latest->payment_method;

        return match ($method) {
            SharedPaymentMethod::Cash => SharedPayment::cash(),
            SharedPaymentMethod::PrivateTransfer => new SharedPayment($method, SharedPayment::NO_CARD),
            SharedPaymentMethod::SharedTransfer => $options->sharedTransfer ? new SharedPayment($method, SharedPayment::NO_CARD) : SharedPayment::cash(),
            SharedPaymentMethod::PrivateCard => $this->only($method, $options->privateCards->filter(
                static fn(AccountCardDigit $card): bool => $card->digits === $latest->card_digits && $card->account->user_id === $latest->paid_by,
            )),
            SharedPaymentMethod::GroupCard => $this->only($method, $options->groupCards->filter(
                static fn(SharedAccountCard $card): bool => $card->digits === $latest->card_digits && $card->holder_id === $latest->card_holder_id,
            )),
            SharedPaymentMethod::ForeignGroupCard => $this->only($method, $options->foreignGroupCards->filter(
                static fn(SharedAccountCard $card): bool => $card->digits === $latest->card_digits && $card->holder_id === $latest->paid_by && $card->sharedAccount->name === $latest->card_group_name,
            )),
        };
    }

    /**
     * @template TCard of AccountCardDigit|SharedAccountCard
     *
     * @param Collection<int, TCard> $matches
     */
    private function only(SharedPaymentMethod $method, Collection $matches): SharedPayment
    {
        // Two cards may share an ending: the stored booking does not say which, so no default.
        return $matches->count() === 1 ? new SharedPayment($method, $matches->sole()->id) : SharedPayment::cash();
    }
}
