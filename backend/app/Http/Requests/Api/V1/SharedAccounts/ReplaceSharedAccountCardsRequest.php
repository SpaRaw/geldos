<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\Accounts\AccountLimits;
use App\Http\Rules\CardDigit;
use App\Models\SharedAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

use function is_array;
use function is_int;
use function is_string;

final class ReplaceSharedAccountCardsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $sharedAccount = $this->route('sharedAccount');

        return [
            'cards' => ['bail', 'present', 'array', 'list', 'max:' . AccountLimits::CARD_DIGITS_MAX_COUNT],
            'cards.*' => ['bail', 'array'],
            'cards.*.digits' => ['bail', 'required', new CardDigit(), 'distinct:strict'],
            'cards.*.holder_id' => [
                'bail',
                'required',
                'integer:strict',
                Rule::exists('shared_account_members', 'user_id')
                    ->where('shared_account_id', $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0),
            ],
        ];
    }

    /**
     * @return list<array{digits: string, holder_id: int}>
     */
    public function cards(): array
    {
        $cards = [];

        foreach ($this->array('cards') as $card) {
            if (is_array($card) && is_string($card['digits'] ?? null) && is_int($card['holder_id'] ?? null)) {
                $cards[] = ['digits' => $card['digits'], 'holder_id' => $card['holder_id']];
            }
        }

        return $cards;
    }
}
