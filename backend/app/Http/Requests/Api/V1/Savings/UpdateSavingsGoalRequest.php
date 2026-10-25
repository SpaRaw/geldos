<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Savings;

use App\Domain\Savings\SavingsGoalLimits;
use App\Models\SavingsGoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;

final class UpdateSavingsGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only creation requires the end date to lie in the future (SPA-01).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $max = SavingsGoalLimits::AMOUNT_MAX_CENTS;
        $goal = $this->route('savingsGoal');

        return [
            'account_id' => [
                'bail',
                'sometimes',
                'integer:strict',
                Rule::exists('accounts', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->whereNull('archived_at'),
                Rule::unique('savings_goals', 'account_id')
                    ->ignore($goal instanceof SavingsGoal ? $goal->id : null),
            ],
            'name' => ['bail', 'sometimes', 'required', 'string', 'max:' . SavingsGoalLimits::NAME_MAX_LENGTH],
            'target_cents' => ['sometimes', 'required', 'integer:strict', "between:1,{$max}"],
            'monthly_rate_cents' => ['sometimes', 'required', 'integer:strict', "between:0,{$max}"],
            'ends_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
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
