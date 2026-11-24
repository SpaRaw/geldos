<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\Account;
use App\Models\SharedAccount;

/**
 * What a chosen card decides for a booking (TRA-07). `payerId` is `NONE` when the shared account pays or no card is
 * chosen, `mirrorAccounts` holds the card's private account or nothing (then no mirror is moved), `cardGroups` holds the
 * group of a card of another group or nothing.
 */
final readonly class ResolvedCard
{
    public const int NONE = 0;

    /**
     * @param list<Account> $mirrorAccounts
     * @param list<SharedAccount> $cardGroups
     */
    public function __construct(
        public bool $chosen,
        public string $digits,
        public int $payerId,
        public int $holderId,
        public array $mirrorAccounts,
        public array $cardGroups,
    ) {}

    public static function none(): self
    {
        return new self(false, '', self::NONE, self::NONE, [], []);
    }
}
