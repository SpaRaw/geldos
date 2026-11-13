<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Models\RecurringTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class CreateRecurringTransactionAction
{
    public function handle(
        User $user,
        int $accountId,
        TransactionType $type,
        Money $amount,
        string $description,
        int $categoryId,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        PaymentMethod $paymentMethod = PaymentMethod::Cash,
        string $cardDigits = '',
    ): RecurringTransaction {
        $rule = $user->recurringTransactions()->create([
            'account_id' => $accountId,
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
            'interval' => $interval,
            'start_on' => $startOn,
            'end_on' => $endOn === '' ? null : CarbonImmutable::parse($endOn),
            ...PaymentAttributes::for($paymentMethod, $cardDigits),
        ]);

        return $rule->load('category');
    }
}
