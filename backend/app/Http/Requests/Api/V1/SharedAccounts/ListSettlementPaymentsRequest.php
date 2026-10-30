<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use Illuminate\Foundation\Http\FormRequest;

final class ListSettlementPaymentsRequest extends FormRequest
{
    public const int DEFAULT_PER_PAGE = 50;

    public const int MAX_PER_PAGE = 100;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'between:1,' . self::MAX_PER_PAGE],
        ];
    }
}
