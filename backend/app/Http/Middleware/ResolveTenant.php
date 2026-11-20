<?php

namespace App\Http\Middleware;

use App\Models\AuthSession;
use App\Services\AppSchemaService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only place a request acquires a tenant context.
 *
 * Order matters: the cookie is hashed and looked up through
 * `app.session_lookup()` (before any user context exists there is no other way
 * to find the row), the snapshot decides whether the caller may continue, and
 * only then does `TenantContext::run()` open the transaction that sets the
 * GUCs for the rest of the pipeline.
 *
 * Controllers never write a GUC and never read the cookie to decide a tenant.
 */
final class ResolveTenant
{
    public function __construct(
        private readonly AppSchemaService $schema,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $cookieName = (string) config('alinova.session.cookie', 'alinova_session');
        $plainToken = $request->cookie($cookieName);

        if (! is_string($plainToken) || $plainToken === '') {
            return $this->unauthenticated();
        }

        // The hash is `hash('sha256', $token)` — through AuthSession::hashToken()
        // so the write path and the read path cannot drift apart.
        $snapshot = $this->schema->sessionLookup(AuthSession::hashToken($plainToken));

        // Revoked, expired, unknown, or a platform-scoped session reaching a
        // tenant route: all four are "not signed in" from here, with no detail
        // that could confirm a token once existed.
        if ($snapshot === null || ! $snapshot->isUsable() || ! $snapshot->isTenantSession()) {
            return $this->unauthenticated();
        }

        $request->attributes->set('auth_user_id', $snapshot->userId);
        $request->attributes->set('auth_session_scope', $snapshot->scope);
        $request->attributes->set('audit_user_id', $snapshot->userId);

        if ($snapshot->tenantId !== null) {
            $request->attributes->set('auth_tenant_id', $snapshot->tenantId);
            $request->attributes->set('audit_tenant_id', $snapshot->tenantId);
        }

        $request->attributes->set('auth_token', $plainToken);

        try {
            return $this->context->run(
                $snapshot->tenantId,
                $snapshot->userId,
                fn (): Response => $next($request),
            );
        } finally {
            // A worker must never answer the next request with this tenant.
            $this->context->forget();
        }
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json([
            'message' => 'Unauthenticated.',
            'code' => 'auth.session.missing',
        ], 401);
    }
}
