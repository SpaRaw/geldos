<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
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
        private MemberCards $memberCards,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     *
     * TRA-07: a private card makes its owner the payer and mirrors to the card's account; `$paidBy` is then ignored.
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
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
        SharedPayment $payment,
    ): SharedTransaction {
        $draft = $this->persist->draft($sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split);
        $draft->paid_by = $paidBy;
        $draft->payment_method = $payment->method;

        if (! $payment->usesCard()) {
            return $this->persist->handle($draft, $creator, $sharedAccount, $split);
        }

        $card = $this->memberCards->find($sharedAccount->id, $payment->cardId);
        $draft->paid_by = $card->account->user_id;
        $draft->card_digits = $card->digits;

        return $this->persist->handle($draft, $creator, $sharedAccount, $split, [$card->account]);
    }
}
