<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\SharedAccounts\AutoSettleSharedAccountsAction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Month-end settlement of all shared accounts in automatic mode. The month is judged in Europe/Berlin.
 */
#[AsCommand(name: 'shared:auto-settle', description: 'Settle shared accounts in automatic mode and notify their members')]
final class AutoSettleSharedAccounts extends Command
{
    public function handle(AutoSettleSharedAccountsAction $autoSettle): int
    {
        $settled = $autoSettle->handle(CarbonImmutable::now('Europe/Berlin'));

        $this->info(sprintf('Settled %d shared account(s).', $settled));

        return self::SUCCESS;
    }
}
