<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Override;

final class ShowPotMonthRequest extends FormRequest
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
            'month' => ['required', 'string', 'regex:/\A\d{4}-(0[1-9]|1[0-2])\z/'],
        ];
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('month')->toString() . '-01');
    }

    /**
     * The month is part of the path, so it is validated like any other input.
     */
    #[Override]
    protected function prepareForValidation(): void
    {
        $this->merge(['month' => $this->route('month')]);
    }
}
