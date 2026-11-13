<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

final class CreateTransactionRequest extends FormRequest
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
        $account = $this->route('account');

        return [
            ...TransactionRules::forCreate(),
            ...TransactionRules::paymentMethod($account instanceof Account ? $account->id : 0),
        ];
    }
}
