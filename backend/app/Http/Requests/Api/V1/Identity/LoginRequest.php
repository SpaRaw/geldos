<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    /**
     * Anyone may try to log in. Throttling guards the route instead.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The email must be ASCII. The database collation (utf8mb4_unicode_ci) ignores many code points,
     * like combining marks, and folds accents, so `vi\u{034F}ctim@…` would match `victim@…` while
     * the login rate limiter sees another email and starts a fresh bucket.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'ascii', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function email(): string
    {
        return $this->string('email')->toString();
    }

    public function password(): string
    {
        return $this->string('password')->toString();
    }

    public function remember(): bool
    {
        return $this->boolean('remember');
    }
}
