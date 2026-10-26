<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Models\SharedAccount;
use Illuminate\Foundation\Http\FormRequest;

final class CreateSharedTransactionRequest extends FormRequest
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

        return SharedTransactionRules::forCreate(
            $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0,
            $this->input('split.mode'),
        );
    }
}
