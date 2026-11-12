<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Accounts\AccountType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Models\Account;
use App\Models\AccountClosing;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;

final readonly class CloseAccountBooksAction
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Closes the previous month of every active private account (ABS-02): the rows created before the
     * 1st 00:00 Europe/Berlin of `$now` (and the counter side of transfers) join the closing. An empty
     * book is closed too. Safe to re-run: an account with a closing for that month is skipped.
     *
     *
     * @throws MoneyOverflow
     *
     * @return int number of accounts closed
     */
    public function handle(CarbonImmutable $now): int
    {
        $berlinBoundary = $now->setTimezone('Europe/Berlin')->startOfMonth();
        $period = $berlinBoundary->subMonthNoOverflow();
        $boundary = $berlinBoundary->utc();
        $closed = 0;

        $accounts = Account::query()
            ->where('type', AccountType::Private)
            ->whereNull('archived_at')
            ->whereDoesntHave(
                'closings',
                static fn(Builder $closings) => $closings->where('period', $period->toDateString()),
            )
            ->lazyById();

        foreach ($accounts as $account) {
            $this->database->transaction(function () use ($account, $period, $boundary): void {
                $this->close($account, $period, $boundary);
            });
            ++$closed;
        }

        return $closed;
    }

    /**
     * @throws MoneyOverflow
     */
    private function close(Account $account, CarbonImmutable $period, CarbonImmutable $boundary): void
    {
        $closing = new AccountClosing();
        $closing->account_id = $account->id;
        $closing->period = $period->toDateString();
        $closing->balance_cents = $account->balance()->cents();
        $closing->save();

        $account->transactions()
            ->whereNull('account_closing_id')
            ->where('created_at', '<', $boundary)
            ->update(['account_closing_id' => $closing->id]);
        $account->incomingTransfers()
            ->whereNull('counter_account_closing_id')
            ->where('created_at', '<', $boundary)
            ->update(['counter_account_closing_id' => $closing->id]);
    }
}
