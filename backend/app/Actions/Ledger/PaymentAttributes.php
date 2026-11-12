<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\PaymentMethod;

/**
 * TRA-06: the stored payment columns for a method. Only a card keeps its ending.
 */
final readonly class PaymentAttributes
{
    /**
     * @return array{payment_method: PaymentMethod, card_digits: string|null}
     */
    public static function for(PaymentMethod $method, string $cardDigits): array
    {
        return [
            'payment_method' => $method,
            'card_digits' => $method === PaymentMethod::Card && $cardDigits !== '' ? $cardDigits : null,
        ];
    }

    /**
     * Applies validated changes. Without a method key the stored payment stays. A null method means cash.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function applyTo(array $changes): array
    {
        if (! array_key_exists('payment_method', $changes)) {
            return $changes;
        }

        $method = PaymentMethod::orCash(is_string($changes['payment_method']) ? $changes['payment_method'] : '');
        $digits = is_string($changes['card_digits'] ?? null) ? $changes['card_digits'] : '';

        return [...$changes, ...self::for($method, $digits)];
    }
}
