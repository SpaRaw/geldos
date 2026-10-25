<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Friendship;

use App\Domain\Friendship\FriendToken;
use Illuminate\Foundation\Http\FormRequest;

final class SendFriendRequestRequest extends FormRequest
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
            'token' => ['bail', 'required', 'string', 'regex:/\A' . FriendToken::PATTERN . '\z/'],
        ];
    }
}
