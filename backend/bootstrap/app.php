<?php

use App\Http\Middleware\AuditJournal;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Stateful SPA requests authenticate with the cookie, not a bearer
        // token, so the configured frontend origins must be treated as stateful.
        $middleware->statefulApi();

        // The session cookie is an opaque bearer token whose hash — only the
        // hash — is stored (D-10). Encrypting it buys nothing and costs a
        // second code path: the browser's stateful request decrypts it, while a
        // server-side fetch from Next sends no Origin, is not treated as
        // stateful, and would read the ciphertext — so SSR would 401 on a
        // perfectly valid session. Excluded, the token means one thing.
        // NOTE: the name is a literal because config()/app() are not yet
        // resolvable inside this bootstrap closure. It must stay in step with
        // `config/alinova.php` → session.cookie and with the name the frontend
        // forwards in `src/lib/session.ts`.
        $middleware->encryptCookies(except: ['alinova_session']);

        // The journal wraps every API request; it runs after routing so the
        // route name is available, and it is the single writer into `audits`.
        $middleware->api(append: [
            AuditJournal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
