<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use Illuminate\Cache\RateLimiter;

/**
 * Server-side cap on wrong second-factor codes per user: 5 wrong codes lock the challenge for
 * 15 minutes. Unlike the pending login in the session, a fresh login cannot reset it.
 */
final readonly class TwoFactorAttemptLimit
{
    public const int MAX_WRONG_CODES = 5;

    public const int LOCK_SECONDS = 900;

    public function __construct(private RateLimiter $limiter) {}

    /**
     * @throws TooManyTwoFactorAttempts
     */
    public function ensureNotLocked(int $userId): void
    {
        if ($this->limiter->tooManyAttempts($this->key($userId), self::MAX_WRONG_CODES)) {
            throw new TooManyTwoFactorAttempts($this->limiter->availableIn($this->key($userId)));
        }
    }

    public function recordWrongCode(int $userId): void
    {
        $this->limiter->hit($this->key($userId), self::LOCK_SECONDS);
    }

    public function clear(int $userId): void
    {
        $this->limiter->clear($this->key($userId));
    }

    private function key(int $userId): string
    {
        return 'two-factor-wrong-codes:' . $userId;
    }
}
