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
