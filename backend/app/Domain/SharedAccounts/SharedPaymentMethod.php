<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\Ledger\PaymentMethod;

/**
 * How a shared booking was paid (TRA-07). Cash and private transfer leave the payer free; a private card fixes the
 * payer to the card's owner. #330 adds the group cards.
 */
enum SharedPaymentMethod: string
{
    case Cash = 'cash';
    case PrivateTransfer = 'private_transfer';
    case PrivateCard = 'private_card';

    /**
     * The method of the payer's mirror booking (VER-05).
     */
    public function mirrorMethod(): PaymentMethod
    {
        return match ($this) {
            self::Cash => PaymentMethod::Cash,
            self::PrivateTransfer => PaymentMethod::Transfer,
            self::PrivateCard => PaymentMethod::Card,
        };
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
        return $this === self::PrivateCard;
    }
}
