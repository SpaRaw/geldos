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
 * Brute-force protection of the login route: 5 requests per minute for each account and IP pair, and 20 per
 * minute for each IP across all emails (credential stuffing).
 *
 * The `throttle:login` middleware counts every request. A successful login resets the account counter, never
 * the IP counter.
 */
final readonly class LoginRateLimit
{
    public const string NAME = 'login';

    private const int MAX_ATTEMPTS_PER_MINUTE = 5;

    // Same limit as the `max:255` rule: a longer email cannot log in, so it costs no lookup.
    private const int MAX_EMAIL_LENGTH = 255;

    private const int MAX_ATTEMPTS_PER_IP_PER_MINUTE = 20;

    private const string KEY_ATTRIBUTE = 'login_rate_limit_key';

    /**
     * @param UserProvider $users the provider of the login guard, so the lookup matches the login
     */
    public function __construct(private RateLimiter $limiter, private UserProvider $users) {}

    /**
     * @return array{Limit, Limit} the account and IP pair limit, then the IP only limit
     */
    public function limit(Request $request): array
    {
        $accountKey = $this->key($request);
        $ipKey = 'ip:' . ($request->ip() ?? '');
        $account = Limit::perMinute(self::MAX_ATTEMPTS_PER_MINUTE)->by($accountKey);
        $ip = Limit::perMinute(self::MAX_ATTEMPTS_PER_IP_PER_MINUTE)->by($ipKey);

        // The middleware throws on a full account bucket before it hits any bucket. Count that request against
        // the IP here, or probing existing accounts (429) would be free (the existence oracle from #99).
        if ($this->limiter->tooManyAttempts($this->hashed($accountKey), $account->maxAttempts)) {
            $this->limiter->hit($this->hashed($ipKey), $ip->decaySeconds);
        }

        return [$account, $ip];
    }

    public function clear(Request $request): void
    {
        $this->limiter->clear($this->hashed($this->key($request)));
    }

    /**
     * The throttle middleware stores the hits of a named limiter under md5(name . key).
     */
    private function hashed(string $key): string
    {
        return md5(self::NAME . $key);
    }

    /**
     * The account is part of the key, so an attacker cannot lock a victim out from another IP.
     *
     * The key is the user the email resolves to, found with the same lookup as the login itself. Every string
     * the database collation matches to an account (case, accents, ignorable code points like U+034F) then
     * shares that account's bucket. Unknown emails are keyed by the case-folded email; they cannot log in.
     * A non-string email (malformed input) shares one bucket instead of breaking the middleware.
     * The key is computed once per request, because the success path needs it again in `clear()`.
     */
    private function key(Request $request): string
    {
        $memo = $request->attributes->get(self::KEY_ATTRIBUTE);

        if (is_string($memo)) {
            return $memo;
        }

        $email = $request->input('email');
        $key = (is_string($email) ? $this->accountKey($email) : 'email:') . '|' . ($request->ip() ?? '');
        $request->attributes->set(self::KEY_ATTRIBUTE, $key);

        return $key;
    }

    /**
     * The raw email first, exactly like `attempt()`: lowercasing can leave the collation's equivalence class
     * (Georgian capitals U+10A0.. fold to U+2D00.., which MySQL does not match). The folded email only when the
     * raw one finds nobody, because SQLite compares case-sensitively and registration stores emails lowercased.
     */
    private function accountKey(string $email): string
    {
        $folded = mb_strtolower($email);

        if (mb_strlen($email) <= self::MAX_EMAIL_LENGTH) {
            $user = $this->users->retrieveByCredentials(['email' => $email]);

            if ($user === null && $folded !== $email) {
                $user = $this->users->retrieveByCredentials(['email' => $folded]);
            }

            $id = $user?->getAuthIdentifier();

            if (is_int($id) || is_string($id)) {
                return 'user:' . $id;
            }
        }

        return 'email:' . $folded;
    }
}
