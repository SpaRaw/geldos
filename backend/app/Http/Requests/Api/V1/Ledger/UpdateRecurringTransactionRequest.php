<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Http\Requests\Api\V1\SharedAccounts\SplitInput;
use App\Models\RecurringTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

final class UpdateRecurringTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rule = $this->route('recurringTransaction');

        if ($rule instanceof RecurringTransaction && $rule->pot_movement_kind !== null) {
            return RecurringTransactionRules::forUpdatePotMovement($this->ownActiveAccount());
        }

        if ($rule instanceof RecurringTransaction && $rule->shared_account_id !== null) {
            return RecurringTransactionRules::forUpdateShared($rule->shared_account_id, $this->input('split.mode'));
        }

        $accountId = $this->input('account_id', $rule instanceof RecurringTransaction ? $rule->account_id : null);

        return RecurringTransactionRules::forUpdate($this->ownActiveAccount(), RecurringTransactionRules::ownActiveAccountId($this, $accountId));
    }

    /**
     * Attributes to store. The split object becomes the rule's split columns.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $validated = $this->validated();
        $changes = array_diff_key($validated, ['split' => true]);

        return array_key_exists('split', $validated)
            ? [...$changes, ...RecurringTransaction::splitAttributes(SplitInput::from($this))]
            : $changes;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            TransactionRules::requireMethodWithDigits($validator, $this);

            $rule = $this->route('recurringTransaction');

            if (! $rule instanceof RecurringTransaction) {
                return;
            }

            $payerChanges = $this->has('paid_by') && $this->input('paid_by') !== $rule->paid_by;

            if ($rule->isShared() && $rule->sharedPaymentMethod()->fixesPayer() && $payerChanges && ! $validator->errors()->has('paid_by')) {
                $validator->errors()->add('paid_by', Lang::string('shared_accounts.card_payer_is_owner'));
            }

            if ($validator->errors()->hasAny(['start_on', 'end_on'])) {
                return;
            }

            $startOn = $this->has('start_on') ? $this->string('start_on')->toString() : $rule->start_on->toDateString();
            $endOn = $this->has('end_on') ? $this->input('end_on') : $rule->end_on?->toDateString();

            if (is_string($endOn) && $endOn < $startOn) {
                $validator->errors()->add('end_on', Lang::string('ledger.recurring_end_before_start'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.exists' => Lang::string('ledger.recurring_account_unavailable'),
        ];
    }

    private function ownActiveAccount(): Exists
    {
        return Rule::exists('accounts', 'id')->where('user_id', $this->user()?->id)->whereNull('archived_at');
    }
}
