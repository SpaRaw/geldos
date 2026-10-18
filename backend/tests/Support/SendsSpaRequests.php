<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Str;

/**
 * Makes test requests look like they come from the first-party SPA, so Sanctum starts the
 * session and CSRF pipeline for them (stateful requests are detected via Origin or Referer).
 *
 * @phpstan-require-extends \Tests\TestCase
 */
trait SendsSpaRequests
{
    private const string SPA_ORIGIN = 'http://localhost';

    protected function sendRequestsFromSpa(): void
    {
        config()->set('sanctum.stateful', ['localhost']);

        $this->withHeader('Origin', self::SPA_ORIGIN);
    }

    /**
     * Laravel skips CSRF verification while the app environment is "testing". Pretend to be
     * another environment so a test can prove the protection is wired in. Returns the CSRF
     * token the session holds, i.e. the one a valid request has to send.
     */
    protected function enforceCsrfProtection(): string
    {
        $this->app->instance('env', 'local');

        $token = Str::random(40);
        $this->withSession(['_token' => $token]);

        return $token;
    }
}
