<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use App\Models\SharedAccountCard;
use Illuminate\Database\DatabaseManager;

use function array_column;
use function in_array;

final readonly class ReplaceSharedAccountCardsAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $bankAccountIsOn,
    ) {}

    /**
     * GEM-24: replaces the whole set. A card whose digits stay keeps its row id and gets the new holder; missing digits
     * are deleted, new ones are created. The caller has validated that every holder is a member.
     *
     * @param list<array{digits: string, holder_id: int}> $cards
     *
     * @throws PotNotActive
     */
    public function handle(SharedAccount $sharedAccount, array $cards): SharedAccount
    {
        $this->database->transaction(function () use ($sharedAccount, $cards): void {
            $this->lock->handle($sharedAccount->id);
            $this->bankAccountIsOn->handle($sharedAccount->id);

            $kept = array_column($cards, 'digits');
            $existing = [];

            foreach ($sharedAccount->cards()->get() as $card) {
                if (in_array($card->digits, $kept, true)) {
                    $existing[$card->digits] = $card;
                } else {
                    $card->delete();
                }
            }

            foreach ($cards as $wanted) {
                $card = $existing[$wanted['digits']] ?? new SharedAccountCard(['digits' => $wanted['digits']]);
                $card->shared_account_id = $sharedAccount->id;
                $card->holder_id = $wanted['holder_id'];
                $card->save();
            }
        });

        return $sharedAccount->unsetRelation('cards')->load(['members', 'cards.holder']);
    }
}
