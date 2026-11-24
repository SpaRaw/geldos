<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\Split;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class CreateSharedTransactionAction
{
    public function __construct(
        private PersistSharedTransaction $persist,
        private ResolvePaymentCard $resolveCard,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     *
     * TRA-07: a private card makes its owner the payer and mirrors to the card's account; `$paidBy` is then ignored. A card
     * of another group makes the holder the payer, without a mirror, and books the expense in that group. The shared account
     * pays with a transfer or a group card (GEM-25): no payer, no mirror.
     *
     * @throws BookClosed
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
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
        SharedPayment $payment,
    ): SharedTransaction {
        $draft = $this->persist->draft($sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split);
        $draft->paid_by = $payment->method->paidByShared() ? null : $paidBy;
        $draft->payment_method = $payment->method;

        return $this->persist->handle($draft, $creator, $sharedAccount, $split, $payment->usesCard() ? $this->resolveCard->handle($creator, $sharedAccount, $payment) : ResolvedCard::none());
    }
}
