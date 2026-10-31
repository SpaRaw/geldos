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
    public function __construct(private DatabaseManager $database) {}

    /**
     * GEM-06, Requirements §8 assumption 5: the recipient confirms the receipt. From now on the payment
     * counts in the balances (see ComputeSharedAccountBalancesAction). The row is locked so a double tap
     * cannot overwrite `confirmed_at`.
     *
     * @throws SettlementPaymentNotPaid
     * @throws SettlementPaymentAlreadyConfirmed
     *
     * @return SettlementPayment with `recipient` loaded
     */
    public function handle(SettlementPayment $settlementPayment): SettlementPayment
    {
        return $this->database->transaction(static function () use ($settlementPayment): SettlementPayment {
            $payment = SettlementPayment::query()
                ->with('recipient')
                ->whereKey($settlementPayment->id)
                ->lockForUpdate()
                ->sole();

            if ($payment->confirmed_at !== null) {
                throw SettlementPaymentAlreadyConfirmed::create();
            }

            if ($payment->paid_at === null) {
                throw SettlementPaymentNotPaid::create();
            }

            $payment->confirmed_at = CarbonImmutable::now();
            $payment->save();

            return $payment;
        });
    }
}
