<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\User;
use App\Notifications\SharedAccountInvite;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Date;

final readonly class InviteSharedAccountMemberAction
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * @param User $invitee a friend of the inviter who is not yet a member, already validated
     */
    public function handle(SharedAccount $sharedAccount, User $inviter, User $invitee): SharedAccount
    {
        $this->database->transaction(static function () use ($sharedAccount, $invitee): void {
            $sharedAccount->members()->attach($invitee->id, ['joined_at' => Date::now()]);
        });

        $this->database->connection()->afterCommit(
            static fn() => $invitee->notify(
                new SharedAccountInvite($sharedAccount->id, $sharedAccount->name, $inviter->username),
            ),
        );

        return $sharedAccount->load(['members', 'cards.holder']);
    }
}
