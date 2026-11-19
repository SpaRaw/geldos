<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\MemberCards;
use App\Domain\SharedAccounts\SharedPaymentMethod;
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
            ...SharedPaymentRules::rules($sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0),
            'mirror_account_id' => [
                'sometimes',
                'bail',
                'integer:strict',
                Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SharedPaymentRules::messages();
    }

    /**
     * Only my own payment has a mirror of mine: not another member's and not an open entry's.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        $sharedAccount = $this->route('sharedAccount');
        $sharedAccountId = $sharedAccount instanceof SharedAccount ? $sharedAccount->id : 0;

        return [function (Validator $validator) use ($sharedAccountId): void {
            SharedPaymentRules::check($validator, $sharedAccountId, $this->container->make(MemberCards::class), ['paid_by' => $this->user()?->id, 'payment_method' => SharedPaymentMethod::Cash]);

            $method = SharedPaymentMethod::tryFrom($this->string('payment_method')->toString());

            if (($method?->usesCard() === true || $method?->paidByShared() === true) && $this->has('mirror_account_id') && ! $validator->errors()->has('mirror_account_id')) {
                $validator->errors()->add('mirror_account_id', Lang::string('shared_accounts.card_excludes_mirror_account'));

                return;
            }

            if (! $this->has('mirror_account_id') || $validator->errors()->has('mirror_account_id')) {
                return;
            }

            $payer = $this->has('paid_by') ? $this->input('paid_by') : $this->user()?->getAuthIdentifier();

            if ($payer === null || $payer !== $this->user()?->getAuthIdentifier()) {
                $validator->errors()->add('mirror_account_id', Lang::string('shared_accounts.mirror_account_needs_own_payment'));
            }
        }];
    }
}
