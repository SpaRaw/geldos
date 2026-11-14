<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Actions\Friendship\Friendships;
use App\Domain\SharedAccounts\SharedAccountLimits;
use App\Http\Rules\FriendOfUser;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class CreateSharedAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Friendships $friendships): array
    {
        $user = $this->user();
        $friendRule = $user instanceof User ? [new FriendOfUser($user, $friendships)] : [];

        return [
            'name' => ['bail', 'required', 'string', 'max:' . SharedAccountLimits::NAME_MAX_LENGTH],
            'has_bank_account' => ['bail', 'required', 'boolean:strict'],
            'member_ids' => ['bail', 'required', 'array', 'min:1', 'max:' . SharedAccountLimits::MAX_INVITEES],
            'member_ids.*' => ['bail', 'integer:strict', 'distinct', 'exists:users,id', ...$friendRule],
        ];
    }

    /**
     * @return list<int>
     */
    public function memberIds(): array
    {
        return array_values(array_filter($this->array('member_ids'), is_int(...)));
    }
}
