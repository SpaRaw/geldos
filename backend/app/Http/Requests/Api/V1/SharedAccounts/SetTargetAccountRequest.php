<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;

final class SetTargetAccountRequest extends FormRequest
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
        return [
            'target_account_id' => [
                'bail',
                'present',
                'nullable',
                'integer:strict',
                Rule::exists('accounts', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->whereNull('archived_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_account_id.exists' => Lang::string('shared_accounts.target_account_unavailable'),
        ];
    }
}
