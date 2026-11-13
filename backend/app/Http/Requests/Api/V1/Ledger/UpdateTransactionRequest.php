<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\TransactionType;
use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UpdateTransactionRequest extends FormRequest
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

        if (! $transaction instanceof Transaction) {
            return TransactionRules::forUpdate();
        }

        return $transaction->type === TransactionType::Transfer
            ? TransactionRules::forUpdate(true)
            : [...TransactionRules::forUpdate(), ...TransactionRules::forUpdatePayment($transaction->account_id)];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [fn(Validator $validator) => TransactionRules::requireMethodWithDigits($validator, $this)];
    }
}
