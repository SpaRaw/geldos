<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\SharedAccounts\SettlementMode;
use App\Domain\SharedAccounts\SharedAccountLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateSharedAccountRequest extends FormRequest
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
        return [
            'name' => ['bail', 'sometimes', 'required', 'string', 'max:' . SharedAccountLimits::NAME_MAX_LENGTH],
            'has_bank_account' => ['bail', 'sometimes', 'required', 'boolean:strict'],
            'settlement_mode' => ['sometimes', 'required', Rule::enum(SettlementMode::class)],
        ];
    }
}
