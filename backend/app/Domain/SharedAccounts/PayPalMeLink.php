<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * PayPal.me link that pre-fills the amount (GEM-07). Amount: dot decimal, two places, e.g. `12.30EUR`.
 */
final readonly class PayPalMeLink
{
    public static function url(string $paypalMeName, int $cents): string
    {
        $amount = sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);

        return "https://paypal.me/{$paypalMeName}/{$amount}EUR";
    }
}
