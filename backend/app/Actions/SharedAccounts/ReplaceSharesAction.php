<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitCalculator;
use App\Models\SharedTransaction;

final readonly class ReplaceSharesAction
{
    public function __construct(private SplitCalculator $splitCalculator) {}

    /**
     * Run inside a database transaction: the old shares are gone before an invalid split is noticed.
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handle(SharedTransaction $sharedTransaction, Split $split): void
    {
        $shareCents = $this->splitCalculator->calculate($sharedTransaction->amount_cents, $split->mode, $split->participants);
        $inputValues = $split->inputValues();

        $sharedTransaction->shares()->delete();

        $rows = [];

        foreach ($shareCents as $userId => $cents) {
            $rows[] = ['user_id' => $userId, 'share_cents' => $cents, 'input_value' => $inputValues[$userId] ?? null];
        }

        $sharedTransaction->shares()->createMany($rows);
    }
}
