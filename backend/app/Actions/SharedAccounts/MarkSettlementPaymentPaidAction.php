<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyPaid;
use App\Models\SettlementPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class MarkSettlementPaymentPaidAction
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * GEM-06: the payer says the money is sent. Balances stay as they are until the recipient confirms.
     * The row is locked so a double tap cannot overwrite `paid_at`.
     *
     * @throws SettlementPaymentAlreadyPaid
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

            if ($payment->paid_at !== null) {
                throw SettlementPaymentAlreadyPaid::create();
            }

            $payment->paid_at = CarbonImmutable::now();
            $payment->save();

            return $payment;
        });
    }
}
