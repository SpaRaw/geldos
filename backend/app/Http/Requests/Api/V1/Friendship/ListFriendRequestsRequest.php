<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Friendship;

use App\Actions\Friendship\ListFriendRequestsAction;
use Illuminate\Foundation\Http\FormRequest;

final class ListFriendRequestsRequest extends FormRequest
{
    public const int DEFAULT_PER_PAGE = 100;

    public const int MAX_PER_PAGE = 100;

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
            'per_page' => ['sometimes', 'integer', 'between:1,' . self::MAX_PER_PAGE],
            ListFriendRequestsAction::INCOMING_PAGE => ['sometimes', 'integer', 'min:1'],
            ListFriendRequestsAction::OUTGOING_PAGE => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
