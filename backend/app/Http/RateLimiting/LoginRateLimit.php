<?php

declare(strict_types=1);

namespace App\Http\RateLimiting;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

use function is_string;

/**
 * Brute-force protection of the login route: 5 requests per minute for each email and IP pair.
 *
 * The `throttle:login` middleware counts every request. A successful login resets the counter.
 */
final readonly class LoginRateLimit
{
    public const string NAME = 'login';

    private const int MAX_ATTEMPTS_PER_MINUTE = 5;

    public function __construct(private RateLimiter $limiter) {}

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
     * The email is part of the key, so an attacker cannot lock a victim out from another IP.
     * The key is case-folded and transliterated to ASCII, because the database collation matches
     * `víctim@…` and `vｉctim@…` to `victim@…`. Without it each variant would get its own bucket.
     * A non-string email (malformed input) shares one bucket instead of breaking the middleware.
     */
    private function key(Request $request): string
    {
        $email = $request->input('email');

        return Str::transliterate(mb_strtolower(is_string($email) ? $email : '')) . '|' . ($request->ip() ?? '');
    }
}
