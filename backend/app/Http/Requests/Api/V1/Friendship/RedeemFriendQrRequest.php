<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Friendship;

use App\Domain\Friendship\FriendQrSigner;
use App\Domain\Friendship\FriendToken;
use Illuminate\Foundation\Http\FormRequest;

final class RedeemFriendQrRequest extends FormRequest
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
            'e' => ['bail', 'required', 'integer', 'min:1', 'max:' . PHP_INT_MAX],
            'c' => ['bail', 'required', 'string', 'regex:/\A' . FriendQrSigner::CODE_PATTERN . '\z/'],
        ];
    }
}
