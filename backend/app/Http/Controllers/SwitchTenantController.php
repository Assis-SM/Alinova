<?php

namespace App\Http\Controllers;

use App\Models\AuthSession;
use App\Models\Membership;
use App\Models\User;
use App\Support\SessionCookie;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Switch the active consultancy.
 *
 * Three behaviours carry the security of this endpoint (T-01-10, T-01-13):
 *
 *  1. the membership row is checked BEFORE anything is rotated, so a foreign
 *     `tenant_id` returns 403 and leaves the live session untouched;
 *  2. switching to the tenant already active is a no-op — rotating on every
 *     click would log the user out of a screen they are already on;
 *  3. a successful switch revokes the current row and issues a new one in the
 *     same transaction, so a captured pre-switch cookie is already dead and a
 *     failure cannot leave two live sessions behind.
 */
final class SwitchTenantController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = (int) $request->attributes->get('auth_user_id');
        $activeTenantId = $request->attributes->get('auth_tenant_id');
        $tenantId = (int) $data['tenant_id'];

        $membership = Membership::query()
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->first();

        // An invitation is a pending offer, not access: a row in `invited` is
        // refused here exactly like no row at all (owner decision 2026-11-20).
        if ($membership === null) {
            return response()->json([
                'message' => 'Not a member of that consultancy.',
                'code' => 'tenancy.error_not_a_member',
            ], 403);
        }

        if ($activeTenantId !== null && (int) $activeTenantId === $tenantId) {
            return response()->json([
                'switched' => false,
                'tenant_id' => $tenantId,
                'reason' => 'already_active',
            ]);
        }

        $plainToken = (string) $request->attributes->get('auth_token');

        [$session, $newToken] = $this->context->run(
            $tenantId,
            $userId,
            function () use ($userId, $tenantId, $plainToken): array {
                $user = User::query()->findOrFail($userId);

                // Revoke first: if anything below throws, the transaction rolls
                // back and the old session survives — never a half-switch.
                AuthSession::query()
                    ->where('token_hash', AuthSession::hashToken($plainToken))
                    ->update(['revoked_at' => now()]);

                return AuthSession::issue($user, $tenantId, 'tenant');
            },
        );

        $request->attributes->set('auth_tenant_id', $tenantId);
        $request->attributes->set('audit_tenant_id', $tenantId);

        return response()
            ->json([
                'switched' => true,
                'tenant_id' => $tenantId,
                'expires_at' => $session->expires_at->toIso8601String(),
            ])
            ->withCookie(SessionCookie::make($newToken));
    }
}
