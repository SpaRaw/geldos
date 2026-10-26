<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Models\RecurringTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

final class UpdateRecurringTransactionRequest extends FormRequest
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
        return RecurringTransactionRules::forUpdate($this->ownActiveAccount());
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $rule = $this->route('recurringTransaction');

            if (! $rule instanceof RecurringTransaction || $validator->errors()->hasAny(['start_on', 'end_on'])) {
                return;
            }

            $startOn = $this->has('start_on') ? $this->string('start_on')->toString() : $rule->start_on->toDateString();
            $endOn = $this->has('end_on') ? $this->input('end_on') : $rule->end_on?->toDateString();

            if (is_string($endOn) && $endOn < $startOn) {
                $validator->errors()->add('end_on', Lang::string('ledger.recurring_end_before_start'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.exists' => Lang::string('ledger.recurring_account_unavailable'),
        ];
    }

    private function ownActiveAccount(): Exists
    {
        return Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at');
    }
}
