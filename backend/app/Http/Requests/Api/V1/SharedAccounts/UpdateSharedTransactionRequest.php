<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Models\SharedTransaction;
use Illuminate\Foundation\Http\FormRequest;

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
        $sharedTransaction = $this->route('sharedTransaction');

        return SharedTransactionRules::forUpdate(
            $sharedTransaction instanceof SharedTransaction ? $sharedTransaction->shared_account_id : 0,
            $this->input('split.mode'),
        );
    }
}
