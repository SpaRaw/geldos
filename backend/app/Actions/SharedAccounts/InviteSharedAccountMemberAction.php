<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use Illuminate\Support\Facades\Date;

final readonly class InviteSharedAccountMemberAction
{
    /**
     * @param int $userId a friend of the inviter who is not yet a member, already validated
     */
    public function handle(SharedAccount $sharedAccount, int $userId): SharedAccount
    {
        $sharedAccount->members()->attach($userId, ['joined_at' => Date::now()]);

        return $sharedAccount->load('members');
    }
}
