<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class CreateRecurringTransactionRequest extends FormRequest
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
        return RecurringTransactionRules::forCreate($this->ownActiveAccount(), RecurringTransactionRules::ownActiveAccountId($this, $this->input('account_id')));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.exists' => Lang::string('ledger.recurring_account_unavailable'),
            'end_on.after_or_equal' => Lang::string('ledger.recurring_end_before_start'),
        ];
    }

    private function ownActiveAccount(): Exists
    {
        return Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at');
    }
}
