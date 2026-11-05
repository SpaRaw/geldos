<?php

declare(strict_types=1);

use App\Http\FrontendOrigin;

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing
|--------------------------------------------------------------------------
|
| The SPA runs on its own origin (FRONTEND_URL, e.g. https://app.sparaw.de)
| and calls the API (APP_URL, e.g. https://api.sparaw.de) with the Sanctum
| session cookie. So exactly that one origin is allowed, with credentials.
| Never add a wildcard or a pattern: with credentials, any allowed origin can
| act as the signed-in user.
|
*/

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        FrontendOrigin::fromUrl((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost')))->origin,
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // The SPA reads Retry-After from 429 responses (features/identity/rateLimit.ts).
    'exposed_headers' => ['Retry-After'],

    'max_age' => 7200,

    'supports_credentials' => true,
];
