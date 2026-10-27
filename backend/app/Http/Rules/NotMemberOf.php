<?php

declare(strict_types=1);

namespace App\Http\Rules;

use App\Models\SharedAccount;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

use function is_int;

/**
 * The value is the id of a user who is not yet a member of the shared account.
 */
final readonly class NotMemberOf implements ValidationRule
{
    public function __construct(private SharedAccount $sharedAccount) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_int($value) && $this->sharedAccount->members()->whereKey($value)->exists()) {
            $fail('shared_accounts.already_member')->translate();
        }
    }
}
