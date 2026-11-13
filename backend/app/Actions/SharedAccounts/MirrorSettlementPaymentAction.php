<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\TransactionType;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * VER-02, VER-03: a confirmed settlement payment is money that really moved. The payer's target account shows an
 * expense, the recipient's target account an income marked as refund. Both rows link the payment, carry no category
 * and are read-only. Statistics skip them, because the own share was counted when the shared expense was booked (VER-04).
 */
final readonly class MirrorSettlementPaymentAction
{
    private const string TIMEZONE = 'Europe/Berlin';

    public function __construct(private TargetAccountResolver $targetAccount) {}

    /**
     * Books both rows on the day of `$confirmedAt` in Europe/Berlin. The payment needs `payer`, `recipient` and
     * `settlement.sharedAccount` loaded. Call it once per payment, inside the transaction that confirms it.
     */
    public function handle(SettlementPayment $payment, CarbonImmutable $confirmedAt): void
    {
        $sharedAccount = $payment->settlement->sharedAccount;
        $bookedOn = $confirmedAt->setTimezone(self::TIMEZONE)->startOfDay();

        $this->book($payment, $payment->payer, $sharedAccount, TransactionType::Expense, $bookedOn);
        $this->book($payment, $payment->recipient, $sharedAccount, TransactionType::Income, $bookedOn);
    }

    private function book(
        SettlementPayment $payment,
        User $owner,
        SharedAccount $sharedAccount,
        TransactionType $type,
        CarbonImmutable $bookedOn,
    ): void {
        $transaction = new Transaction([
            'type' => $type,
            'amount_cents' => $payment->amount_cents,
            'booked_on' => $bookedOn,
            'payment_method' => PaymentMethod::Cash,
            'description' => trans()->string('shared_accounts.settlement_description', ['name' => $sharedAccount->name], $owner->preferredLocale()),
        ]);
        $transaction->user()->associate($owner);
        $transaction->account()->associate($this->targetAccount->handle($owner, $sharedAccount));
        $transaction->settlement_payment_id = $payment->id;
        $transaction->is_refund = $type === TransactionType::Income;
        $transaction->save();
    }
}
