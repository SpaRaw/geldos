<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SplitCalculator;
use App\Models\RecurringTransaction;

final readonly class UpdateRecurringTransactionAction
{
    public function __construct(private SplitCalculator $splitCalculator) {}

    /**
     * Changes the rule only. Transactions it already generated stay as they are, so only future occurrences differ.
     * A shared rule must keep a split that adds up to its amount. Naming a payer moves a pot rule off the pot (GEM-17).
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handle(RecurringTransaction $rule, array $changes): RecurringTransaction
    {
        $rule->fill(PaymentAttributes::applyTo($changes));

        if (array_key_exists('paid_by', $changes)) {
            $rule->paid_from_pot = false;
        }

        if ($rule->isShared()) {
            $split = $rule->split();
            $this->splitCalculator->calculate($rule->amount_cents, $split->mode, $split->participants);
        }

        $rule->save();

        return $rule->load('category');
    }
}
