<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

use function is_string;

/**
 * The signed URL proves identity, so there is no session. The hash must still match the user's current email.
 */
final class VerifyEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return hash_equals(sha1($this->subject()->getEmailForVerification()), $this->routeValue('hash'));
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @throws AuthorizationException when the id in the signed link matches no user (rendered as 403)
     */
    public function subject(): User
    {
        return User::query()->find($this->routeValue('id')) ?? throw new AuthorizationException();
    }

    private function routeValue(string $key): string
    {
        $value = $this->route($key);

        return is_string($value) ? $value : '';
    }
}
