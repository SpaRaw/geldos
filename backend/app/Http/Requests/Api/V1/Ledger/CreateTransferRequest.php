<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

final class CreateTransferRequest extends FormRequest
{
    /**
     * Both accounts must exist and belong to the user. Malformed ids fall through to validation.
     */
    public function authorize(): bool
    {
        $from = $this->input('from_account_id');
        $to = $this->input('to_account_id');

        if (!is_int($from) || !is_int($to) || $from === $to) {
            return true;
        }

        $user = $this->user();
        $accounts = Account::query()->whereIn('id', [$from, $to])->get();

        return $user !== null
            && $accounts->count() === 2
            && $accounts->every(static fn(Account $account): bool => $user->can('bookTransaction', $account));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return TransactionRules::forTransfer();
    }
}
