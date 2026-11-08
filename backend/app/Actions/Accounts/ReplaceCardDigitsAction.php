<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Account;
use Illuminate\Database\ConnectionInterface;

final readonly class ReplaceCardDigitsAction
{
    public function __construct(private ConnectionInterface $database) {}

    /**
     * Replaces the whole list. The account row is locked so two parallel replacements cannot collide on the unique index.
     *
     * @param list<string> $digits
     */
    public function handle(Account $account, array $digits): Account
    {
        $this->database->transaction(static function () use ($account, $digits): void {
            Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            $account->cardDigits()->delete();
            $account->cardDigits()->createMany(array_map(static fn(string $d): array => ['digits' => $d], $digits));
        });

        return $account->unsetRelation('cardDigits');
    }
}
