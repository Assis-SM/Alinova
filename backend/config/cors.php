<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing
|--------------------------------------------------------------------------
|
| The web app is a separate origin from the API in development (Next.js on
| :3000, Laravel on :8000) and in production (a different host behind the
| proxy), so the browser needs an explicit allowance.
|
| `supports_credentials` is true because the session is an httpOnly cookie:
| without it the browser refuses to send or store the cookie and every
| authenticated request silently arrives anonymous. Credentials are
| incompatible with a wildcard origin, which is why the allowed origin is
| named from configuration rather than `*`.
|
| Authorization is never decided here. CORS only says which origins a browser
| may talk from; the API still resolves the session and its tenant itself.
|
*/

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => [env('FRONTEND_URL', 'http://localhost:3000')],

    'allowed_origins_patterns' => [],

    // Content-Type and Accept plus our own X-Correlation-Id, which the API
    // reads to join the frontend request to the request journal.
    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => true,

];
