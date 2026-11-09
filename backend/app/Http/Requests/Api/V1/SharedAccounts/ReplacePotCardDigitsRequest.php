<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\Accounts\AccountLimits;
use App\Http\Rules\CardDigit;
use Illuminate\Foundation\Http\FormRequest;

use function array_filter;
use function array_values;
use function is_string;

final class ReplacePotCardDigitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same format as the digits of a private account (KON-08).
     *
     * @return array<string, list<CardDigit|string>>
     */
    public function rules(): array
    {
        return [
            'card_digits' => ['bail', 'present', 'array', 'list', 'max:' . AccountLimits::CARD_DIGITS_MAX_COUNT],
            'card_digits.*' => ['bail', new CardDigit(), 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function cardDigits(): array
    {
        return array_values(array_filter($this->array('card_digits'), is_string(...)));
    }
}
