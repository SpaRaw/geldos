<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * The payment method of a shared booking or rule. `cardId` is the id of the card: an `account_card_digits` row for a private
 * card, a `shared_account_cards` row for a group card; every other method has none (`NO_CARD`).
 */
final readonly class SharedPayment
{
    public const int NO_CARD = 0;

    public function __construct(
        public SharedPaymentMethod $method,
        public int $cardId,
    ) {}

    public static function cash(): self
    {
        return new self(SharedPaymentMethod::Cash, self::NO_CARD);
    }

    public function usesCard(): bool
    {
        return $this->method->usesCard();
    }
}
