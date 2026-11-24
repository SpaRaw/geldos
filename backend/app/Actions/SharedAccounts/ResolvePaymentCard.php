<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\SharedAccount;
use App\Models\SharedAccountCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * TRA-07, KON-09: turns a payment with a card into payer, mirror account and holder. Unknown, foreign and unusable cards
 * are told apart nowhere, so the answer is no oracle.
 */
final readonly class ResolvePaymentCard
{
    public function __construct(private MemberCards $memberCards) {}

    /**
     * @throws CardUnavailable
     */
    public function handle(User $actor, SharedAccount $sharedAccount, SharedPayment $payment): ResolvedCard
    {
        return match ($payment->method) {
            SharedPaymentMethod::PrivateCard => $this->privateCard($sharedAccount, $payment->cardId),
            SharedPaymentMethod::GroupCard => $this->groupCard($sharedAccount, $payment->cardId),
            SharedPaymentMethod::ForeignGroupCard => $this->foreignGroupCard($actor, $sharedAccount, $payment->cardId),
            SharedPaymentMethod::Cash, SharedPaymentMethod::PrivateTransfer, SharedPaymentMethod::SharedTransfer => throw CardUnavailable::create(),
        };
    }

    /**
     * @throws CardUnavailable
     */
    private function privateCard(SharedAccount $sharedAccount, int $cardId): ResolvedCard
    {
        $card = $this->memberCards->find($sharedAccount->id, $cardId);

        return new ResolvedCard(true, $card->digits, $card->account->user_id, ResolvedCard::NONE, [$card->account], []);
    }

    /**
     * @throws CardUnavailable
     */
    private function groupCard(SharedAccount $sharedAccount, int $cardId): ResolvedCard
    {
        $card = SharedAccountCard::query()->where('shared_account_id', $sharedAccount->id)->whereKey($cardId)->first() ?? throw CardUnavailable::create();

        return new ResolvedCard(true, $card->digits, ResolvedCard::NONE, $card->holder_id, [], []);
    }

    /**
     * Only a card the actor holds in another group with a bank account switched on.
     *
     * @throws CardUnavailable
     */
    private function foreignGroupCard(User $actor, SharedAccount $sharedAccount, int $cardId): ResolvedCard
    {
        $card = SharedAccountCard::query()
            ->with('sharedAccount')
            ->where('holder_id', $actor->id)
            ->where('shared_account_id', '!=', $sharedAccount->id)
            ->whereHas('sharedAccount', static fn(Builder $group): Builder => $group->where('has_bank_account', true))
            ->whereKey($cardId)
            ->first() ?? throw CardUnavailable::create();

        return new ResolvedCard(true, $card->digits, $actor->id, $actor->id, [], [$card->sharedAccount]);
    }
}
