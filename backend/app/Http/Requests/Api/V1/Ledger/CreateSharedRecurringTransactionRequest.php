<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Models\SharedAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;

final class CreateSharedRecurringTransactionRequest extends FormRequest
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

        return RecurringTransactionRules::forCreateShared(
            $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0,
            $this->input('split.mode'),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_on.after_or_equal' => Lang::string('ledger.recurring_end_before_start'),
        ];
    }
}
