<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ledger\CloseAccountBooksAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Month-end close of all active private accounts. The month is judged in Europe/Berlin.
 */
#[AsCommand(name: 'ledger:close-accounts', description: 'Close the books of all active private accounts for the past month')]
final class CloseAccounts extends Command
{
    /**
     * @throws MoneyOverflow
     */
    public function handle(CloseAccountBooksAction $closeBooks): int
    {
        $closed = $closeBooks->handle(CarbonImmutable::now('Europe/Berlin'));

        $this->info(sprintf('Closed %d account(s).', $closed));

        return self::SUCCESS;
    }
}
