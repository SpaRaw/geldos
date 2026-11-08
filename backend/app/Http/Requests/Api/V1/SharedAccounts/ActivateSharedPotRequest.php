<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\Accounts\AccountLimits;
use App\Domain\Shared\Money;
use Illuminate\Foundation\Http\FormRequest;

final class ActivateSharedPotRequest extends FormRequest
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
            'opening_balance_cents' => ['sometimes', 'integer:strict', "between:-{$limit},{$limit}"],
        ];
    }

    public function startBalance(): Money
    {
        return Money::ofCents($this->integer('opening_balance_cents'));
    }
}
