<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Savings;

use App\Domain\Savings\SavingsGoalLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;

final class CreateSavingsGoalRequest extends FormRequest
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
        $max = SavingsGoalLimits::AMOUNT_MAX_CENTS;

        return [
            'account_id' => [
                'bail',
                'required',
                'integer:strict',
                Rule::exists('accounts', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->whereNull('archived_at'),
                Rule::unique('savings_goals', 'account_id'),
            ],
            'name' => ['bail', 'required', 'string', 'max:' . SavingsGoalLimits::NAME_MAX_LENGTH],
            'target_cents' => ['required', 'integer:strict', "between:1,{$max}"],
            'monthly_rate_cents' => ['required', 'integer:strict', "between:0,{$max}"],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.exists' => Lang::string('savings.account_unavailable'),
            'account_id.unique' => Lang::string('savings.account_already_linked'),
        ];
    }
}
