<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\CategoryLimits;
use Illuminate\Foundation\Http\FormRequest;

final class SearchCategoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The regex only guards against invalid UTF-8 text; a blank term is valid and lists the first categories.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['bail', 'nullable', 'string', 'max:' . CategoryLimits::NAME_MAX_LENGTH, 'regex:/^/u'],
        ];
    }
}
