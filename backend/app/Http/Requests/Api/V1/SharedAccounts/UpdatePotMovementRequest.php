<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePotMovementRequest extends FormRequest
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
        return PotMovementRules::forUpdate(Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at'));
    }
}
