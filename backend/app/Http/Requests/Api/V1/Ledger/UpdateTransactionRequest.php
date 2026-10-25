<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use Illuminate\Foundation\Http\FormRequest;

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
        return TransactionRules::forUpdate();
    }
}
