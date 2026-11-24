<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\Ledger\PaymentMethod;

/**
 * How a shared booking was paid (TRA-07). Cash and private transfer leave the payer free; a private card or a card of
 * another group fixes the payer to the card's owner. The shared account pays itself with a transfer or a group card
 * (GEM-25): there is no payer and no mirror.
 */
enum SharedPaymentMethod: string
{
    case Cash = 'cash';
    case PrivateTransfer = 'private_transfer';
    case PrivateCard = 'private_card';
    case SharedTransfer = 'shared_transfer';
    case GroupCard = 'group_card';
    case ForeignGroupCard = 'foreign_group_card';

    /**
     * The method of the payer's mirror booking (VER-05); only meaningful while {@see self::mirrors()}.
     */
    public function mirrorMethod(): PaymentMethod
    {
        return match ($this) {
            self::Cash => PaymentMethod::Cash,
            self::PrivateTransfer, self::SharedTransfer => PaymentMethod::Transfer,
            self::PrivateCard, self::GroupCard, self::ForeignGroupCard => PaymentMethod::Card,
        };
    }

    /**
     * No mirror when the shared account pays or the card belongs to another group (GEM-25, TRA-07).
     */
    public function mirrors(): bool
    {
        return ! $this->paidByShared() && $this !== self::ForeignGroupCard;
    }

    /**
     * Only a cash booking may have an open payer (GEM-10).
     */
    public function allowsOpenPayer(): bool
    {
        return $this === self::Cash;
    }

    public function fixesPayer(): bool
    {
        return $this === self::PrivateCard || $this === self::ForeignGroupCard;
    }

    /**
     * GEM-25: the shared account pays, so the booking has no payer and is no open entry.
     */
    public function paidByShared(): bool
    {
        return $this === self::SharedTransfer || $this === self::GroupCard;
    }

    public function usesCard(): bool
    {
        return $this->fixesPayer() || $this === self::GroupCard;
    }

    /**
     * @return list<string>
     */
    public static function paidBySharedValues(): array
    {
        return [self::SharedTransfer->value, self::GroupCard->value];
    }
}
