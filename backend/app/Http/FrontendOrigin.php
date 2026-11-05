<?php

declare(strict_types=1);

namespace App\Http;

use InvalidArgumentException;

use function in_array;

/**
 * The origin that serves the SPA (`FRONTEND_URL`, e.g. `https://app.sparaw.de`). The API runs on its own host
 * (`APP_URL`, e.g. `https://api.sparaw.de`), so CORS, Sanctum's stateful domains and the production boot check
 * are derived from this one value.
 */
final readonly class FrontendOrigin
{
    private function __construct(
        /** `scheme://host[:port]`: exactly what browsers send in the `Origin` header. */
        public string $origin,
        /** `host[:port]`: the format of Sanctum's stateful domain list. */
        public string $statefulDomain,
        public string $host,
        public bool $secure,
    ) {}

    /**
     * @throws InvalidArgumentException When `$url` is not a bare http(s) origin.
     */
    public static function fromUrl(string $url): self
    {
        $parts = parse_url(mb_strtolower(mb_trim($url)));
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $extras = array_diff_key($parts !== false ? $parts : [], array_flip(['scheme', 'host', 'port', 'path']));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $extras !== [] || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new InvalidArgumentException(
                "FRONTEND_URL must be a bare http(s) origin like https://app.sparaw.de (no path, query or credentials), got '{$url}'.",
            );
        }

        $port = $parts['port'] ?? null;
        $authority = $port === null ? $host : "{$host}:{$port}";

        return new self("{$scheme}://{$authority}", $authority, $host, $scheme === 'https');
    }

    /**
     * Whether the SPA can read the API's cookies. Axios echoes the `XSRF-TOKEN` cookie as header, so the SPA must
     * see the cookie the API sets: either both run on one host, or the cookie domain (`SESSION_DOMAIN`) is a
     * common parent of both hosts. An empty `$cookieDomain` means host-only cookies.
     */
    public function sharesCookiesWith(string $apiUrl, string $cookieDomain): bool
    {
        $apiHost = mb_strtolower((string) parse_url($apiUrl, PHP_URL_HOST));

        if ($apiHost === $this->host) {
            return true;
        }

        $domain = mb_ltrim(mb_strtolower($cookieDomain), '.');

        return $apiHost !== '' && $domain !== '' && self::covers($domain, $this->host) && self::covers($domain, $apiHost);
    }

    private static function covers(string $domain, string $host): bool
    {
        return $host === $domain || str_ends_with($host, '.' . $domain);
    }
}
