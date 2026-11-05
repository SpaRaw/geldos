<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyConfirmed;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentNotPaid;
use App\Models\SettlementPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class ConfirmSettlementPaymentAction
{
    public function __construct(
        private DatabaseManager $database,
        private MirrorSettlementPaymentAction $mirror,
    ) {}

    /**
     * GEM-06, Requirements §8 assumption 5: the recipient confirms the receipt. From now on the payment
     * counts in the balances (see ComputeSharedAccountBalancesAction) and shows in both private accounts
     * (VER-02). The row is locked so a double tap cannot overwrite `confirmed_at` or book the payment twice.
     *
     * @throws SettlementPaymentNotPaid
     * @throws SettlementPaymentAlreadyConfirmed
     *
     * @return SettlementPayment with `recipient` loaded
     */
    public function handle(SettlementPayment $settlementPayment): SettlementPayment
    {
        return $this->database->transaction(function () use ($settlementPayment): SettlementPayment {
            $payment = SettlementPayment::query()
                ->with(['payer', 'recipient', 'settlement.sharedAccount'])
                ->whereKey($settlementPayment->id)
                ->lockForUpdate()
                ->sole();

            if ($payment->confirmed_at !== null) {
                throw SettlementPaymentAlreadyConfirmed::create();
            }

            if ($payment->paid_at === null) {
                throw SettlementPaymentNotPaid::create();
            }

            $confirmedAt = CarbonImmutable::now();
            $payment->confirmed_at = $confirmedAt;
            $payment->save();

            $this->mirror->handle($payment, $confirmedAt);

            return $payment;
        });
    }
}
