<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use Illuminate\Foundation\Http\FormRequest;

final class ListAccountTransactionsRequest extends FormRequest
{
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
            'from' => ['bail', 'sometimes', 'string', 'date_format:Y-m-d'],
            'to' => ['bail', 'sometimes', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category_id' => ['bail', 'sometimes', 'integer', 'min:1'],
            'cursor' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
