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
     * Lookalike emails (accents, ignorable code points) need no rule here: the rate limiter keys on the
     * account they resolve to, see `LoginRateLimit`.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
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
