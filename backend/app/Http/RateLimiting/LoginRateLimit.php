<?php

declare(strict_types=1);

namespace App\Http\RateLimiting;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;

use function is_int;
use function is_string;

/**
 * Brute-force protection of the login route: 5 requests per minute for each account and IP pair.
 *
 * The `throttle:login` middleware counts every request. A successful login resets the counter.
 */
final readonly class LoginRateLimit
{
    public const string NAME = 'login';

    private const int MAX_ATTEMPTS_PER_MINUTE = 5;

    /**
     * @param UserProvider $users the provider of the login guard, so the lookup matches the login
     */
    public function __construct(private RateLimiter $limiter, private UserProvider $users) {}

    public function limit(Request $request): Limit
    {
        return Limit::perMinute(self::MAX_ATTEMPTS_PER_MINUTE)->by($this->key($request));
    }

    public function clear(Request $request): void
    {
        // The throttle middleware stores the hits of a named limiter under md5(name . key).
        $this->limiter->clear(md5(self::NAME . $this->key($request)));
    }

    /**
     * The account is part of the key, so an attacker cannot lock a victim out from another IP.
     *
     * The key is the user the email resolves to, found with the same lookup as the login itself. Every string
     * the database collation matches to an account (case, accents, ignorable code points like U+034F) then
     * shares that account's bucket. Unknown emails are keyed by the case-folded email; they cannot log in.
     * A non-string email (malformed input) shares one bucket instead of breaking the middleware.
     */
    private function key(Request $request): string
    {
        $email = $request->input('email');
        $account = is_string($email) ? $this->accountKey($email) : 'email:';

        return $account . '|' . ($request->ip() ?? '');
    }

    private function accountKey(string $email): string
    {
        $folded = mb_strtolower($email);
        $id = $this->users->retrieveByCredentials(['email' => $folded])?->getAuthIdentifier();

        return is_int($id) || is_string($id) ? 'user:' . $id : 'email:' . $folded;
    }
}
