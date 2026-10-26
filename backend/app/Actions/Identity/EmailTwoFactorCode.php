<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\User;
use App\Notifications\EmailTwoFactorCodeNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Notifications\Dispatcher;
use SensitiveParameter;

use function mb_str_pad;
use function random_int;

use const STR_PAD_LEFT;

/**
 * Issues and checks the 6-digit email code. Only a hash of the code is stored. A code expires
 * after ten minutes, allows five tries and works once. A new code replaces the old one.
 */
final readonly class EmailTwoFactorCode
{
    public const int TTL_MINUTES = 10;

    public const int MAX_TRIES = 5;

    public function __construct(private Hasher $hasher, private Dispatcher $notifications) {}

    public function issue(User $user): void
    {
        $code = mb_str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $user->two_factor_email_code_hash = $this->hasher->make($code);
        $user->two_factor_email_code_expires_at = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);
        $user->two_factor_email_code_attempts = 0;
        $user->save();

        $this->notifications->sendNow($user, new EmailTwoFactorCodeNotification($code, self::TTL_MINUTES));
    }

    /**
     * Checks the code and uses it up when right. A wrong code costs one try and is saved, so the
     * caller must not roll the transaction back after a false result. Once the tries are used
     * up even the right code fails.
     */
    public function consume(User $user, #[SensitiveParameter] string $code): bool
    {
        $hash = $user->two_factor_email_code_hash;
        $expiresAt = $user->two_factor_email_code_expires_at;

        if (
            $hash === null
            || $expiresAt === null
            || $expiresAt->isPast()
            || $user->two_factor_email_code_attempts >= self::MAX_TRIES
        ) {
            return false;
        }

        if (! $this->hasher->check($code, $hash)) {
            $user->two_factor_email_code_attempts++;
            $user->save();

            return false;
        }

        $user->two_factor_email_code_hash = null;
        $user->two_factor_email_code_expires_at = null;
        $user->two_factor_email_code_attempts = 0;
        $user->save();

        return true;
    }
}
