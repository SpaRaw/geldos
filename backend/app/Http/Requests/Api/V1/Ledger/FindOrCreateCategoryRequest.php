<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\CategoryLimits;
use Illuminate\Foundation\Http\FormRequest;

final class FindOrCreateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The first regex demands a visible character and, as a side effect, valid UTF-8 text.
     * Control characters (tabs, line breaks, NUL) have no place in a name shown in a list.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:' . CategoryLimits::NAME_MAX_LENGTH, 'regex:/\S/u', 'not_regex:/\p{Cc}/u'],
        ];
    }
}
