<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\SharedPayment;
use App\Models\AccountCardDigit;
use App\Models\SharedAccountCard;
use Illuminate\Database\Eloquent\Collection;

/**
 * The cards and switches a member picks the payment method from (TRA-07).
 */
final readonly class PaymentOptions
{
    /**
     * @param Collection<int, AccountCardDigit> $privateCards
     * @param Collection<int, SharedAccountCard> $groupCards of this group, empty while the bank account is off
     * @param Collection<int, SharedAccountCard> $foreignGroupCards the member's own cards of other groups with a bank account
     */
    public function __construct(
        public Collection $privateCards,
        public Collection $groupCards,
        public Collection $foreignGroupCards,
        public bool $sharedTransfer,
        public SharedPayment $lastUsed,
    ) {}

    public function withLastUsed(SharedPayment $lastUsed): self
    {
        return new self($this->privateCards, $this->groupCards, $this->foreignGroupCards, $this->sharedTransfer, $lastUsed);
    }
}
