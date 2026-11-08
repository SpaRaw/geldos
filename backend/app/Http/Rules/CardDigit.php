<?php

declare(strict_types=1);

namespace App\Http\Rules;

use App\Domain\Accounts\AccountLimits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

use function is_string;
use function preg_match;

/**
 * The value is a string of exactly four ASCII digits (KON-08). Shared by every request that takes card endings.
 */
final readonly class CardDigit implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/\A\d{' . AccountLimits::CARD_DIGITS_LENGTH . '}\z/', $value) !== 1) {
            $fail('accounts.invalid_card_digits')->translate();
        }
    }
}
