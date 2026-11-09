<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Models\SharedAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class CreateSharedTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `mirror_account_id` (OCR-07): a scanned own card books this expense's mirror on that account instead of the target
     * account (VER-05). It must be my own active account.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $sharedAccount = $this->route('sharedAccount');

        return [
            ...SharedTransactionRules::forCreate(
                $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0,
                $this->input('split.mode'),
            ),
            'mirror_account_id' => [
                'sometimes',
                'bail',
                'integer:strict',
                Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at'),
            ],
        ];
    }

    /**
     * Only my own payment has a mirror of mine: not another member's, not the pot's and not an open entry's.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->has('mirror_account_id') || $validator->errors()->has('mirror_account_id')) {
                return;
            }

            $payer = $this->has('paid_by') ? $this->input('paid_by') : $this->user()?->getAuthIdentifier();

            if ($this->boolean('paid_from_pot') || $payer === null || $payer !== $this->user()?->getAuthIdentifier()) {
                $validator->errors()->add('mirror_account_id', Lang::string('shared_accounts.mirror_account_needs_own_payment'));
            }
        }];
    }
}
