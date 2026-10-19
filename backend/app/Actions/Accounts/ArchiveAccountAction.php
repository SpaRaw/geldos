<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Domain\Accounts\Exceptions\MainAccountCannotBeArchived;
use App\Models\Account;
use Carbon\CarbonImmutable;

final readonly class ArchiveAccountAction
{
    /**
     * Archiving an archived account keeps the original archive date.
     *
     * @throws MainAccountCannotBeArchived
     */
    public function handle(Account $account): Account
    {
        if ($account->is_main) {
            throw MainAccountCannotBeArchived::create();
        }

        if ($account->archived_at === null) {
            $account->archived_at = CarbonImmutable::now();
            $account->save();
        }

        return $account;
    }
}
