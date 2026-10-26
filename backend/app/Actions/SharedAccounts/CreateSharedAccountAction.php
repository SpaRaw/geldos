<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Date;

final readonly class CreateSharedAccountAction
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * @param list<int> $memberIds friends of the creator, already validated
     */
    public function handle(User $creator, string $name, array $memberIds): SharedAccount
    {
        return $this->database->transaction(static function () use ($creator, $name, $memberIds): SharedAccount {
            $sharedAccount = SharedAccount::query()->create(['name' => $name]);
            $joinedAt = Date::now();

            $memberships = [];

            foreach ([$creator->id, ...$memberIds] as $userId) {
                $memberships[$userId] = ['joined_at' => $joinedAt];
            }

            $sharedAccount->members()->attach($memberships);

            return $sharedAccount->load('members');
        });
    }
}
