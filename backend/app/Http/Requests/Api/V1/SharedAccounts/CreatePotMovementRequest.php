<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\Ledger\TransactionLimits;
use App\Domain\SharedAccounts\PotMovementKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreatePotMovementRequest extends FormRequest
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
        $max = TransactionLimits::AMOUNT_MAX_CENTS;

        return [
            'kind' => ['bail', 'required', 'string', Rule::enum(PotMovementKind::class)],
            'amount_cents' => ['bail', 'required', 'integer:strict', "between:1,{$max}"],
            'booked_on' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:' . TransactionLimits::DESCRIPTION_MAX_LENGTH],
            'account_id' => [
                'bail',
                'sometimes',
                'integer:strict',
                Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at'),
            ],
        ];
    }
}
