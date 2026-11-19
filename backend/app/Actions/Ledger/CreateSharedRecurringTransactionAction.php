<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Actions\SharedAccounts\EnsurePotIsActive;
use App\Actions\SharedAccounts\LockSharedAccount;
use App\Actions\SharedAccounts\ResolvedCard;
use App\Actions\SharedAccounts\ResolvePaymentCard;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitCalculator;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class CreateSharedRecurringTransactionAction
{
    public function __construct(
        private SplitCalculator $splitCalculator,
        private ResolvePaymentCard $resolveCard,
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $bankIsOn,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     * The split is checked now so a rule that could never book is refused up front.
     *
     * TRA-07: a private card makes its owner the payer; `$paidBy` is then ignored. The rule keeps the card's account for the generator.
     * A card of another group makes the creator the payer. A rule the shared account pays has no payer and needs the bank
     * account switched on (GEM-25, GEM-32); a group card is kept as `group_card_id`.
     *
     * @throws CardUnavailable
     * @throws PotNotActive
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
            'paid_by' => $payment->method->paidByShared() ? null : $paidBy,
            'payment_method' => $payment->method->value,
        ];

        if ($payment->usesCard()) {
            $card = $this->resolveCard->handle($creator, $sharedAccount, $payment);
            $attributes['paid_by'] = $card->payerId === ResolvedCard::NONE ? null : $card->payerId;
            $attributes['card_digits'] = $card->digits;
            $attributes['card_account_id'] = $card->mirrorAccounts[0]->id ?? null;
            $attributes['group_card_id'] = $payment->method === SharedPaymentMethod::PrivateCard ? null : $payment->cardId;
        }

        if (! $payment->method->paidByShared()) {
            return $creator->recurringTransactions()->create($attributes)->load('category');
        }

        return $this->database->transaction(function () use ($creator, $sharedAccount, $attributes): RecurringTransaction {
            $this->lock->handle($sharedAccount->id);
            $this->bankIsOn->handle($sharedAccount->id);

            return $creator->recurringTransactions()->create($attributes)->load('category');
        });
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
