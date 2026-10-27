<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\User;

/**
 * VER-05: the private account that mirrors a member's shared money.
 */
final readonly class TargetAccountResolver
{
    public function handle(User $member, SharedAccount $sharedAccount): Account
    {
        $target = $member->accounts()
            ->whereIn('id', $sharedAccount->members()->whereKey($member->id)->select('shared_account_members.target_account_id'))
            ->whereNull('archived_at')
            ->first();

        return $target ?? $member->accounts()->where('is_main', true)->firstOrFail();
    }
}
