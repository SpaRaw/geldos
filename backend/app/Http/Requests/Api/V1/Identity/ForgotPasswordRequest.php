<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use Illuminate\Foundation\Http\FormRequest;

final class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Format only. Never check that the account exists: that would enumerate users.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'ascii', 'email:rfc', 'max:255'],
        ];
    }

    public function email(): string
    {
        return mb_strtolower($this->string('email')->toString());
    }
}
