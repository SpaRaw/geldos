<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

use function is_array;
use function is_bool;
use function is_int;

/**
 * Remembers in the session that the password step of a login passed and the second factor is
 * still missing. The pending login expires after five minutes and after five wrong codes.
 */
final readonly class PendingTwoFactorLogin
{
    public const int TTL_SECONDS = 300;

    public const int MAX_FAILED_CODES = 5;

    private const string KEY = 'two_factor.pending';

    public function __construct(private Session $session) {}

    public function begin(int $userId, bool $remember): void
    {
        $this->session->put(self::KEY, [
            'user_id' => $userId,
            'remember' => $remember,
            'expires_at' => CarbonImmutable::now()->getTimestamp() + self::TTL_SECONDS,
            'failures' => 0,
        ]);
    }

    /**
     * @throws NoPendingTwoFactorLogin
     *
     * @return array{user_id: int, remember: bool}
     */
    public function current(): array
    {
        $pending = $this->session->get(self::KEY);

        if (
            ! is_array($pending)
            || ! is_int($pending['user_id'] ?? null)
            || ! is_bool($pending['remember'] ?? null)
            || ! is_int($pending['expires_at'] ?? null)
            || $pending['expires_at'] <= CarbonImmutable::now()->getTimestamp()
        ) {
            $this->clear();

            throw NoPendingTwoFactorLogin::create();
        }

        return ['user_id' => $pending['user_id'], 'remember' => $pending['remember']];
    }

    /**
     * Counts a wrong code. The pending login ends once the limit is reached.
     */
    public function recordFailure(): void
    {
        $pending = $this->session->get(self::KEY);

        if (! is_array($pending) || ! is_int($pending['failures'] ?? null)) {
            $this->clear();

            return;
        }

        $pending['failures']++;

        if ($pending['failures'] >= self::MAX_FAILED_CODES) {
            $this->clear();

            return;
        }

        $this->session->put(self::KEY, $pending);
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }
}
