<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\Split;
use App\Models\RecurringTransaction;
use App\Models\SharedTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class CreateRecurringSharedTransactionAction
{
    public function __construct(
        private PersistSharedTransaction $persist,
        private ResolvePaymentCard $resolveCard,
    ) {}

    /**
     * Books one occurrence of a shared recurring rule as the rule's creator. The unique index on
     * (recurring_transaction_id, booked_on) stops a duplicate.
     *
     * @throws BookClosed
     * @throws CardUnavailable
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     * @throws UniqueConstraintViolationException when the occurrence is already booked
     */
    public function handle(RecurringTransaction $rule, Split $split, CarbonImmutable $bookedOn): SharedTransaction
    {
        $sharedAccount = $rule->sharedAccount ?? $rule->sharedAccount()->firstOrFail();
        $draft = $sharedAccount->transactions()->make([
            'type' => $rule->type,
            'amount_cents' => $rule->amount_cents,
            'booked_on' => $bookedOn,
            'description' => $rule->description,
            'category_id' => $rule->category_id,
            'paid_by' => $rule->paid_by,
            'split_mode' => $split->mode,
        ]);
        $draft->recurring_transaction_id = $rule->id;

        $creator = $rule->user ?? $rule->user()->firstOrFail();
        $draft->payment_method = $rule->sharedPaymentMethod();
        $draft->paid_by = $draft->payment_method->paidByShared() ? null : $rule->paid_by;
        $card = ResolvedCard::none();

        if ($draft->payment_method === SharedPaymentMethod::PrivateCard) {
            $cardAccount = $rule->cardAccount;

            if ($cardAccount !== null && $cardAccount->archived_at === null && $cardAccount->user_id === $rule->paid_by) {
                $card = new ResolvedCard(true, $rule->card_digits ?? '', $rule->paid_by ?? ResolvedCard::NONE, ResolvedCard::NONE, [$cardAccount], []);
            } else {
                $draft->payment_method = SharedPaymentMethod::Cash;
            }
        } elseif ($draft->payment_method->usesCard()) {
            $card = $this->resolveCard->handle($creator, $sharedAccount, new SharedPayment($draft->payment_method, $rule->group_card_id ?? SharedPayment::NO_CARD));
        }

        $draft->setRelation('category', $rule->category);
        $draft->setRelation('payer', $rule->payer);

        return $this->persist->handle($draft, $creator, $sharedAccount, $split, $card);
    }
}
