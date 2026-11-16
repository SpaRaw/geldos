<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\MemberCards;
use App\Models\SharedTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UpdateSharedTransactionRequest extends FormRequest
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
        $transaction = $this->route('transaction');

        $sharedAccountId = $transaction instanceof SharedTransaction ? $transaction->shared_account_id : 0;

        return [
            ...SharedTransactionRules::forUpdate($sharedAccountId, $this->input('split.mode')),
            ...SharedPaymentRules::rules($sharedAccountId),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SharedPaymentRules::messages();
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        $transaction = $this->route('transaction');

        if (! $transaction instanceof SharedTransaction) {
            return [];
        }

        return [function (Validator $validator) use ($transaction): void {
            SharedPaymentRules::check($validator, $transaction->shared_account_id, $this->container->make(MemberCards::class), ['paid_by' => $transaction->paid_by, 'payment_method' => $transaction->payment_method]);
        }];
    }
}
