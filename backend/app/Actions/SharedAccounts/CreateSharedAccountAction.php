<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\User;
use App\Notifications\SharedAccountInvite;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Date;

final readonly class CreateSharedAccountAction
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * @param list<int> $memberIds friends of the creator, already validated
     */
    public function handle(User $creator, string $name, bool $hasBankAccount, array $memberIds): SharedAccount
    {
        $sharedAccount = $this->database->transaction(static function () use ($creator, $name, $hasBankAccount, $memberIds): SharedAccount {
            $sharedAccount = SharedAccount::query()->create(['name' => $name, 'has_bank_account' => $hasBankAccount]);
            $joinedAt = Date::now();

            $memberships = [];

            foreach ([$creator->id, ...$memberIds] as $userId) {
                $memberships[$userId] = ['joined_at' => $joinedAt];
            }

            $sharedAccount->members()->attach($memberships);

            return $sharedAccount->load(['members', 'cards.holder']);
        });

        foreach ($sharedAccount->members as $member) {
            if ($member->id !== $creator->id) {
                $member->notify(new SharedAccountInvite($sharedAccount->id, $sharedAccount->name, $creator->username));
            }
        }

        return $sharedAccount;
    }
}
