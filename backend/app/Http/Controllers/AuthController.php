<?php

namespace App\Http\Controllers;

use App\Models\AuthSession;
use App\Models\User;
use App\Services\AppSchemaService;
use App\Services\RlsContext;
use App\Support\MembershipList;
use App\Support\SessionCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Password sign-in and "who am I".
 *
 * Login is deliberately boring: one generic failure for unknown e-mail and
 * wrong password alike (no user-existence oracle), a distinct 403 only when the
 * row exists and may not sign in, and a session whose plaintext token never
 * touches the database.
 *
 * `/me` resolves the cookie through `app.session_lookup()` — before any user
 * context exists there is no other way to find the row — and only then reads
 * the user through the model, under `app.user_id`, so the users policy applies
 * as it does everywhere else.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly AppSchemaService $schema,
        private readonly RlsContext $context,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $snapshot = $this->schema->loginLookup($credentials['email']);

        // An unknown handle and a wrong password are indistinguishable on
        // purpose (T-01-01).
        if ($snapshot === null) {
            return $this->rejected($request);
        }

        // A known identity that may not sign in: not active, or inside a lock
        // window. This is the only place the two outcomes differ, and it names
        // a catalogue key rather than explaining which condition failed.
        if (! $snapshot->isActive() || $snapshot->isLocked()) {
            return $this->locked($request);
        }

        if (! Hash::check($credentials['password'], $snapshot->passwordHash)) {
            return $this->rejected($request);
        }

        [$session, $user, $plainToken] = $this->context->asUser($snapshot->id, function () use ($snapshot) {
            $user = User::query()->findOrFail($snapshot->id);

            [$session, $plainToken] = AuthSession::issue($user, null, 'tenant');

            $user->forceFill(['last_login_at' => now()])->save();

            return [$session, $user, $plainToken];
        });

        // The journal records the identity as soon as it is known, so a login
        // is not left as an anonymous row.
        $request->attributes->set('audit_user_id', $user->id);

        // Memberships are read inside the user's context: outside it, RLS
        // filters every row away and the login response would claim a member of
        // two consultancies belongs to none. Admin-ness is read there too.
        $payload = $this->context->asUser($user->id, fn (): array => [
            'user' => $this->presentUser($user),
            'mfa_required' => $user->isAdministrator(),
        ]);

        return response()
            ->json([
                'user' => $payload['user'],
                'expires_at' => $session->expires_at->toIso8601String(),
                // RNF-002: an administrator must solve a second factor. If they
                // have not enrolled, the client sends them to enrolment rather
                // than to a challenge they could not pass.
                'mfa' => [
                    'required' => $payload['mfa_required'],
                    'enrolled' => (bool) $user->mfa_enabled,
                ],
            ])
            ->withCookie($this->sessionCookie($plainToken));
    }

    public function me(Request $request): JsonResponse
    {
        $plainToken = $request->cookie((string) config('alinova.session.cookie', 'alinova_session'));

        if (! is_string($plainToken) || $plainToken === '') {
            return $this->unauthenticated();
        }

        $snapshot = $this->schema->sessionLookup(AuthSession::hashToken($plainToken));

        if ($snapshot === null || ! $snapshot->isUsable() || ! $snapshot->isTenantSession()) {
            return $this->unauthenticated();
        }

        $request->attributes->set('audit_user_id', $snapshot->userId);

        $user = $this->context->asUser(
            $snapshot->userId,
            fn () => User::query()->find($snapshot->userId)
        );

        if ($user === null || ! $user->isActive()) {
            return $this->unauthenticated();
        }

        $payload = $this->context->as(
            $snapshot->userId,
            $snapshot->tenantId,
            fn (): array => $this->presentUser($user),
        );

        // A session that has not solved its second factor gets no tenant data:
        // the payload keeps its shape (so the client's types hold) but carries
        // no memberships, and says why (D-15).
        $mfaPending = ! $snapshot->mfaSatisfied && $this->context->as(
            $snapshot->userId,
            null,
            fn (): bool => $user->isAdministrator(),
        );

        if ($mfaPending) {
            return response()->json([
                'user' => array_merge($payload, ['memberships' => []]),
                'active_tenant_id' => null,
                'mfa_required' => true,
                // Whether a secret is already enrolled: the client needs this to
                // choose enrolment over a challenge it could not pass.
                'mfa_enrolled' => (bool) $user->mfa_enabled,
            ]);
        }

        return response()->json([
            'user' => $payload,
            // The session's active tenant, which the URL segment must agree
            // with (D-22). Null means "signed in, no consultancy selected".
            'active_tenant_id' => $snapshot->tenantId,
            'mfa_required' => false,
            'mfa_enrolled' => (bool) $user->mfa_enabled,
        ]);
    }

    private function rejected(Request $request): JsonResponse
    {
        return $this->failure($request, 'auth.login.error_invalid', 401);
    }

    private function locked(Request $request): JsonResponse
    {
        return $this->failure($request, 'auth.login.error_locked', 403);
    }

    /**
     * The envelope the frontend's ApiError reads: `code` is the catalogue key,
     * `correlation_id` is what the user quotes to support. No field is named,
     * so the copy cannot leak which part failed.
     */
    private function failure(Request $request, string $code, int $status): JsonResponse
    {
        return response()->json([
            'message' => 'Authentication failed.',
            'code' => $code,
            'correlation_id' => $request->attributes->get('correlation_id'),
        ], $status);
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json([
            'message' => 'Unauthenticated.',
            'code' => 'auth.session.missing',
        ], 401);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>|null  $memberships
     * @return array<string, mixed>
     */
    private function presentUser(User $user, $memberships = null): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            // The switcher's data. Ordered by tenant name and limited to
            // accepted memberships, in one definition (MembershipList).
            'memberships' => ($memberships ?? MembershipList::forUser($user->getKey()))->all(),
        ];
    }

    private function sessionCookie(string $plainToken): Cookie
    {
        // One definition of the cookie's attributes, shared with the tenant
        // switch: a cookie that disagreed about its own name or path between
        // two issuing flows fails in a way that looks like a browser bug.
        return SessionCookie::make($plainToken);
    }
}
