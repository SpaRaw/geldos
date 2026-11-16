<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Actions\SharedAccounts\MemberCards;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Http\Requests\Api\V1\SharedAccounts\SharedPaymentRules;
use App\Models\SharedAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Validator;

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

        $sharedAccountId = $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0;

        return [
            ...RecurringTransactionRules::forCreateShared($sharedAccountId, $this->input('split.mode')),
            ...SharedPaymentRules::rules($sharedAccountId),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        $sharedAccount = $this->route('sharedAccount');
        $sharedAccountId = $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0;

        return [function (Validator $validator) use ($sharedAccountId): void {
            SharedPaymentRules::check($validator, $sharedAccountId, $this->container->make(MemberCards::class), ['paid_by' => $this->user()?->id, 'payment_method' => SharedPaymentMethod::Cash]);
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...SharedPaymentRules::messages(),
            'end_on.after_or_equal' => Lang::string('ledger.recurring_end_before_start'),
        ];
    }
}
