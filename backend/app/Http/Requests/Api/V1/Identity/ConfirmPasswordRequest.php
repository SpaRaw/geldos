<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Re-checks the password of the signed-in user before a security setting changes, so a hijacked
 * session alone cannot turn two-factor on or off.
 */
final class ConfirmPasswordRequest extends FormRequest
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
            'password' => ['bail', 'required', 'string', 'max:255', 'current_password'],
        ];
    }
}
