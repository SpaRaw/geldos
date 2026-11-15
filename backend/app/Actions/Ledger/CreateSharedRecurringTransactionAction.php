<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Actions\SharedAccounts\MemberCards;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitCalculator;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class CreateSharedRecurringTransactionAction
{
    public function __construct(
        private SplitCalculator $splitCalculator,
        private MemberCards $memberCards,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     * The split is checked now so a rule that could never book is refused up front.
     *
     * TRA-07: a private card makes its owner the payer; `$paidBy` is then ignored. The rule keeps the card's account for the generator.
     *
     * @throws CardUnavailable
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handle(
        User $creator,
        SharedAccount $sharedAccount,
        int $paidBy,
        TransactionType $type,
        Money $amount,
        string $description,
        int $categoryId,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        Split $split,
        SharedPayment $payment,
    ): RecurringTransaction {
        $this->splitCalculator->calculate($amount->cents(), $split->mode, $split->participants);

        $attributes = [
            ...$this->attributes($sharedAccount, $type, $amount, $description, $categoryId, $interval, $startOn, $endOn, $split),
            'paid_by' => $paidBy,
            'payment_method' => $payment->method->value,
        ];

        if ($payment->usesCard()) {
            $card = $this->memberCards->find($sharedAccount->id, $payment->cardId);
            $attributes['paid_by'] = $card->account->user_id;
            $attributes['card_digits'] = $card->digits;
            $attributes['card_account_id'] = $card->account_id;
        }

        return $creator->recurringTransactions()->create($attributes)->load('category');
    }

    /**
     * @return array<model-property<RecurringTransaction>, mixed>
     */
    private function attributes(
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        string $description,
        int $categoryId,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        Split $split,
    ): array {
        return [
            'shared_account_id' => $sharedAccount->id,
            ...RecurringTransaction::splitAttributes($split),
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
            'interval' => $interval,
            'start_on' => $startOn,
            'end_on' => $endOn === '' ? null : CarbonImmutable::parse($endOn),
        ];
    }
}
