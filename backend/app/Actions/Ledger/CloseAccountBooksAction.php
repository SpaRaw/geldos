<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Accounts\AccountType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Models\Account;
use App\Models\AccountClosing;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\DatabaseManager;
use Throwable;

final readonly class CloseAccountBooksAction
{
    public function __construct(
        private DatabaseManager $database,
        private ExceptionHandler $handler,
    ) {}

    /**
     * Closes every month not yet closed up to the previous one for each active private account (ABS-02),
     * so a missed run yields one closing per month. The rows created before a month's end boundary
     * (1st 00:00 Europe/Berlin) and the counter side of transfers join its closing. An empty book is closed
     * too. Safe to re-run. A failing account is reported and the others still close.
     *
     * @return int number of accounts that got at least one closing
     */
    public function handle(CarbonImmutable $now): int
    {
        $lastPeriod = $now->setTimezone('Europe/Berlin')->startOfMonth()->subMonthNoOverflow();
        $closed = 0;

        foreach (Account::query()->where('type', AccountType::Private)->whereNull('archived_at')->lazyById() as $account) {
            try {
                $closed += $this->closeMissingPeriods($account, $lastPeriod) > 0 ? 1 : 0;
            } catch (Throwable $exception) {
                $this->handler->report($exception);
            }
        }

        return $closed;
    }

    /**
     * @throws MoneyOverflow
     *
     * @return int number of periods closed
     */
    private function closeMissingPeriods(Account $account, CarbonImmutable $lastPeriod): int
    {
        $count = 0;

        for ($period = $this->firstOpenPeriod($account, $lastPeriod); $period <= $lastPeriod; $period = $period->addMonthNoOverflow()) {
            $boundary = $period->addMonthNoOverflow()->utc();
            $this->database->transaction(function () use ($account, $period, $boundary): void {
                $this->close($account, $period, $boundary);
            });
            ++$count;
        }

        return $count;
    }

    private function firstOpenPeriod(Account $account, CarbonImmutable $lastPeriod): CarbonImmutable
    {
        $latest = $account->closings()->max('period');

        if (is_string($latest)) {
            return CarbonImmutable::parse($latest, 'Europe/Berlin')->startOfMonth()->addMonthNoOverflow();
        }

        $earliest = $account->transactions()->whereNull('account_closing_id')->min('created_at');
        $earliestIncoming = $account->incomingTransfers()->whereNull('counter_account_closing_id')->min('created_at');
        $oldest = collect([$earliest, $earliestIncoming])->filter(static fn(mixed $value): bool => is_string($value))->min();

        if ($oldest === null) {
            return $lastPeriod;
        }

        $month = CarbonImmutable::parse($oldest, 'UTC')->setTimezone('Europe/Berlin')->startOfMonth();

        return $month < $lastPeriod ? $month : $lastPeriod;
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
