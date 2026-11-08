<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ledger\GeneratePotMovementsAction;
use App\Actions\Ledger\GenerateRecurringTransactionsAction;
use App\Actions\Ledger\GenerateSharedRecurringTransactionsAction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Books every recurring transaction occurrence that is due up to today (Europe/Berlin).
 */
#[AsCommand(name: 'ledger:generate-recurring', description: 'Book due occurrences of recurring transactions')]
final class GenerateRecurringTransactions extends Command
{
    public function handle(GenerateRecurringTransactionsAction $generate, GenerateSharedRecurringTransactionsAction $generateShared, GeneratePotMovementsAction $generatePotMovements): int
    {
        $today = CarbonImmutable::now('Europe/Berlin')->startOfDay();

        $booked = $generate->handle($today) + $generateShared->handle($today) + $generatePotMovements->handle($today);

        $this->info(sprintf('Booked %d recurring transaction(s).', $booked));

        return self::SUCCESS;
    }
}
