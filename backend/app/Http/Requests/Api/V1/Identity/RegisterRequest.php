<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Http\Rules\UniqueIgnoringCase;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<Password|string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'username' => [
                'bail',
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[A-Za-z0-9_.-]+$/D',
                new UniqueIgnoringCase(User::class, 'username'),
            ],
            'email' => [
                'bail',
                'required',
                'string',
                // Same rule as login: a non-ASCII email could never log in (see LoginRequest::rules()).
                'ascii',
                'email:rfc',
                'max:255',
                new UniqueIgnoringCase(User::class, 'email'),
            ],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
