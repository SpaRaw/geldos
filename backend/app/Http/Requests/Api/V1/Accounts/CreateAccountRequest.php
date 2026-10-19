<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Accounts;

use App\Domain\Accounts\AccountLimits;
use Illuminate\Foundation\Http\FormRequest;

final class CreateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $limit = AccountLimits::OPENING_BALANCE_MAX_ABS_CENTS;

        return [
            'name' => ['bail', 'required', 'string', 'max:' . AccountLimits::NAME_MAX_LENGTH],
            'opening_balance_cents' => ['sometimes', 'integer:strict', "between:-{$limit},{$limit}"],
        ];
    }
}
