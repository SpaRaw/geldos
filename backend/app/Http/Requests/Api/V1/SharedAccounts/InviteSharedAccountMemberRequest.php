<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Actions\Friendship\Friendships;
use App\Http\Rules\FriendOfUser;
use App\Http\Rules\NotMemberOf;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class InviteSharedAccountMemberRequest extends FormRequest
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
        $sharedAccount = $this->route('sharedAccount');
        $friendRule = $user instanceof User ? [new FriendOfUser($user, $friendships)] : [];
        $notMemberRule = $sharedAccount instanceof SharedAccount
            ? [new NotMemberOf($sharedAccount)]
            : [];

        return [
            'user_id' => ['bail', 'required', 'integer:strict', 'exists:users,id', ...$friendRule, ...$notMemberRule],
        ];
    }

    public function userId(): int
    {
        return $this->integer('user_id');
    }
}
