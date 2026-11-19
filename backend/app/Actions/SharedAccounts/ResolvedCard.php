<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\Account;
use App\Models\SharedAccount;

/**
 * What a chosen card decides for a booking (TRA-07). `payerId` is null when the shared account pays, `mirrorAccount`
 * is null when no private mirror is booked, `cardGroup` is set for a card of another group.
 */
final readonly class ResolvedCard
{
    public function __construct(
        public string $digits,
        public ?int $payerId,
        public ?Account $mirrorAccount,
        public ?int $holderId,
        public ?SharedAccount $cardGroup,
    ) {}
}
